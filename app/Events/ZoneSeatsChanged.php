<?php

/**
 * ZoneSeatsChanged
 * แจ้งว่าสถานะที่นั่งของโซนนั่งเปลี่ยน (ว่าง / กำลังทำรายการ / ขายแล้ว) ส่งเฉพาะที่นั่งที่เปลี่ยน (delta)
 * ถ้าที่นั่งเปลี่ยนเกิน 200 ที่ใน event เดียว จะส่งเป็น snapshot (ไม่แนบรายการที่นั่ง) ให้หน้าเว็บดึงข้อมูลจริงใหม่
 * ช่องสาธารณะ concert.{concertId}.zones.{zoneId} ไม่มีข้อมูลส่วนตัวของผู้ซื้อ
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

class ZoneSeatsChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** จำนวนที่นั่งสูงสุดต่อ event ที่ส่งเป็น delta (เกินนี้ส่ง snapshot) */
    public const MAX_DELTA_SEATS = 200;

    /**
     * __construct($concertId, $zoneId, $status, $seats, $zoneAvailable)
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param int $zoneId รหัสโซน
     * @param string $status AVAILABLE | LOCKED | SOLD | DISABLED
     * @param array $seats ที่นั่งที่เปลี่ยน [['id' => 1, 'label' => 'A1'], ...]
     * @param int $zoneAvailable จำนวนที่ยังจองได้ของโซนหลังเปลี่ยน
     */
    public function __construct(
        public int $concertId,
        public int $zoneId,
        public string $status,
        public array $seats,
        public int $zoneAvailable,
    ) {}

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
     * ชื่อ event ฝั่งเว็บ (ฟังด้วย .ZoneSeatsChanged)
     *
     * @return string ชื่อ event
     */
    public function broadcastAs(): string
    {
        return 'ZoneSeatsChanged';
    }

    /**
     * broadcastWith()
     * ข้อมูลที่ส่งให้หน้าเว็บ (type = delta | snapshot พร้อม server_time และ sequence)
     *
     * @return array ข้อมูลที่ส่ง
     */
    public function broadcastWith(): array
    {
        $isSnapshot = count($this->seats) > self::MAX_DELTA_SEATS;

        return [
            'concertId' => $this->concertId,
            'zoneId' => $this->zoneId,
            'type' => $isSnapshot ? 'snapshot' : 'delta',
            'status' => $this->status,
            'seats' => $isSnapshot ? [] : $this->seats,
            'zoneAvailable' => $this->zoneAvailable,
        ] + SeatRealtime::meta($this->channelName());
    }
}
