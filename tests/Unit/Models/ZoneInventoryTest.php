<?php

/**
 * ZoneInventoryTest
 * ทดสอบการคำนวณบัตรคงเหลือและการปรับยอด held/sold ของโมเดล ZoneInventory
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\ZoneInventory;
use Illuminate\Support\Facades\Event;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class ZoneInventoryTest extends TestCase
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
     * test_available_subtracts_held_and_sold()
     * UT-INV-001: คำนวณจำนวนบัตรคงเหลือโดยหัก held และ sold
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_subtracts_held_and_sold(): void
    {
        $inventory = new ZoneInventory(['held' => 3, 'sold' => 2]);

        $this->assertSame(5, $inventory->available(10));
    }

    /**
     * test_available_at_zero_used_returns_full_capacity()
     * UT-INV-005: ขอบเขต Min (used=0) คืนค่าความจุเต็ม
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_at_zero_used_returns_full_capacity(): void
    {
        $inventory = new ZoneInventory(['held' => 0, 'sold' => 0]);

        $this->assertSame(10, $inventory->available(10));
    }

    /**
     * test_available_at_min_plus_one_used()
     * UT-INV-006: ขอบเขต Min+1 (used=1) คืนค่า capacity - 1
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_at_min_plus_one_used(): void
    {
        $inventory = new ZoneInventory(['held' => 1, 'sold' => 0]);

        $this->assertSame(9, $inventory->available(10));
    }

    /**
     * test_available_at_capacity_minus_one()
     * UT-INV-007: ขอบเขต Max-1 (used=9) คืนค่า 1
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_at_capacity_minus_one(): void
    {
        $inventory = new ZoneInventory(['held' => 4, 'sold' => 5]);

        $this->assertSame(1, $inventory->available(10));
    }

    /**
     * test_available_is_clamped_at_zero()
     * UT-INV-002: ขอบเขต Max+1 (used > capacity) ถูกจำกัดต่ำสุดที่ 0 ไม่ติดลบ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_is_clamped_at_zero(): void
    {
        $inventory = new ZoneInventory(['held' => 5, 'sold' => 6]);

        $this->assertSame(0, $inventory->available(10));
    }

    /**
     * test_available_is_zero_at_exact_capacity()
     * UT-INV-003: ขอบเขต Max (used = capacity) คืนค่า 0
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_is_zero_at_exact_capacity(): void
    {
        $inventory = new ZoneInventory(['held' => 4, 'sold' => 6]);

        $this->assertSame(0, $inventory->available(10));
    }

    /**
     * test_hold_sell_and_clamped_release_transitions()
     * UT-INV-004: ตรวจสอบการเปลี่ยนยอด held และ sold เมื่อเรียก hold(), sell(), release()
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_hold_sell_and_clamped_release_transitions(): void
    {
        Event::fake();

        $inventory = ZoneInventory::create([
            'zi_zone_id' => 1,
            'held'       => 2,
            'sold'       => 1,
        ]);

        $inventory->hold(3);
        $this->assertSame(5, $inventory->held);
        $this->assertSame(1, $inventory->sold);

        $inventory->sell(2);
        $this->assertSame(3, $inventory->held);
        $this->assertSame(3, $inventory->sold);

        $inventory->release(10);
        $this->assertSame(0, $inventory->held);
        $this->assertSame(3, $inventory->sold);
    }
}
