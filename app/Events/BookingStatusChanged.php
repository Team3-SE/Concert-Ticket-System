<?php

/**
 * BookingStatusChanged
 * แจ้งหน้า Checkout ของเจ้าของการจองว่าสถานะการจอง/การชำระเงินเปลี่ยน
 * CONFIRMED = ชำระสำเร็จ, CANCELLED (reason EXPIRED หรือ CANCELLED) = ปล่อยที่นั่งแล้ว,
 * PENDING_PAYMENT + paymentStatus FAILED + retryable = ชำระไม่สำเร็จแต่ยังลองใหม่ได้ (ที่นั่งยังถูกล็อกจนหมดเวลา)
 * ช่อง private concert.{concertId}.bookings.{bookingId} (เฉพาะเจ้าของการจอง)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 02/12/2569
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Events;

use App\Services\SeatRealtime;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class BookingStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * __construct($concertId, $bookingId, $status, $reason, $paymentStatus, $retryable)
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param int $bookingId รหัสการจอง
     * @param string $status สถานะการจอง PENDING_PAYMENT | CONFIRMED | CANCELLED
     * @param string|null $reason EXPIRED | CANCELLED เมื่อการจองถูกยกเลิก
     * @param string|null $paymentStatus สถานะ attempt ล่าสุด PENDING | COMPLETED | FAILED
     * @param bool $retryable true = ชำระใหม่ได้ (การจองยังไม่หมดเวลา)
     */
    public function __construct(
        public int $concertId,
        public int $bookingId,
        public string $status,
        public ?string $reason,
        public ?string $paymentStatus,
        public bool $retryable,
    ) {}

    /**
     * channelName()
     * ชื่อช่อง private ของการจองนี้
     *
     * @return string ชื่อช่อง
     */
    public function channelName(): string
    {
        return "concert.{$this->concertId}.bookings.{$this->bookingId}";
    }

    /**
     * broadcastOn()
     * ช่อง private ของการจอง
     *
     * @return array ช่องที่ส่งไป
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->channelName())];
    }

    /**
     * broadcastAs()
     * ชื่อ event ฝั่งเว็บ (ฟังด้วย .BookingStatusChanged)
     *
     * @return string ชื่อ event
     */
    public function broadcastAs(): string
    {
        return 'BookingStatusChanged';
    }

    /**
     * broadcastWith()
     * ข้อมูลที่ส่งให้หน้าเว็บ (พร้อม server_time และ sequence)
     *
     * @return array ข้อมูลที่ส่ง
     */
    public function broadcastWith(): array
    {
        return [
            'bookingId' => $this->bookingId,
            'status' => $this->status,
            'reason' => $this->reason,
            'paymentStatus' => $this->paymentStatus,
            'retryable' => $this->retryable,
        ] + SeatRealtime::meta($this->channelName());
    }
}
