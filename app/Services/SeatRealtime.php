<?php

/**
 * SeatRealtime
 * ส่งสถานะที่นั่งและตัวเลขของคอนเสิร์ตแบบ Real-time หลังฐานข้อมูล commit แล้ว
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย (จำกัด ConcertStatsChanged ไม่เกิน 1 ครั้ง/วินาที/คอนเสิร์ต)
 */

/*
 * หลักการ:
 * - model/controller แค่บอกว่า "ที่นั่งนี้/โซนนี้/คอนเสิร์ตนี้เปลี่ยน" แล้วคลาสนี้รวมเป็นชุดเดียว
 *   ส่งหลัง commit (DB::afterCommit) และอ่านสถานะล่าสุดจากฐานข้อมูลตอนส่ง
 *   จึงไม่ส่งสถานะของธุรกรรมที่ rollback และที่นั่งหลายที่ในการจองเดียวกันถูกรวมเป็น 1 ข้อความต่อสถานะ
 * - ConcertStatsChanged ส่งได้ไม่เกิน 1 ครั้งต่อวินาทีต่อคอนเสิร์ต (กันหน้าตรวจสอบของผู้จัดถูกสั่งดึงข้อมูลถี่เกินตอนขายบัตรหนัก)
  รอบที่ถูกกันไว้จะถูกเก็บเป็น "ค้างส่ง" แล้ว scheduler (flushPendingStats ทุก 10 วินาที) ส่งให้ภายหลัง จึงไม่ตกหล่น
- การส่งล้มเหลว (เช่น Reverb ไม่ได้รัน) ต้องไม่ทำให้การจองหรือการชำระเงินล้ม จึงจับ error แล้ว report เท่านั้น
 */

namespace App\Services;

