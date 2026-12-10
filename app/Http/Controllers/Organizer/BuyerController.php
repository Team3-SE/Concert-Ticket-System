<?php

/**
 * BuyerController
 * หน้ารายการผู้ซื้อตั๋วของ Organizer: เลือกคอนเสิร์ต ค้นหา กรองโซน/สถานะ แบ่งหน้า และออกตั๋วใหม่
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 10/12/2569 67160141 พรไพลิน ศรีภา
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\Zone;
use App\Services\BuyerListService;
use App\Services\SeatMapService;
use App\Services\SeatRealtime;
use App\Services\TicketCodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BuyerController extends Controller
{
    // ความยาวคำค้นหาสูงสุด (เท่ากับหน้าจัดการคอนเสิร์ต)
    private const MAX_SEARCH_LENGTH = 120;

    /**
     * __construct($buyers)
     * รับ Service ที่ดึงข้อมูลรายการผู้ซื้อตั๋ว
     *
     * @param BuyerListService $buyers ข้อมูลรายการผู้ซื้อตั๋ว
     */
    public function __construct(private readonly BuyerListService $buyers)
    {
    }

    /**
     * index($request)
     * แสดงตารางผู้ซื้อของคอนเสิร์ตที่เลือก (?concert_id=) ถ้าไม่ส่งจะใช้คอนเสิร์ตแรกใน dropdown
     * คอนเสิร์ตขององค์กรอื่น หรือที่ยังไม่เปิดขาย ได้ 404
     *
     * @param Request $request concert_id, q, zone_id, status, page
     * @return View organizer.buyers.index
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'concert_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:' . self::MAX_SEARCH_LENGTH],
            'zone_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(BuyerListService::STATUS_LABELS))],
        ]);
        $filters = [
            'q' => trim((string) ($validated['q'] ?? '')),
            'zone_id' => (string) ($validated['zone_id'] ?? ''),
            'status' => (string) ($validated['status'] ?? ''),
        ];

        $organizationId = $this->getOrganizationId();
        $concerts = $this->buyers->concertsForPicker($organizationId);
        $concertId = (int) ($validated['concert_id'] ?? ($concerts[0]['id'] ?? 0));
        $selectedConcert = collect($concerts)->firstWhere('id', $concertId);

        if (isset($validated['concert_id']) && ! $selectedConcert) {
            abort(404, 'ไม่พบคอนเสิร์ตนี้ในองค์กรของคุณ หรือยังไม่เปิดขาย');
        }

        $concert = $selectedConcert
            ? Concert::query()->where('c_organization_id', $organizationId)->findOrFail($concertId)
            : null;

        return view('organizer.buyers.index', [
            'concerts' => $concerts,
            'selectedConcert' => $selectedConcert,
            'zones' => $concert ? $this->buyers->zones($concert) : [],
            'zoneColors' => $concert ? $this->buyers->zoneColors($concert) : [],
            'statusOptions' => BuyerListService::STATUS_LABELS,
            'statusBadges' => BuyerListService::STATUS_BADGES,
            'filters' => $filters,
            'rows' => $concert
                ? $this->buyers->paginate($concert, $filters)
                : new LengthAwarePaginator([], 0, BuyerListService::PER_PAGE),
        ]);
    }

    /**
     * seatMap($request, $ticketId)
     * ส่งข้อมูลผู้ซื้อและผังที่นั่งของตั๋วที่ผู้จัดในองค์กรเป็นเจ้าของ
     *
     * @param Request $request zone_id (optional)
     * @param int $ticketId รหัสตั๋ว
     * @return JsonResponse ข้อมูลสำหรับ popup ออกตั๋วใหม่
     */
    public function seatMap(Request $request, int $ticketId): JsonResponse
    {
        $validated = $request->validate(['zone_id' => ['nullable', 'integer']]);
        $organizationId = $this->getOrganizationId();

        $ticket = $this->queryOwnedTickets($organizationId)
            ->with(['booking.customer', 'booking.customerOrder', 'booking.zone.concert', 'zone', 'seat'])
            ->findOrFail($ticketId);
        $booking = $ticket->booking;
        $concert = $booking->zone->concert;
        $this->assertReissuable($ticket, $booking, $concert);
        abort_unless($ticket->zone && (int) $ticket->zone->z_concert_id === (int) $concert->c_id, 404, 'ไม่พบโซนของตั๋วใบนี้ในคอนเสิร์ต');

        if ($booking->isStanding()) {
            abort_unless($ticket->zone->isStanding(), 404, 'โซนของตั๋วไม่ตรงกับการจอง');

            return response()->json([
                'ticket' => $this->buildTicketDetails($ticket, $booking, $ticket->zone),
                'buyer' => $this->buildBuyerDetails($booking),
                'payment_status' => ['value' => $booking->paymentStatus(), 'label' => $booking->paymentStatusLabel()],
                'zone_id' => (int) $ticket->t_zone_id,
                'zones' => [],
                'seat_map' => null,
            ]);
        }

        // เลือกดูผังได้ทุกโซนที่นั่งของคอนเสิร์ต แต่ย้ายที่นั่งได้เฉพาะโซนราคาเท่าตั๋วเดิม (can_move)
        $zones = $this->querySeatedZones($concert)->get();
        $eligibleZones = $this->getEligibleSeatedZones($booking, $concert);
        $zoneId = (int) ($validated['zone_id'] ?? $ticket->t_zone_id);
        $selectedZone = $zones->firstWhere('z_id', $zoneId);
        abort_unless($selectedZone, 404, 'ไม่พบโซนนี้ในคอนเสิร์ต');

        return response()->json([
            'ticket' => $this->buildTicketDetails($ticket, $booking, $ticket->zone),
            'buyer' => $this->buildBuyerDetails($booking),
            'payment_status' => ['value' => $booking->paymentStatus(), 'label' => $booking->paymentStatusLabel()],
            'zone_id' => (int) $selectedZone->z_id,
            'zones' => $zones->map(fn (Zone $zone) => [
                'id' => (int) $zone->z_id,
                'name' => (string) $zone->name,
                'color' => $zone->color ?: SeatMapService::DEFAULT_ZONE_COLOR,
                'can_move' => $eligibleZones->contains('z_id', $zone->z_id),
            ])->values(),
            'seat_map' => SeatMapService::forZone(
                $selectedZone,
                (int) $selectedZone->z_id === (int) $ticket->t_zone_id ? (int) $ticket->t_seat_id : null
            ),
        ]);
    }

    /**
     * reissue($request, $ticketId)
     * ยกเลิกตั๋วเดิมและออกตั๋วใหม่ โดยเปลี่ยนที่นั่งได้เฉพาะโซนราคาเท่าเดิม
     *
     * @param Request $request seat_id (ไม่มีเมื่อเป็นตั๋วโซนยืน)
     * @param int $ticketId รหัสตั๋วเดิม
     * @return JsonResponse ตั๋วใหม่ที่ออกสำเร็จ
     * @throws ValidationException ไม่ได้เลือกที่นั่ง หรือที่นั่งใหม่ใช้ไม่ได้
     */
    public function reissue(Request $request, int $ticketId): JsonResponse
    {
        $validated = $request->validate(
            ['seat_id' => ['nullable', 'integer']],
            ['seat_id.integer' => 'รหัสที่นั่งไม่ถูกต้อง กรุณาเลือกที่นั่งใหม่']
        );
        $organizationId = $this->getOrganizationId();

        $concertId = (int) $this->queryOwnedTickets($organizationId)->with('booking.zone')
            ->findOrFail($ticketId)->booking->zone->z_concert_id;

        $replacement = DB::transaction(function () use ($ticketId, $concertId, $organizationId, $validated, $request) {
            // ต้องล็อกคอนเสิร์ตเป็นคำสั่งแรก: ถ้าอ่านข้อมูลอื่นก่อน จะไม่เห็นเลขตั๋วที่คนอื่นเพิ่งออกระหว่างรอ แล้วได้เลข TKT ซ้ำ
            $concert = Concert::query()->whereKey($concertId)->lockForUpdate()->firstOrFail();
            $ticket = $this->queryOwnedTickets($organizationId)
                ->lockForUpdate()
                ->findOrFail($ticketId);
            $booking = Booking::query()->whereKey($ticket->t_booking_id)->lockForUpdate()->firstOrFail();
            $this->assertReissuable($ticket, $booking, $concert);
            $currentZone = Zone::query()->whereKey($ticket->t_zone_id)->firstOrFail();
            abort_unless(
                (int) $currentZone->z_concert_id === (int) $concert->c_id
                    && ($booking->isStanding()
                        ? $currentZone->isStanding()
                        : $currentZone->zone_type === Zone::TYPE_SEATED
                            && (string) $currentZone->price === (string) $booking->zone_price_snapshot),
                404,
                'โซนหรือราคาของตั๋วไม่ตรงกับการจอง'
            );

            /* --- Start: ตรวจและล็อกที่นั่งใหม่ --- */
            if ($booking->isStanding()) {
                if (($validated['seat_id'] ?? null) !== null) {
                    throw ValidationException::withMessages(['seat_id' => 'ตั๋วโซนยืนไม่ต้องเลือกที่นั่ง']);
                }

                $zone = Zone::query()
                    ->whereKey($ticket->t_zone_id)
                    ->where('z_concert_id', $concert->c_id)
                    ->where('zone_type', Zone::TYPE_STANDING)
                    ->firstOrFail();
                $seat = null;
                $seatLabel = 'บัตรยืน';
            } else {
                if (empty($validated['seat_id'])) {
                    throw ValidationException::withMessages(['seat_id' => 'กรุณาเลือกที่นั่งใหม่']);
                }

                $eligibleZones = $this->getEligibleSeatedZones($booking, $concert);
                $seat = Seat::query()
                    ->whereKey($validated['seat_id'])
                    ->first();

                if (! $seat || ! $eligibleZones->contains('z_id', (int) $seat->s_zone_id)) {
                    throw ValidationException::withMessages(['seat_id' => 'ที่นั่งนี้ไม่อยู่ในโซนที่สามารถเปลี่ยนได้']);
                }

                $seatIds = collect([$ticket->t_seat_id, $seat->s_id])
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->sort()
                    ->all();
                $lockedSeats = Seat::query()
                    ->whereIn('s_id', $seatIds)
                    ->orderBy('s_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('s_id');
                $seat = $lockedSeats->get((int) $seat->s_id);
                $oldSeat = $ticket->t_seat_id === null ? null : $lockedSeats->get((int) $ticket->t_seat_id);

                if (! $seat || ! $oldSeat || (int) $oldSeat->s_zone_id !== (int) $ticket->t_zone_id) {
                    throw ValidationException::withMessages(['seat_id' => 'ไม่พบข้อมูลที่นั่ง กรุณาโหลดผังใหม่']);
                }

                if (
                    strtoupper((string) $seat->seat_status) !== Seat::SEAT_AVAILABLE
                    || ((int) $seat->s_id !== (int) $ticket->t_seat_id && $seat->displayStatus() !== Seat::DISPLAY_AVAILABLE)
                    || Ticket::query()->where('t_seat_id', $seat->s_id)
                        ->where('status', Ticket::STATUS_VALID)
                        ->where('t_id', '!=', $ticket->t_id)
                        ->exists()
                ) {
                    throw ValidationException::withMessages(['seat_id' => 'ที่นั่งนี้ถูกเลือกไปแล้ว กรุณาเลือกที่นั่งอื่น']);
                }

                $zone = $eligibleZones->firstWhere('z_id', (int) $seat->s_zone_id);
                $seatLabel = $seat->label();
            }
            /* --- End: ตรวจและล็อกที่นั่งใหม่ --- */

            /* --- Start: ยกเลิกตั๋วเดิม ออกตั๋วใหม่ และย้ายที่นั่ง --- */
            $ticketCodes = TicketCodeGenerator::nextCodes($concert, 1);
            $oldSeatId = $ticket->t_seat_id === null ? null : (int) $ticket->t_seat_id;
            $newSeatId = $seat?->s_id === null ? null : (int) $seat->s_id;

            $ticket->update([
                'status' => Ticket::STATUS_VOID,
                'voided_at' => now(),
                'updated_at' => now(),
            ]);

            $newTicket = Ticket::query()->create([
                't_booking_id' => $booking->b_id,
                't_zone_id' => $zone->z_id,
                't_seat_id' => $newSeatId,
                'qr_code' => TicketCodeGenerator::makeQrCode($booking->b_id . ':' . $ticketCodes[0]),
                'is_used' => false,
                'ticket_code' => $ticketCodes[0],
                'seat_label_snapshot' => $seatLabel,
                'status' => Ticket::STATUS_VALID,
                't_replaced_by_ticket_id' => null,
                'slot_no' => $ticket->slot_no,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ticket->update(['t_replaced_by_ticket_id' => $newTicket->t_id]);

            if ($oldSeatId !== null && $newSeatId !== $oldSeatId) {
                DB::table('booking_seat')
                    ->where('bs_booking_id', $booking->b_id)
                    ->where('bs_seat_id', $oldSeatId)
                    ->delete();
                DB::table('booking_seat')->updateOrInsert([
                    'bs_booking_id' => $booking->b_id,
                    'bs_seat_id' => $newSeatId,
                ], [
                    'seat_label_snapshot' => $seatLabel,
                ]);

                $oldSeat->unlockSeat();
                $seat->confirmSeat();
            }
            /* --- End: ยกเลิกตั๋วเดิม ออกตั๋วใหม่ และย้ายที่นั่ง --- */

            AuditLog::record(AuditLog::TYPE_TICKET_VALIDATION_AND_REISSUE, [
                'action' => 'ticket_reissued',
                'order_code' => (string) $booking->order_code_reserved,
                'old_ticket_id' => (int) $ticket->t_id,
                'old_ticket_code' => (string) $ticket->ticket_code,
                'new_ticket_id' => (int) $newTicket->t_id,
                'new_ticket_code' => (string) $newTicket->ticket_code,
                'old_seat_id' => $oldSeatId,
                'new_seat_id' => $newSeatId,
                'old_zone_id' => (int) $ticket->t_zone_id,
                'new_zone_id' => (int) $zone->z_id,
            ], (int) Auth::id(), $request->ip());

            // ส่งหลัง commit: ให้หน้าตรวจสอบคอนเสิร์ตดึงตัวเลขใหม่ (ที่นั่งแจ้งไปแล้วใน unlockSeat/confirmSeat)
            SeatRealtime::statsChanged((int) $concert->c_id, 'reissue');

            return ['ticketCode' => $newTicket->ticket_code, 'seatLabel' => $seatLabel];
        });

        return response()->json(['ok' => true] + $replacement);
    }

    /**
     * getOrganizationId()
     * รหัสองค์กรของผู้จัดที่เข้าสู่ระบบ
     *
     * @return int รหัสองค์กร
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 403 เมื่อบัญชียังไม่ได้ผูกกับองค์กร
     */
    private function getOrganizationId(): int
    {
        $organizationId = Auth::user()->u_organization_id;
        abort_if(! $organizationId, 403, 'บัญชีผู้จัดยังไม่ได้ผูกกับองค์กร');

        return (int) $organizationId;
    }

    /**
     * queryOwnedTickets($organizationId)
     * ตั๋วของคอนเสิร์ตที่องค์กรนี้เป็นเจ้าของ
     *
     * @param int $organizationId รหัสองค์กร
     * @return Builder query ของ ticket
     */
    private function queryOwnedTickets(int $organizationId): Builder
    {
        return Ticket::query()->whereHas('booking.zone.concert', fn (Builder $query) => $query
            ->where('concert.c_organization_id', $organizationId));
    }

    /**
     * assertReissuable($ticket, $booking, $concert)
     * ตรวจว่าตั๋วออกใหม่ได้: ไม่ใช่โซนยืน ยังไม่ถูกยกเลิก/ใช้งาน ชำระเงินแล้ว และคอนเสิร์ตยังไม่สิ้นสุด
     *
     * @param Ticket $ticket ตั๋วเดิม
     * @param Booking $booking การจองของตั๋ว
     * @param Concert $concert คอนเสิร์ตของตั๋ว
     * @return void ไม่มีค่าส่งกลับ
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 422 เมื่อออกตั๋วใหม่ไม่ได้
     */
    private function assertReissuable(Ticket $ticket, Booking $booking, Concert $concert): void
    {
        abort_if($booking->isStanding(), 422, 'ตั๋วโซนยืนออกตั๋วใหม่ไม่ได้');
        abort_if($ticket->status !== Ticket::STATUS_VALID, 422, 'ตั๋วใบนี้ถูกยกเลิกหรือออกใบใหม่แทนไปแล้ว');
        abort_if((bool) $ticket->is_used, 422, 'ตั๋วใบนี้ใช้เข้างานแล้ว ออกตั๋วใหม่ไม่ได้');
        abort_if($booking->paymentStatus() !== Booking::PAYMENT_PAID, 422, 'การจองนี้ยังไม่ชำระเงินหรือถูกยกเลิกแล้ว ออกตั๋วใหม่ไม่ได้');
        abort_if($concert->displayStatus() === Concert::DISPLAY_COMPLETED, 422, 'คอนเสิร์ตสิ้นสุดแล้ว ออกตั๋วใหม่ไม่ได้');
    }

    /**
     * getEligibleSeatedZones($booking, $concert)
     * โซนที่นั่งที่ย้ายไปได้ (ราคาเท่ากับตอนที่ซื้อ)
     *
     * @param Booking $booking การจองของตั๋ว
     * @param Concert $concert คอนเสิร์ตของตั๋ว
     * @return Collection รายการโซน
     */
    private function getEligibleSeatedZones(Booking $booking, Concert $concert): Collection
    {
        return $this->querySeatedZones($concert)
            ->where('price', $booking->zone_price_snapshot)
            ->get();
    }

    /**
     * querySeatedZones($concert)
     * โซนที่นั่งทั้งหมดของคอนเสิร์ต (ไม่รวมโซนยืน)
     *
     * @param Concert $concert คอนเสิร์ต
     * @return Builder query ของ zone
     */
    private function querySeatedZones(Concert $concert): Builder
    {
        return Zone::query()
            ->where('z_concert_id', $concert->c_id)
            ->where('zone_type', Zone::TYPE_SEATED)
            ->orderBy('z_id');
    }

    /**
     * buildTicketDetails($ticket, $booking, $zone)
     * ข้อมูลตั๋วที่แสดงใน popup ออกตั๋วใหม่
     *
     * @param Ticket $ticket ตั๋ว
     * @param Booking $booking การจองของตั๋ว
     * @param Zone $zone โซนของตั๋ว
     * @return array ข้อมูลตั๋ว
     */
    private function buildTicketDetails(Ticket $ticket, Booking $booking, Zone $zone): array
    {
        return [
            'id' => (int) $ticket->t_id,
            'order_code' => (string) ($booking->customerOrder?->order_code ?: $booking->order_code_reserved),
            'ticket_code' => (string) $ticket->ticket_code,
            'zone_name' => (string) ($zone->name ?: $booking->zone_name_snapshot),
            'zone_color' => $zone->color ?: SeatMapService::DEFAULT_ZONE_COLOR,
            'seat_label' => $ticket->seat_label_snapshot,
            'is_standing' => $booking->isStanding(),
        ];
    }

    /**
     * buildBuyerDetails($booking)
     * ชื่อและเบอร์โทรผู้ซื้อที่แสดงใน popup (ใช้ข้อมูล ณ เวลาที่ซื้อก่อน)
     *
     * @param Booking $booking การจอง
     * @return array name, phone
     */
    private function buildBuyerDetails(Booking $booking): array
    {
        $order = $booking->customerOrder;
        $customer = $booking->customer;
        $name = trim((string) ($order?->user_firstname_snapshot ?? $customer?->first_name) . ' '
            . (string) ($order?->user_lastname_snapshot ?? $customer?->last_name));

        return [
            'name' => $name !== '' ? BuyerListService::NAME_PREFIX . $name : '-',
            'phone' => (string) ($order?->user_phone_snapshot ?: $customer?->phone ?: '-'),
        ];
    }
}
