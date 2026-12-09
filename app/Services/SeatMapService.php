<?php

/**
 * SeatMapService
 * สร้างข้อมูลผังที่นั่งจากตาราง seat (สถานะตาม Seat::displayStatus()) ให้หน้าต่าง ๆ ฝั่ง Organizer ใช้ร่วมกัน
 *   forConcert() : ทุกโซนของคอนเสิร์ต รูปแบบเดิมของหน้าตรวจสอบคอนเสิร์ต (ย้ายมาจาก ConcertController::buildSeatMapData)
 *   forZone()    : โซนเดียว รูปแบบของ partials/backoffice/seat-map (ใช้ใน popup ออกตั๋วใหม่)
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 */

namespace App\Services;

use App\Models\Concert;
use App\Models\Seat;
use App\Models\Zone;

class SeatMapService
{
    /* สีเริ่มต้นของโซนกรณีไม่ได้ระบุสีในฐานข้อมูล */
    public const DEFAULT_ZONE_COLOR = '#3b82f6';

    /**
     * forConcert($concert)
     * จัดกลุ่มที่นั่งรายโซนและรายแถวสำหรับผังที่นั่งหน้าตรวจสอบคอนเสิร์ต
     *
     * @param Concert $concert คอนเสิร์ตพร้อมความสัมพันธ์ zones
     * @return array { rows, seatMapsByZone: {zoneId: {rowLabel: [seat]}}, seatColumnsByZone: {zoneId: จำนวนคอลัมน์} }
     */
    public static function forConcert(Concert $concert): array
    {
        $zonesById = $concert->zones->keyBy('z_id');
        $zoneIds = $zonesById->keys();

        if ($zoneIds->isEmpty()) {
            return [
                'rows' => [],
                'seatMapsByZone' => [],
                'seatColumnsByZone' => [],
            ];
        }

        $seats = Seat::query()
            ->with('ticket')
            ->whereIn('s_zone_id', $zoneIds)
            ->orderBy('row')
            ->orderBy('number')
            ->get();

        /* Start: จัดกลุ่มรายการที่นั่งตามชื่อแถวให้ตรงกับโครงสร้างหน้าผังที่นั่ง */
        $seatMapsByZone = [];
        $seatColumnsByZone = $zoneIds
            ->mapWithKeys(fn ($zoneId) => [(string) $zoneId => 0])
            ->all();

        foreach ($seats as $seat) {
            $zone = $zonesById->get($seat->s_zone_id);
            $rowLabel = (string) ($seat->row ?? '-');
            $seatNumber = (string) ($seat->number ?? '');
            $zoneKey = (string) $seat->s_zone_id;

            $seatMapsByZone[$zoneKey][$rowLabel][] = [
                'id' => $seat->s_id,
                's_id' => $seat->s_id,
                'zoneId' => $seat->s_zone_id,
                'zoneName' => $zone?->name ?? '-',
                'zoneColor' => $zone?->color ?: self::DEFAULT_ZONE_COLOR,
                'rowLabel' => $rowLabel,
                'number' => $seatNumber,
                'seatNumber' => $seatNumber,
                'label' => $rowLabel . $seatNumber,
                'status' => $seat->displayStatus(),
                'isCheckedIn' => (bool) ($seat->ticket?->is_used ?? false),
            ];
            $seatColumnsByZone[$zoneKey] = max($seatColumnsByZone[$zoneKey], (int) $seatNumber);
        }
        /* End: จัดกลุ่มรายการที่นั่งตามชื่อแถวให้ตรงกับโครงสร้างหน้าผังที่นั่ง */

        return [
            'rows' => $seatMapsByZone,
            'seatMapsByZone' => $seatMapsByZone,
            'seatColumnsByZone' => $seatColumnsByZone,
        ];
    }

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

        foreach ($seats as $seat) {
            $rowLabel = (string) ($seat->row ?? '-');
            $rows[$rowLabel] ??= ['label' => $rowLabel, 'seats' => []];
            $rows[$rowLabel]['seats'][] = [
                'id' => (int) $seat->s_id,
                'number' => (int) $seat->number,
                'label' => $seat->label(),
                'status' => $seat->displayStatus(),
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
