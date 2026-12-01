<?php

/**
 * ConcertStatsChanged
 * แจ้งหน้าตรวจสอบของผู้จัดว่าตัวเลขหรือสถานะของคอนเสิร์ตเปลี่ยน (ชำระเงินสำเร็จ, เช็กอิน, เปลี่ยนสถานะคอนเสิร์ต)
 * หน้าที่รับแล้วจะดึงข้อมูลล่าสุดมาแสดงเอง ไม่มีข้อมูลตัวเลขในข้อความนี้
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class ConcertStatsChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * __construct($concertId, $reason)
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param string $reason เหตุผล: payment | checkin | status | seats
     */
    public function __construct(public int $concertId, public string $reason) {}

    /**
     * broadcastOn()
     * ช่อง private ของผู้จัด
     *
     * @return array ช่องที่ส่งไป
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("organizer.concert.{$this->concertId}")];
    }

    /**
     * broadcastAs()
     * ชื่อ event ฝั่งเว็บ (ฟังด้วย .ConcertStatsChanged)
     *
     * @return string ชื่อ event
     */
    public function broadcastAs(): string
    {
        return 'ConcertStatsChanged';
    }

    /**
     * broadcastWith()
     * ข้อมูลที่ส่งให้หน้าเว็บ
     *
     * @return array ข้อมูลที่ส่ง
     */
    public function broadcastWith(): array
    {
        return ['concertId' => $this->concertId, 'reason' => $this->reason];
    }
}
