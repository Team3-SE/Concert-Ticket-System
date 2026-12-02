<?php

/**
 * ZoneAvailabilityChanged
 * แจ้งว่าจำนวนที่ยังจองได้ของโซนเปลี่ยน (ใช้กับโซนยืน GA ที่ไม่มีเลขที่นั่ง)
 * ใช้ช่องเดียวกับ ZoneSeatsChanged: concert.{concertId}.zones.{zoneId} (สาธารณะ)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 02/12/2569
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Events;

use App\Services\SeatRealtime;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class ZoneAvailabilityChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * __construct($concertId, $zoneId, $zoneAvailable)
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param int $zoneId รหัสโซน
     * @param int $zoneAvailable จำนวนที่ยังจองได้ของโซนหลังเปลี่ยน
     */
    public function __construct(public int $concertId, public int $zoneId, public int $zoneAvailable) {}

    /**
     * channelName()
     * ชื่อช่องของโซนนี้
     *
     * @return string ชื่อช่อง
     */
    public function channelName(): string
    {
        return "concert.{$this->concertId}.zones.{$this->zoneId}";
    }

    /**
     * broadcastOn()
     * ช่องสาธารณะของโซน
     *
     * @return array ช่องที่ส่งไป
     */
    public function broadcastOn(): array
    {
        return [new Channel($this->channelName())];
    }

    /**
     * broadcastAs()
     * ชื่อ event ฝั่งเว็บ (ฟังด้วย .ZoneAvailabilityChanged)
     *
     * @return string ชื่อ event
     */
    public function broadcastAs(): string
    {
        return 'ZoneAvailabilityChanged';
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
            'concertId' => $this->concertId,
            'zoneId' => $this->zoneId,
            'zoneAvailable' => $this->zoneAvailable,
        ] + SeatRealtime::meta($this->channelName());
    }
}
