<?php

/**
 * BookingStatusChanged
 * แจ้งเจ้าของการจองเกี่ยวกับสถานะ booking และ payment ล่าสุด
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;

class BookingStatusChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use SerializesModels;

    /**
     * __construct(bookingId, sequence, serverTime, status, paymentStatus, secondsLeft)
     * เตรียมข้อมูลสถานะการจองสำหรับเจ้าของรายการ
     *
     * @param int $bookingId รหัสการจอง
     * @param int $sequence ลำดับ event ภายในการจอง
     * @param string $serverTime เวลาอ้างอิงจาก server
     * @param string $status สถานะการจอง
     * @param string|null $paymentStatus สถานะ payment attempt ล่าสุด
     * @param int $secondsLeft เวลาถือที่นั่งคงเหลือเป็นวินาที
     * @return void
     */
    public function __construct(
        public int $bookingId,
        public int $sequence,
        public string $serverTime,
        public string $status,
        public ?string $paymentStatus,
        public int $secondsLeft,
    ) {}

    /**
     * broadcastOn()
     * ระบุ private channel ของ booking
     *
     * @return array<PrivateChannel> ช่องทางส่วนตัวของผู้จอง
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('booking.'.$this->bookingId)];
    }

    /**
     * broadcastAs()
     * กำหนดชื่อ event ให้ตรงกับ client
     *
     * @return string ชื่อ event
     */
    public function broadcastAs(): string
    {
        return 'BookingStatusChanged';
    }

    /**
     * broadcastWith()
     * ส่งสถานะล่าสุดโดยไม่เปิดเผยข้อมูลผู้ซื้อ
     *
     * @return array<string, int|string|null> payload
     */
    public function broadcastWith(): array
    {
        return [
            'booking_id' => $this->bookingId,
            'sequence' => $this->sequence,
            'server_time' => $this->serverTime,
            'status' => $this->status,
            'payment_status' => $this->paymentStatus,
            'seconds_left' => $this->secondsLeft,
        ];
    }
}
