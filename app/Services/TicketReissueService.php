<?php

/**
 * TicketReissueService
 * ออกตั๋วใหม่แทนตั๋วเดิม (ยกเลิกตั๋วเดิม สร้างตั๋วใหม่ และย้ายที่นั่ง) ทุกอย่างอยู่ใน DB::transaction เดียว
 * Author : 67160304 ลลนา ด่านประสิทธิ์
 * Created : 11/12/2569
 * Updated : 11/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Services;

use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class TicketReissueService
{
    // เจ้าของล็อกที่นั่งใหม่ใน Redis ระหว่างออกตั๋วใหม่ และอายุของล็อก (วินาที)
    private const REISSUE_HOLD_PREFIX = 'REISSUE-';
    private const REISSUE_HOLD_SECONDS = 60;

    /**
     * __construct($seatLocks)
     * รับบริการล็อกที่นั่งใน Redis มาใช้ในคลาสนี้
     *
     * @param SeatLockService $seatLocks บริการล็อกที่นั่ง
     */
    public function __construct(private readonly SeatLockService $seatLocks) {}

    /**
     * reissue($old, $newSeatId, $actor, $ipAddress)
     * ยกเลิกตั๋วเดิมและออกตั๋วใหม่ที่ที่นั่งใหม่ (เปลี่ยนข้ามโซนได้ทุกโซนที่นั่ง) ใช้ order เดิม ได้ ticket_code และ qr_code ใหม่
     *
     * @param Ticket $old ตั๋วเดิม
     * @param int $newSeatId รหัสที่นั่งใหม่
     * @param AppUser $actor ผู้จัดที่ทำรายการ
     * @param string|null $ipAddress IP ผู้ทำรายการ (ไม่ส่ง = IP ของคำขอปัจจุบัน)
     * @return Ticket ตั๋วใบใหม่
     * @throws ValidationException เมื่อตั๋วหรือที่นั่งใหม่ใช้ไม่ได้ (พร้อมข้อความภาษาไทย)
     */
    public function reissue(Ticket $old, int $newSeatId, AppUser $actor, ?string $ipAddress = null): Ticket
    {
        $concertId = (int) Zone::query()->whereKey($old->t_zone_id)->value('z_concert_id');

        // ล็อกที่นั่งใหม่ใน Redis ก่อน: ที่นั่งที่ผู้ซื้อกำลังรอชำระเงิน (หรือกำลังกดจองพร้อมกัน) เลือกไม่ได้
        $hold = $this->holdNewSeat($old, $newSeatId);

        try {
            $newTicket = $this->reissueInTransaction($old, $newSeatId, $actor, $ipAddress, $concertId);
        } catch (Throwable $exception) {
            $this->releaseNewSeat($hold);

            throw $exception;
        }

        // ปล่อยล็อกหลัง commit (ที่นั่งใหม่เป็น SOLD ในฐานข้อมูลแล้ว)
        DB::afterCommit(fn () => $this->releaseNewSeat($hold));

        // แจ้งหลัง commit: ให้หน้าตรวจสอบคอนเสิร์ตของผู้จัด และหน้าจองของ User อัปเดตเอง (ที่นั่งแจ้งไปแล้วใน unlockSeat/confirmSeat)
        SeatRealtime::statsChanged($concertId, 'reissue');

        return $newTicket;
    }

    /**
     * holdNewSeat($old, $newSeatId)
     * ล็อกที่นั่งใหม่ใน Redis ระหว่างออกตั๋วใหม่ (ไม่ต้องล็อกถ้าเลือกที่นั่งเดิมของตั๋ว หรือไม่พบที่นั่ง)
     *
     * @param Ticket $old ตั๋วเดิม
     * @param int $newSeatId รหัสที่นั่งใหม่
     * @return array|null zoneId, seatId, owner ของล็อก หรือ null ถ้าไม่ได้ล็อก
     * @throws ValidationException เมื่อที่นั่งมีผู้ซื้อถือล็อกอยู่
     */
    private function holdNewSeat(Ticket $old, int $newSeatId): ?array
    {
        $zoneId = (int) Seat::query()->whereKey($newSeatId)->value('s_zone_id');
        if ($zoneId < 1 || $newSeatId === (int) $old->t_seat_id) {
            return null;
        }

        $hold = ['zoneId' => $zoneId, 'seatId' => $newSeatId, 'owner' => self::REISSUE_HOLD_PREFIX . $old->t_id];
        $expiresAt = now()->addSeconds(self::REISSUE_HOLD_SECONDS);

        if (! $this->seatLocks->acquireSeats($zoneId, [$newSeatId], $hold['owner'], $expiresAt)) {
            throw ValidationException::withMessages(['seat_id' => 'ที่นั่งนี้มีผู้ซื้อกำลังทำรายการอยู่ กรุณาเลือกที่นั่งอื่น']);
        }

        return $hold;
    }

    /**
     * releaseNewSeat($hold)
     * ปล่อยล็อกที่นั่งใหม่ใน Redis (ปล่อยไม่ได้ก็ไม่เป็นไร ล็อกจะหมดอายุเองใน 60 วินาที)
     *
     * @param array|null $hold ข้อมูลล็อกจาก holdNewSeat()
     * @return void ไม่มีค่าส่งกลับ
     */
    private function releaseNewSeat(?array $hold): void
    {
        if ($hold === null) {
            return;
        }

        try {
            $this->seatLocks->releaseSeats($hold['zoneId'], [$hold['seatId']], $hold['owner']);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * reissueInTransaction($old, $newSeatId, $actor, $ipAddress, $concertId)
     * ยกเลิกตั๋วเดิม ออกตั๋วใหม่ และย้ายที่นั่งใน DB::transaction เดียว
     *
     * @param Ticket $old ตั๋วเดิม
     * @param int $newSeatId รหัสที่นั่งใหม่
     * @param AppUser $actor ผู้จัดที่ทำรายการ
     * @param string|null $ipAddress IP ผู้ทำรายการ
     * @param int $concertId รหัสคอนเสิร์ตของตั๋ว
     * @return Ticket ตั๋วใบใหม่
     * @throws ValidationException เมื่อตั๋วหรือที่นั่งใหม่ใช้ไม่ได้
     */
    private function reissueInTransaction(Ticket $old, int $newSeatId, AppUser $actor, ?string $ipAddress, int $concertId): Ticket
    {
        return DB::transaction(function () use ($old, $newSeatId, $actor, $ipAddress, $concertId) {
            /* --- Start: ล็อกข้อมูลตามลำดับ (ลำดับสำคัญเพราะ UNIQUE uq_ticket_active_slot และ uq_ticket_active_seat) --- */
            // ล็อกคอนเสิร์ตเป็นคำสั่งแรก: ถ้าอ่านข้อมูลอื่นก่อน จะไม่เห็นเลขตั๋วที่คนอื่นเพิ่งออกระหว่างรอ แล้วได้เลข TKT ซ้ำ
            $concert = Concert::query()->whereKey($concertId)->lockForUpdate()->firstOrFail();
            $ticket = Ticket::query()->whereKey($old->t_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->whereKey($ticket->t_booking_id)->lockForUpdate()->firstOrFail();
            $seats = $this->lockSeats($ticket, $newSeatId);
            /* --- End: ล็อกข้อมูลตามลำดับ --- */

            $this->assertReissuable($ticket, $booking, $concert);
            $newSeat = $seats->get($newSeatId);
            $oldSeat = $ticket->t_seat_id === null ? null : $seats->get((int) $ticket->t_seat_id);
            $newZone = $this->findNewSeatZone($newSeat, $concert);
            $this->assertSeatAvailable($newSeat, $ticket);

            /* --- Start: ยกเลิกตั๋วเดิม และออกตั๋วใหม่ (ต้อง void ก่อนสร้างใหม่ ไม่งั้น slot_no ซ้ำ) --- */
            $ticketCode = TicketCodeGenerator::nextCodes($concert, 1)[0];
            $ticket->update(['status' => Ticket::STATUS_VOID, 'voided_at' => now()]);

            $created = Ticket::query()->create([
                't_booking_id' => $booking->b_id,
                't_zone_id' => $newZone->z_id,
                't_seat_id' => $newSeat->s_id,
                'qr_code' => TicketCodeGenerator::makeQrCode($booking->b_id . ':' . $ticketCode),
                'is_used' => false,
                'ticket_code' => $ticketCode,
                'seat_label_snapshot' => $newSeat->label(),
                'status' => Ticket::STATUS_VALID,
                'slot_no' => $ticket->slot_no,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ticket->update(['t_replaced_by_ticket_id' => $created->t_id]);
            /* --- End: ยกเลิกตั๋วเดิม และออกตั๋วใหม่ --- */

            // ที่นั่งเดิมกลับเป็นว่าง ที่นั่งใหม่เป็นขายแล้ว (ถ้าเลือกที่นั่งเดิมไม่ต้องเปลี่ยนสถานะ)
            if ($oldSeat !== null && (int) $oldSeat->s_id !== (int) $newSeat->s_id) {
                $oldSeat->unlockSeat();
                $newSeat->confirmSeat();
            }

            AuditLog::record(AuditLog::TYPE_TICKET_VALIDATION_AND_REISSUE, [
                'action' => 'ticket_reissued',
                'order_code' => (string) $booking->order_code_reserved,
                'old_ticket_id' => (int) $ticket->t_id,
                'old_ticket_code' => (string) $ticket->ticket_code,
                'new_ticket_id' => (int) $created->t_id,
                'new_ticket_code' => (string) $created->ticket_code,
                'old_seat_id' => $oldSeat?->s_id,
                'new_seat_id' => (int) $newSeat->s_id,
                'old_zone_id' => (int) $ticket->t_zone_id,
                'new_zone_id' => (int) $newZone->z_id,
            ], (int) $actor->u_id, $ipAddress);

            return $created;
        });
    }

    /**
     * assertReissuable($ticket, $booking, $concert)
     * ตรวจว่าตั๋วออกใหม่ได้: ไม่ใช่โซนยืน ตั๋วยังใช้ได้ ยังไม่ถูกใช้เข้างาน ชำระเงินแล้ว และคอนเสิร์ตยังไม่สิ้นสุด
     *
     * @param Ticket $ticket ตั๋วเดิม
     * @param Booking $booking การจองของตั๋ว
     * @param Concert $concert คอนเสิร์ตของตั๋ว
     * @return void ไม่มีค่าส่งกลับ
     * @throws ValidationException เมื่อออกตั๋วใหม่ไม่ได้
     */
    public function assertReissuable(Ticket $ticket, Booking $booking, Concert $concert): void
    {
        $message = match (true) {
            $booking->isStanding() => 'ตั๋วโซนยืนออกตั๋วใหม่ไม่ได้',
            $ticket->status !== Ticket::STATUS_VALID => 'ตั๋วใบนี้ถูกยกเลิกหรือออกใบใหม่แทนไปแล้ว',
            (bool) $ticket->is_used => 'ตั๋วใบนี้ใช้เข้างานแล้ว ออกตั๋วใหม่ไม่ได้',
            $booking->paymentStatus() !== Booking::PAYMENT_PAID => 'การจองนี้ยังไม่ชำระเงินหรือถูกยกเลิกแล้ว ออกตั๋วใหม่ไม่ได้',
            $concert->displayStatus() === Concert::DISPLAY_COMPLETED => 'คอนเสิร์ตสิ้นสุดแล้ว ออกตั๋วใหม่ไม่ได้',
            default => null,
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['ticket' => $message]);
        }
    }

    /**
     * lockSeats($ticket, $newSeatId)
     * ล็อกที่นั่งเดิมและที่นั่งใหม่เรียงตามรหัส (กัน deadlock เมื่อสองคนย้ายที่นั่งสลับกัน)
     *
     * @param Ticket $ticket ตั๋วเดิม
     * @param int $newSeatId รหัสที่นั่งใหม่
     * @return \Illuminate\Database\Eloquent\Collection ที่นั่งที่ล็อกแล้ว คีย์คือ s_id
     * @throws ValidationException เมื่อไม่พบที่นั่งใหม่
     */
    private function lockSeats(Ticket $ticket, int $newSeatId): \Illuminate\Database\Eloquent\Collection
    {
        $seatIds = collect([$ticket->t_seat_id, $newSeatId])
            ->filter()
            ->map(fn ($seatId) => (int) $seatId)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $seats = Seat::query()->whereIn('s_id', $seatIds)->orderBy('s_id')->lockForUpdate()->get()->keyBy('s_id');

        if (! $seats->has($newSeatId)) {
            throw ValidationException::withMessages(['seat_id' => 'ไม่พบที่นั่งนี้ กรุณาโหลดผังใหม่']);
        }

        return $seats;
    }

    /**
     * findNewSeatZone($seat, $concert)
     * โซนของที่นั่งใหม่ ต้องเป็นโซนที่นั่งของคอนเสิร์ตเดียวกัน (ข้ามโซนได้ ไม่เทียบราคา)
     *
     * @param Seat $seat ที่นั่งใหม่
     * @param Concert $concert คอนเสิร์ตของตั๋ว
     * @return Zone โซนของที่นั่งใหม่
     * @throws ValidationException เมื่อที่นั่งไม่อยู่ในโซนที่นั่งของคอนเสิร์ตนี้
     */
    private function findNewSeatZone(Seat $seat, Concert $concert): Zone
    {
        $zone = Zone::query()
            ->whereKey($seat->s_zone_id)
            ->where('z_concert_id', $concert->c_id)
            ->where('zone_type', Zone::TYPE_SEATED)
            ->first();

        if (! $zone) {
            throw ValidationException::withMessages(['seat_id' => 'ที่นั่งนี้ไม่อยู่ในโซนที่นั่งของคอนเสิร์ตนี้']);
        }

        return $zone;
    }

    /**
     * assertSeatAvailable($seat, $ticket)
     * ตรวจว่าที่นั่งใหม่ว่างจริง (ที่นั่งเดิมของตั๋วนี้เลือกซ้ำได้) และไม่มีตั๋วที่ใช้งานได้ถืออยู่
     *
     * @param Seat $seat ที่นั่งใหม่
     * @param Ticket $ticket ตั๋วเดิม
     * @return void ไม่มีค่าส่งกลับ
     * @throws ValidationException เมื่อที่นั่งถูกจองไปแล้ว หรือไม่เปิดให้บริการ
     */
    private function assertSeatAvailable(Seat $seat, Ticket $ticket): void
    {
        $isCurrentSeat = (int) $seat->s_id === (int) $ticket->t_seat_id;

        $isUnavailable = strtoupper((string) $seat->seat_status) !== Seat::SEAT_AVAILABLE
            || (! $isCurrentSeat && $seat->displayStatus() !== Seat::DISPLAY_AVAILABLE)
            || Ticket::query()
                ->where('t_seat_id', $seat->s_id)
                ->where('status', Ticket::STATUS_VALID)
                ->where('t_id', '!=', $ticket->t_id)
                ->exists();

        if ($isUnavailable) {
            throw ValidationException::withMessages(['seat_id' => 'ที่นั่งนี้ถูกเลือกไปแล้วหรือไม่เปิดให้บริการ กรุณาเลือกที่นั่งอื่น']);
        }
    }
}
