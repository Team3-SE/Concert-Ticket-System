<?php

/**
 * SeatHoldDisplayTest
 * ทดสอบสถานะที่นั่งและจำนวนที่ว่างของโซนเมื่อมีการล็อกใน Redis
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\Seat;
use App\Models\Zone;
use App\Models\ZoneInventory;
use App\Services\SeatLockService;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class SeatHoldDisplayTest extends TestCase
{
    use CreatesTestingSchema;

    /**
     * setUp()
     * เตรียมข้อมูลก่อนทดสอบแต่ละเคส
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();
    }

    /**
     * test_available_seat_held_in_redis_displays_locked()
     * UT-SEAT-013: ที่นั่งว่างที่ถูกล็อกใน Redis แสดงสถานะว่าถูกล็อก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_seat_held_in_redis_displays_locked(): void
    {
        $seat = new Seat(['seat_status' => Seat::SEAT_AVAILABLE, 'seat_booking_status' => Seat::STATUS_AVAILABLE]);
        $this->assertSame(Seat::DISPLAY_LOCKED, $seat->displayStatus(true));
        $this->assertSame(Seat::DISPLAY_AVAILABLE, $seat->displayStatus(false));
    }

    /**
     * test_available_seats_exclude_held_seats()
     * UT-ZONE-018: ที่นั่งว่างไม่รวมที่นั่งที่กำลังถูกล็อกใน Redis
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_seats_exclude_held_seats(): void
    {
        $zone = $this->zone(Zone::TYPE_SEATED, 4);
        $ids = [];
        foreach ([1 => Seat::STATUS_AVAILABLE, 2 => Seat::STATUS_AVAILABLE, 3 => Seat::STATUS_AVAILABLE, 4 => Seat::STATUS_SOLD] as $number => $status) {
            $ids[$number] = Seat::create(['s_zone_id' => $zone->z_id, 'row' => 'A', 'number' => $number, 'seat_booking_status' => $status, 'seat_status' => Seat::SEAT_AVAILABLE])->s_id;
        }
        $this->mock(SeatLockService::class, fn ($mock) => $mock->shouldReceive('heldSeatIds')->with($zone->z_id)->andReturn([$ids[2]]));
        $this->assertSame([$ids[1], $ids[3]], $zone->getAvailableSeats()->orderBy('s_id')->pluck('s_id')->all());
        $this->assertSame(2, $zone->getAvailableCapacity());
    }

    /**
     * test_standing_capacity_subtracts_sold_and_held()
     * UT-ZONE-019: ความจุโซนยืนคงเหลือหักทั้งจำนวนที่ขายแล้วและจำนวนที่ถูกกันใน Redis
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_standing_capacity_subtracts_sold_and_held(): void
    {
        $this->assertSame(65, $this->standingCapacity(30, 5));
    }

    /**
     * test_standing_capacity_is_never_negative()
     * UT-ZONE-020: ความจุโซนยืนคงเหลือไม่ติดลบเมื่อจำนวนที่ถูกกันมากกว่าที่เหลือ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_standing_capacity_is_never_negative(): void
    {
        $this->assertSame(0, $this->standingCapacity(98, 5));
    }

    /**
     * standingCapacity($sold, $held)
     * สร้างโซนยืนความจุ 100 แล้วคืนจำนวนที่เหลือ
     *
     * @param int $sold จำนวนที่ขายแล้ว
     * @param int $held จำนวนที่ถูกกันใน Redis
     * @return int ผลลัพธ์ที่ใช้ตรวจ
     */
    private function standingCapacity(int $sold, int $held): int
    {
        $zone = $this->zone(Zone::TYPE_STANDING, 100);
        ZoneInventory::create(['zi_zone_id' => $zone->z_id, 'held' => 0, 'sold' => $sold]);
        $this->mock(SeatLockService::class, fn ($mock) => $mock->shouldReceive('heldStandingQuantity')->once()->with($zone->z_id)->andReturn($held));

        return $zone->getAvailableCapacity();
    }

    /**
     * zone($type, $capacity)
     * สร้างโซนสำหรับทดสอบ
     *
     * @param string $type ประเภทโซน
     * @param int $capacity ความจุโซน
     * @return Zone ผลลัพธ์ที่ใช้ตรวจ
     */
    private function zone(string $type, int $capacity): Zone
    {
        return Zone::create(['z_concert_id' => 1, 'name' => 'Z', 'zone_type' => $type, 'price' => 100, 'capacity' => $capacity]);
    }
}
