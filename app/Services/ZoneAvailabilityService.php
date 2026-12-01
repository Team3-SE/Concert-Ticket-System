<?php

/**
 * ZoneAvailabilityService
 * สร้าง snapshot ที่นั่งและกระจาย event หลังการเปลี่ยนสถานะ commit แล้ว
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Services;

use App\Events\BookingStatusChanged;
use App\Events\TicketIssued;
use App\Events\ZoneAvailabilityChanged;
use App\Events\ZoneSeatsChanged;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Concert;
use App\Models\Seat;
use App\Models\Zone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ZoneAvailabilityService
{
    private const ZONE_SEQUENCE_PREFIX = 'realtime:zone:sequence:';

    private const BOOKING_SEQUENCE_PREFIX = 'realtime:booking:sequence:';

    private const MAX_SEAT_DELTA = 200;

    /**
     * snapshot(concert)
     * อ่านสถานะล่าสุดของทุกโซนจากฐานข้อมูล
     *
     * @param Concert $concert คอนเสิร์ตที่ต้องการอ่านข้อมูล
     * @return array<string, mixed> เวลา server และ snapshot ของโซน
     */
    public function snapshot(Concert $concert): array
    {
        $concert->load(['zones.seats', 'zones.inventory']);

        return [
            'server_time' => now()->toIso8601String(),
            'zones' => $concert->zones->map(fn (Zone $zone) => $this->zoneSnapshot($zone))->values()->all(),
        ];
    }

    /**
     * afterBookingTransition(bookingId, paymentStatus, ticketCount)
     * จัดคิว event ที่นั่งและสถานะ booking ไว้หลัง transaction ชั้นนอก commit
     *
     * @param int $bookingId รหัสการจอง
     * @param string|null $paymentStatus สถานะ payment attempt ล่าสุด
     * @param int|null $ticketCount จำนวนบัตรที่ออกเมื่อชำระสำเร็จ
     * @return void
     */
    public function afterBookingTransition(int $bookingId, ?string $paymentStatus = null, ?int $ticketCount = null): void
    {
        DB::afterCommit(function () use ($bookingId, $paymentStatus, $ticketCount): void {
            $booking = Booking::with(['zone.seats', 'zone.inventory', 'bookingSeats.seat'])->findOrFail($bookingId);
            $this->broadcastZoneChange($booking);
            $this->broadcastBookingStatus($booking, $paymentStatus);

            if ($ticketCount !== null) {
                event(new TicketIssued(
                    (int) $booking->b_id,
                    $this->nextBookingSequence((int) $booking->b_id),
                    now()->toIso8601String(),
                    $ticketCount,
                ));
            }
        });
    }

    /**
     * afterPaymentTransition(bookingId, paymentStatus)
     * แจ้งสถานะ attempt ที่เปลี่ยนโดยยังคง booking ไว้ให้ลองจ่ายซ้ำได้
     *
     * @param int $bookingId รหัสการจอง
     * @param string $paymentStatus สถานะ payment attempt
     * @return void
     */
    public function afterPaymentTransition(int $bookingId, string $paymentStatus): void
    {
        DB::afterCommit(function () use ($bookingId, $paymentStatus): void {
            $booking = Booking::findOrFail($bookingId);
            $this->broadcastBookingStatus($booking, $paymentStatus);
        });
    }

    /**
     * currentBookingSequence(bookingId)
     * อ่าน sequence ล่าสุดที่ client ใช้ตรวจ event ขาดหาย
     *
     * @param int $bookingId รหัสการจอง
     * @return int sequence ล่าสุด
     */
    public function currentBookingSequence(int $bookingId): int
    {
        return (int) Cache::store('redis')->get(self::BOOKING_SEQUENCE_PREFIX.$bookingId, 0);
    }

    /**
     * zoneSnapshot(zone)
     * แปลงสถานะในฐานข้อมูลเป็นข้อมูลสาธารณะสำหรับผังที่นั่ง
     *
     * @param Zone $zone โซนที่ต้องการแปลง
     * @return array<string, mixed> รายละเอียดและสถานะที่นั่งของโซน
     */
    private function zoneSnapshot(Zone $zone): array
    {
        $states = $zone->isStanding()
            ? collect()
            : $zone->seats->map(fn (Seat $seat) => [
                'seat' => $seat->label(),
                'state' => $this->seatState($seat),
            ])->values();
        $availableCount = $zone->isStanding()
            ? $zone->getAvailableCapacity()
            : $states->where('state', Seat::STATUS_AVAILABLE)->count();
        $capacity = $zone->isStanding() ? (int) $zone->capacity : $zone->seats->count();

        return [
            'zone_id' => (int) $zone->z_id,
            'name' => $zone->name,
            'zone_type' => $zone->zone_type,
            'price' => (int) $zone->price,
            'seats' => $availableCount,
            'available_count' => $availableCount,
            'capacity' => $capacity,
            'color' => $zone->color,
            'rows' => $zone->isStanding() ? [] : $zone->seats->pluck('row')->unique()->sort()->values()->all(),
            'cols' => $zone->isStanding() ? [] : $zone->seats->pluck('number')->unique()->sort()->values()->all(),
            'occupied' => $states->whereIn('state', [Seat::STATUS_RESERVED, Seat::STATUS_SOLD, 'UNAVAILABLE'])->pluck('seat')->values()->all(),
            'pending' => $states->where('state', Seat::STATUS_LOCKED)->pluck('seat')->values()->all(),
            'states' => $states->all(),
            'sequence' => (int) Cache::store('redis')->get($this->zoneSequenceKey((int) $zone->z_id), 0),
        ];
    }

    /**
     * broadcastZoneChange(booking)
     * ส่งสถานะโซนยืนหรือ delta ของที่นั่งหลัง commit
     *
     * @param Booking $booking booking ที่เพิ่งเปลี่ยนสถานะ
     * @return void
     */
    private function broadcastZoneChange(Booking $booking): void
    {
        $zone = $booking->zone;
        $availableCount = $zone->getAvailableCapacity();
        $sequence = $this->nextZoneSequence((int) $zone->z_id);
        $serverTime = now()->toIso8601String();

        if ($zone->isStanding()) {
            event(new ZoneAvailabilityChanged(
                (int) $zone->z_id,
                $sequence,
                $serverTime,
                $availableCount,
                (int) $zone->capacity,
            ));

            return;
        }

        $changes = $booking->bookingSeats
            ->filter(fn (BookingSeat $bookingSeat) => $bookingSeat->seat !== null)
            ->map(fn (BookingSeat $bookingSeat) => [
                'seat' => $bookingSeat->seat->label(),
                'state' => $this->seatState($bookingSeat->seat),
            ])->values()->all();
        $snapshot = null;

        if (count($changes) > self::MAX_SEAT_DELTA) {
            $snapshot = $zone->seats->map(fn (Seat $seat) => [
                'seat' => $seat->label(),
                'state' => $this->seatState($seat),
            ])->values()->all();
            $changes = [];
        }

        event(new ZoneSeatsChanged(
            (int) $zone->z_id,
            $sequence,
            $serverTime,
            $availableCount,
            $changes,
            $snapshot,
        ));
    }

    /**
     * broadcastBookingStatus(booking, paymentStatus)
     * ส่งสถานะ booking ไปยัง private channel ของผู้จอง
     *
     * @param Booking $booking booking ที่เปลี่ยนสถานะ
     * @param string|null $paymentStatus สถานะ payment attempt ล่าสุด
     * @return void
     */
    private function broadcastBookingStatus(Booking $booking, ?string $paymentStatus): void
    {
        $secondsLeft = $booking->expiry_time
            ? max(0, (int) now()->diffInSeconds($booking->expiry_time, false))
            : 0;

        event(new BookingStatusChanged(
            (int) $booking->b_id,
            $this->nextBookingSequence((int) $booking->b_id),
            now()->toIso8601String(),
            (string) $booking->status,
            $paymentStatus,
            $secondsLeft,
        ));
    }

    /**
     * seatState(seat)
     * ซ่อนสถานะ booking ของที่นั่งที่ปิดใช้งาน
     *
     * @param Seat $seat ที่นั่งที่ตรวจสอบ
     * @return string สถานะสาธารณะของที่นั่ง
     */
    private function seatState(Seat $seat): string
    {
        if ($seat->seat_status !== Seat::SEAT_ACTIVE) {
            return 'UNAVAILABLE';
        }

        return in_array($seat->seat_booking_status, [
            Seat::STATUS_AVAILABLE,
            Seat::STATUS_LOCKED,
            Seat::STATUS_RESERVED,
            Seat::STATUS_SOLD,
        ], true)
            ? (string) $seat->seat_booking_status
            : 'UNAVAILABLE';
    }

    /**
     * nextZoneSequence(zoneId)
     * เพิ่มลำดับ event แบบ atomic ใน Redis
     *
     * @param int $zoneId รหัสโซน
     * @return int ลำดับใหม่
     */
    private function nextZoneSequence(int $zoneId): int
    {
        return (int) Cache::store('redis')->increment($this->zoneSequenceKey($zoneId));
    }

    /**
     * nextBookingSequence(bookingId)
     * เพิ่มลำดับ event แบบ atomic ใน Redis
     *
     * @param int $bookingId รหัสการจอง
     * @return int ลำดับใหม่
     */
    private function nextBookingSequence(int $bookingId): int
    {
        return (int) Cache::store('redis')->increment(self::BOOKING_SEQUENCE_PREFIX.$bookingId);
    }

    /**
     * zoneSequenceKey(zoneId)
     * คืน cache key ของลำดับ event ในโซน
     *
     * @param int $zoneId รหัสโซน
     * @return string cache key
     */
    private function zoneSequenceKey(int $zoneId): string
    {
        return self::ZONE_SEQUENCE_PREFIX.$zoneId;
    }
}
