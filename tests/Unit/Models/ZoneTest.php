<?php

/**
 * ZoneTest
 * ทดสอบการแยกประเภทโซนและการคำนวณจำนวนบัตรคงเหลือในโซนของโมเดล Zone
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\Seat;
use App\Models\Zone;
use App\Models\ZoneInventory;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class ZoneTest extends TestCase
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
     * test_standing_zone_available_capacity_uses_inventory_or_full_capacity()
     * UT-ZONE-001: โซนยืนใช้ inventory->available() หรือความจุเต็มเมื่อไม่มี inventory
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_standing_zone_available_capacity_uses_inventory_or_full_capacity(): void
    {
        $zone = new Zone([
            'zone_type' => Zone::TYPE_STANDING,
            'capacity'  => 50,
        ]);
        $zone->setRelation('inventory', null);

        $this->assertSame(50, $zone->getAvailableCapacity());

        $zone->setRelation('inventory', new ZoneInventory([
            'held' => 5,
            'sold' => 10,
        ]));

        $this->assertSame(35, $zone->getAvailableCapacity());
    }

    /**
     * test_seated_zone_counts_only_available_undamaged_seats()
     * UT-ZONE-002: โซนที่นั่งนับเฉพาะที่นั่งที่ AVAILABLE ทั้งสถานะจองและสภาพที่นั่ง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_seated_zone_counts_only_available_undamaged_seats(): void
    {
        $zone = Zone::create([
            'z_concert_id' => 1,
            'name'         => 'Seated Zone',
            'zone_type'    => Zone::TYPE_SEATED,
            'price'        => 1200,
            'capacity'     => 5,
        ]);

        Seat::create(['s_zone_id' => $zone->z_id, 'row' => 'A', 'number' => 1, 'seat_booking_status' => Seat::STATUS_AVAILABLE, 'seat_status' => Seat::SEAT_AVAILABLE]);
        Seat::create(['s_zone_id' => $zone->z_id, 'row' => 'A', 'number' => 2, 'seat_booking_status' => Seat::STATUS_AVAILABLE, 'seat_status' => Seat::SEAT_AVAILABLE]);
        Seat::create(['s_zone_id' => $zone->z_id, 'row' => 'A', 'number' => 3, 'seat_booking_status' => Seat::STATUS_LOCKED, 'seat_status' => Seat::SEAT_AVAILABLE]);
        Seat::create(['s_zone_id' => $zone->z_id, 'row' => 'A', 'number' => 4, 'seat_booking_status' => Seat::STATUS_SOLD, 'seat_status' => Seat::SEAT_AVAILABLE]);
        Seat::create(['s_zone_id' => $zone->z_id, 'row' => 'A', 'number' => 5, 'seat_booking_status' => Seat::STATUS_AVAILABLE, 'seat_status' => Seat::SEAT_DAMAGED]);

        $this->assertSame(2, $zone->getAvailableCapacity());
    }

    /**
     * test_is_standing_returns_true_for_standing_zone()
     * UT-ZONE-003: isStanding() คืน true สำหรับโซนยืน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_standing_returns_true_for_standing_zone(): void
    {
        $zone = new Zone(['zone_type' => Zone::TYPE_STANDING]);

        $this->assertTrue($zone->isStanding());
    }

    /**
     * test_is_standing_returns_false_for_seated_zone()
     * UT-ZONE-004: isStanding() คืน false สำหรับโซนที่นั่ง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_standing_returns_false_for_seated_zone(): void
    {
        $zone = new Zone(['zone_type' => Zone::TYPE_SEATED]);

        $this->assertFalse($zone->isStanding());
    }
}
