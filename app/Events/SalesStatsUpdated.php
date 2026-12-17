<?php

/**
 * SalesStatsUpdated
 * แจ้งหน้า Dashboard/Staff ของผู้จัดว่ายอดขาย/ที่นั่ง/สถานะคอนเสิร์ตเปลี่ยน (ชำระเงินสำเร็จ, เช็กอิน, เปลี่ยนสถานะ, ที่นั่งเปลี่ยน)
 * ไม่มีตัวเลขในข้อความนี้ หน้าที่รับจะดึงข้อมูลล่าสุดเอง และส่งได้ไม่เกิน 1 ครั้ง/วินาที/คอนเสิร์ต
 * ช่อง private concert.{concertId}.sales (ต้องเป็น ORGANIZER ขององค์กรเจ้าของคอนเสิร์ต)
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

class SalesStatsUpdated implements ShouldBroadcastNow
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
     * channelName()
     * ชื่อช่อง private ของผู้จัด
     *
     * @return string ชื่อช่อง
     */
    public function channelName(): string
    {
        return "concert.{$this->concertId}.sales";
    }

    /**
     * broadcastOn()
     * ช่อง private ของผู้จัด
     *
     * @return array ช่องที่ส่งไป
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->channelName())];
    }

    /**
     * broadcastAs()
     * ชื่อ event ฝั่งเว็บ (ฟังด้วย .SalesStatsUpdated)
     *
     * @return string ชื่อ event
     */
    public function broadcastAs(): string
    {
        return 'SalesStatsUpdated';
    }

    /**
     * broadcastWith()
     * ข้อมูลที่ส่งให้หน้าเว็บ (พร้อม server_time และ sequence)
     *
     * @return array ข้อมูลที่ส่ง
     */
    public function broadcastWith(): array
    {
        return ['concertId' => $this->concertId, 'reason' => $this->reason] + SeatRealtime::meta($this->channelName());
    }
}
