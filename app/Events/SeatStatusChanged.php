<?php

/**
 * SeatStatusChanged
 * แจ้งทุกหน้าที่เปิดอยู่ว่าสถานะที่นั่งของโซนหนึ่งเปลี่ยน (ว่าง / กำลังทำรายการ / ขายแล้ว) พร้อมจำนวนที่ว่างล่าสุดของโซน
 * ส่งไปช่องสาธารณะของผู้ใช้ และช่อง private ของผู้จัด (ไม่มีข้อมูลส่วนตัวของผู้ซื้อ)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class SeatStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * __construct($concertId, $zoneId, $status, $seats, $zoneAvailable)
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param int $zoneId รหัสโซน
     * @param string|null $status AVAILABLE | LOCKED | SOLD | DISABLED (null = ไม่มีที่นั่งเปลี่ยน เปลี่ยนแค่จำนวนของโซนยืน)
     * @param array $seats ที่นั่งที่เปลี่ยน [['id' => 1, 'label' => 'A1'], ...]
     * @param int $zoneAvailable จำนวนที่ยังจองได้ของโซนหลังเปลี่ยน
     */
    public function __construct(
        public int $concertId,
        public int $zoneId,
        public ?string $status,
        public array $seats,
        public int $zoneAvailable,
    ) {}

    /**
     * broadcastOn()
     * ช่องที่ส่งไป: ช่องสาธารณะของผู้ใช้ และช่อง private ของผู้จัด
     *
     * @return array ช่องที่ส่งไป
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("concert.{$this->concertId}.seats"),
            new PrivateChannel("organizer.concert.{$this->concertId}"),
        ];
    }

    /**
     * broadcastAs()
     * ชื่อ event ฝั่งเว็บ (ฟังด้วย .SeatStatusChanged)
     *
     * @return string ชื่อ event
     */
    public function broadcastAs(): string
    {
        return 'SeatStatusChanged';
    }

    /**
     * broadcastWith()
     * ข้อมูลที่ส่งให้หน้าเว็บ
     *
     * @return array ข้อมูลที่ส่ง
     */
    public function broadcastWith(): array
    {
        return [
            'concertId' => $this->concertId,
            'zoneId' => $this->zoneId,
            'status' => $this->status,
            'seats' => $this->seats,
            'zoneAvailable' => $this->zoneAvailable,
        ];
    }
}
