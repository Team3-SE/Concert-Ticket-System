<?php

/**
 * ZoneAvailabilityChanged
 * กระจายจำนวนบัตรคงเหลือของโซนยืนผ่าน public Reverb channel
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;

class ZoneAvailabilityChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use SerializesModels;

    /**
     * __construct(zoneId, sequence, serverTime, availableCount, capacity)
     * เตรียมจำนวนบัตรคงเหลือล่าสุดของโซน
     *
     * @param int $zoneId รหัสโซน
     * @param int $sequence ลำดับ event ภายในโซน
     * @param string $serverTime เวลาอ้างอิงจาก server
     * @param int $availableCount จำนวนบัตรที่ยังจองได้
     * @param int $capacity ความจุรวมของโซน
     * @return void
     */
    public function __construct(
        public int $zoneId,
        public int $sequence,
        public string $serverTime,
        public int $availableCount,
        public int $capacity,
    ) {}

    /**
     * broadcastOn()
     * ระบุ public channel ของโซน
     *
     * @return array<Channel> ช่องทางกระจาย event
     */
    public function broadcastOn(): array
    {
        return [new Channel('zone.'.$this->zoneId)];
    }

    /**
     * broadcastAs()
     * กำหนดชื่อ event ให้ตรงกับ client
     *
     * @return string ชื่อ event
     */
    public function broadcastAs(): string
    {
        return 'ZoneAvailabilityChanged';
    }

    /**
     * broadcastWith()
     * ส่งจำนวนคงเหลือและลำดับ event
     *
     * @return array<string, int|string> payload
     */
    public function broadcastWith(): array
    {
        return [
            'zone_id' => $this->zoneId,
            'sequence' => $this->sequence,
            'server_time' => $this->serverTime,
            'available_count' => $this->availableCount,
            'capacity' => $this->capacity,
        ];
    }
}
