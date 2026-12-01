<?php

/**
 * TicketIssued
 * แจ้งเจ้าของการจองว่าระบบออกบัตรแล้ว
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;

class TicketIssued implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use SerializesModels;

    /**
     * __construct(bookingId, sequence, serverTime, ticketCount)
     * เตรียมจำนวนบัตรที่ออกโดยไม่ส่ง ticket code ไปใน event
     *
     * @param int $bookingId รหัสการจอง
     * @param int $sequence ลำดับ event ภายในการจอง
     * @param string $serverTime เวลาอ้างอิงจาก server
     * @param int $ticketCount จำนวนบัตรที่ออก
     * @return void
     */
    public function __construct(
        public int $bookingId,
        public int $sequence,
        public string $serverTime,
        public int $ticketCount,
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
        return 'TicketIssued';
    }

    /**
     * broadcastWith()
     * ส่งข้อมูลสรุปการออกบัตร
     *
     * @return array<string, int|string> payload
     */
    public function broadcastWith(): array
    {
        return [
            'booking_id' => $this->bookingId,
            'sequence' => $this->sequence,
            'server_time' => $this->serverTime,
            'ticket_count' => $this->ticketCount,
        ];
    }
}