use App\Events\ConcertStatsChanged;
use App\Events\SeatStatusChanged;
use App\Models\Seat;
use App\Models\Zone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class SeatRealtime
{
    /** ระยะห่างขั้นต่ำระหว่างการส่ง ConcertStatsChanged ของคอนเสิร์ตเดียวกัน (วินาที) */
    private const STATS_THROTTLE_SECONDS = 1;

    /** key ใน cache ของรายการสถิติที่ค้างส่ง (concertId => reason) */
    private const PENDING_STATS_KEY = 'realtime:stats:pending';

    /** @var array<int, true> รหัสที่นั่งที่รอส่ง */
    private static array $seatIds = [];

    /** @var array<int, true> รหัสโซนที่รอส่ง (จำนวนที่ว่างเปลี่ยน เช่น โซนยืน) */
    private static array $zoneIds = [];

    /** @var array<int, string> คอนเสิร์ตที่รอส่งตัวเลข => เหตุผล */
    private static array $stats = [];

    /**
     * seatChanged($seat)
     * บันทึกว่าที่นั่งนี้เปลี่ยนสถานะ
     *
     * @param Seat $seat ที่นั่งที่เปลี่ยน
     * @return void ไม่มีค่าส่งกลับ
     */
    public static function seatChanged(Seat $seat): void
    {
        self::$seatIds[(int) $seat->s_id] = true;
        self::scheduleFlush();
    }

    /**
     * zoneChanged($zoneId)
     * บันทึกว่าจำนวนที่ว่างของโซนเปลี่ยนโดยไม่มีที่นั่งเปลี่ยน (โซนยืน)
     *
     * @param int $zoneId รหัสโซน
     * @return void ไม่มีค่าส่งกลับ
     */
    public static function zoneChanged(int $zoneId): void
    {
        self::$zoneIds[$zoneId] = true;
        self::scheduleFlush();
    }

    /**
     * statsChanged($concertId, $reason)
     * บันทึกว่าตัวเลข/สถานะของคอนเสิร์ตเปลี่ยน ให้หน้าตรวจสอบของผู้จัดดึงข้อมูลใหม่
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param string $reason เหตุผล: payment | checkin | status | seats
     * @return void ไม่มีค่าส่งกลับ
     */
    public static function statsChanged(int $concertId, string $reason): void
    {
        self::$stats[$concertId] ??= $reason;
        self::scheduleFlush();
    }

    /**
     * scheduleFlush()
     * ส่งหลัง commit (ถ้าไม่ได้อยู่ในธุรกรรมจะส่งทันที)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    private static function scheduleFlush(): void
    {
        try {
            DB::afterCommit(fn () => self::flush());
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * flush()
     * ส่งรายการที่สะสมไว้ทั้งหมดแล้วล้างรายการ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public static function flush(): void
    {
        $seatIds = array_keys(self::$seatIds);
        $zoneIds = self::$zoneIds;
        $stats = self::$stats;
        self::$seatIds = [];
        self::$zoneIds = [];
        self::$stats = [];

        try {
            $zones = [];
            $zoneInfo = function (int $zoneId) use (&$zones): ?array {
                if (! array_key_exists($zoneId, $zones)) {
                    $zone = Zone::query()->find($zoneId);
                    $zones[$zoneId] = $zone ? [
                        'concertId' => (int) $zone->z_concert_id,
                        'available' => $zone->isStanding()
                            ? $zone->getAvailableCapacity()
                            : $zone->getAvailableSeats()->count(),
                    ] : null;
                }

                return $zones[$zoneId];
            };

            if ($seatIds !== []) {
                $seats = Seat::query()
                    ->whereIn('s_id', $seatIds)
                    ->get(['s_id', 's_zone_id', 'row', 'number', 'seat_booking_status', 'seat_status']);

                foreach ($seats->groupBy('s_zone_id') as $zoneId => $zoneSeats) {
                    $info = $zoneInfo((int) $zoneId);
                    if ($info === null) {
                        continue;
                    }

                    foreach ($zoneSeats->groupBy(fn (Seat $seat) => $seat->displayStatus()) as $status => $group) {
                        event(new SeatStatusChanged(
                            $info['concertId'],
                            (int) $zoneId,
                            (string) $status,
                            $group->map(fn (Seat $seat) => ['id' => (int) $seat->s_id, 'label' => $seat->label()])->values()->all(),
                            $info['available'],
                        ));
                    }
                    unset($zoneIds[(int) $zoneId]);
                }
            }

            foreach (array_keys($zoneIds) as $zoneId) {
                $info = $zoneInfo((int) $zoneId);
                if ($info !== null) {
                    event(new SeatStatusChanged($info['concertId'], (int) $zoneId, null, [], $info['available']));
                }
            }

            foreach ($stats as $concertId => $reason) {
                self::sendStatsThrottled((int) $concertId, $reason);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * sendStatsThrottled($concertId, $reason)
     * ส่ง ConcertStatsChanged ถ้าเกินช่วงกันถี่แล้ว ไม่งั้นเก็บเป็นค้างส่งให้ flushPendingStats() ส่งทีหลัง
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param string $reason เหตุผล
     * @return void ไม่มีค่าส่งกลับ
     */
    private static function sendStatsThrottled(int $concertId, string $reason): void
    {
        if (Cache::add("realtime:stats:throttle:{$concertId}", 1, self::STATS_THROTTLE_SECONDS)) {
            event(new ConcertStatsChanged($concertId, $reason));

            return;
        }

        Cache::lock('realtime:stats:pending-lock', 2)->block(1, function () use ($concertId, $reason) {
            $pending = Cache::get(self::PENDING_STATS_KEY, []);
            $pending[$concertId] ??= $reason;
            Cache::put(self::PENDING_STATS_KEY, $pending, now()->addMinutes(5));
        });
    }

    /**
     * flushPendingStats()
     * ส่งสถิติที่ถูกกันไว้ค้าง (เรียกจาก scheduler ทุก 10 วินาที) ยังถูกกันถี่อยู่ก็เก็บกลับไว้รอบหน้า
     *
     * @return int จำนวนคอนเสิร์ตที่ส่งแล้ว
     */
    public static function flushPendingStats(): int
    {
        try {
            $pending = Cache::lock('realtime:stats:pending-lock', 2)->block(1, function () {
                $pending = Cache::get(self::PENDING_STATS_KEY, []);
                Cache::forget(self::PENDING_STATS_KEY);

                return $pending;
            });

            foreach ($pending as $concertId => $reason) {
                self::sendStatsThrottled((int) $concertId, (string) $reason);
            }

            return count($pending);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
