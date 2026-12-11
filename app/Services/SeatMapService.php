<?php

/**
 * SeatMapService
 * สร้างข้อมูลผังที่นั่งจากตาราง seat (สถานะตาม Seat::displayStatus()) ให้หน้าต่าง ๆ ฝั่ง Organizer ใช้ร่วมกัน
 *   forZone()    : โซนเดียว รูปแบบของ partials/backoffice/seat-map (ใช้ใน popup ออกตั๋วใหม่)
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 11/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Services;

use App\Models\Seat;
use App\Models\Zone;

class SeatMapService
{
    /* สีเริ่มต้นของโซนกรณีไม่ได้ระบุสีในฐานข้อมูล */
    public const DEFAULT_ZONE_COLOR = '#3b82f6';

    /**
     * forZone($zone, $currentSeatId)
     * ผังที่นั่งของโซนเดียวในรูปแบบที่ partials/backoffice/seat-map และ seat-map.js ใช้
     *
     * @param Zone $zone โซนที่ต้องการ
     * @param int|null $currentSeatId ที่นั่งปัจจุบันของตั๋ว (แสดงเป็นสีเขียว) หรือ null
     * @return array { zone: {id, name, color}, columns, currentSeatId, rows: [{label, seats: [{id, number, label, status}]}] }
     */
    public static function forZone(Zone $zone, ?int $currentSeatId = null): array
    {
        $rows = [];
        $columns = 0;

        $seats = Seat::query()
            ->where('s_zone_id', $zone->z_id)
            ->orderBy('row')
            ->orderBy('number')
            ->get();
        $heldLookup = array_flip(app(SeatLockService::class)->heldSeatIds((int) $zone->z_id));

        foreach ($seats as $seat) {
            $rowLabel = (string) ($seat->row ?? '-');
            $rows[$rowLabel] ??= ['label' => $rowLabel, 'seats' => []];
            $rows[$rowLabel]['seats'][] = [
                'id' => (int) $seat->s_id,
                'number' => (int) $seat->number,
                'label' => $seat->label(),
                'status' => $seat->displayStatus(isset($heldLookup[(int) $seat->s_id])),
            ];
            $columns = max($columns, (int) $seat->number);
        }

        return [
            'zone' => [
                'id' => (int) $zone->z_id,
                'name' => (string) $zone->name,
                'color' => $zone->color ?: self::DEFAULT_ZONE_COLOR,
            ],
            'columns' => $columns,
            'currentSeatId' => $currentSeatId,
            'rows' => array_values($rows),
        ];
    }
}
