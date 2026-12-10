<?php

/**
 * SeatLockLogTest
 * ทดสอบสถานะ active และ query scopeActive ของโมเดล SeatLockLog
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\SeatLockLog;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class SeatLockLogTest extends TestCase
{
    use CreatesTestingSchema;

    /**
     * setUp()
     * เตรียมฐานข้อมูลจำลองใน RAM ก่อนทดสอบ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();
    }

    /**
     * test_is_active_true_when_neither_released_nor_sold()
     * UT-LOCK-009: isActive() คืน true เมื่อ released_at และ sold_at เป็น null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_active_true_when_neither_released_nor_sold(): void
    {
        $log = new SeatLockLog([
            'released_at' => null,
            'sold_at'     => null,
        ]);

        $this->assertTrue($log->isActive());
    }

    /**
     * test_is_active_false_when_released()
     * UT-LOCK-010: isActive() คืน false เมื่อ released_at มีค่าแล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_active_false_when_released(): void
    {
        $log = new SeatLockLog([
            'released_at' => now(),
            'sold_at'     => null,
        ]);

        $this->assertFalse($log->isActive());
    }

    /**
     * test_is_active_false_when_sold()
     * UT-LOCK-011: isActive() คืน false เมื่อ sold_at มีค่าแล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_active_false_when_sold(): void
    {
        $log = new SeatLockLog([
            'released_at' => null,
            'sold_at'     => now(),
        ]);

        $this->assertFalse($log->isActive());
    }

    /**
     * test_scope_active_filters_only_unreleased_unsold_locks()
     * UT-LOCK-012: scopeActive() กรองเฉพาะแถวที่ released_at และ sold_at เป็น null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_scope_active_filters_only_unreleased_unsold_locks(): void
    {
        $activeLog = SeatLockLog::create([
            'sll_booking_id' => 1,
            'sll_seat_id'    => 1,
            'locked_at'      => now(),
            'released_at'    => null,
            'sold_at'        => null,
        ]);
        SeatLockLog::create([
            'sll_booking_id' => 2,
            'sll_seat_id'    => 2,
            'locked_at'      => now(),
            'released_at'    => now(),
            'sold_at'        => null,
        ]);
        SeatLockLog::create([
            'sll_booking_id' => 3,
            'sll_seat_id'    => 3,
            'locked_at'      => now(),
            'released_at'    => null,
            'sold_at'        => now(),
        ]);

        $activeIds = SeatLockLog::active()->pluck('sll_id')->all();

        $this->assertSame([$activeLog->sll_id], $activeIds);
    }
}
