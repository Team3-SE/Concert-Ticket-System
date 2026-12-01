<?php

/**
 * ZoneSeatsChanged
 * กระจายสถานะที่นั่งที่เปลี่ยนแปลงในโซนผ่าน public Reverb channel
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;

class ZoneSeatsChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use SerializesModels;

    /**
     * __construct(zoneId, sequence, serverTime, availableCount, changes, snapshot)
     * เตรียมข้อมูล delta หรือ snapshot ของที่นั่งที่เปลี่ยน
     *
     * @param int $zoneId รหัสโซน
     * @param int $sequence ลำดับ event ภายในโซน
     * @param string $serverTime เวลาอ้างอิงจาก server
     * @param int $availableCount จำนวนที่นั่งว่างล่าสุด
     * @param array $changes รายการที่นั่งที่เปลี่ยน
     * @param array|null $snapshot สถานะที่นั่งทั้งหมดเมื่อมี delta มากเกินกำหนด
     * @return void
     */
    public function __construct(
        public int $zoneId,
        public int $sequence,
        public string $serverTime,
        public int $availableCount,
        public array $changes,
        public ?array $snapshot = null,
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
        return 'ZoneSeatsChanged';
    }

    /**
     * broadcastWith()
     * ส่งเฉพาะข้อมูลสถานะสาธารณะของที่นั่ง
     *
     * @return array<string, mixed> payload
     */
    public function broadcastWith(): array
    {
        return [
            'zone_id' => $this->zoneId,
            'sequence' => $this->sequence,
            'server_time' => $this->serverTime,
            'available_count' => $this->availableCount,
            'changes' => $this->changes,
            'snapshot' => $this->snapshot,
        ];
    }
}
