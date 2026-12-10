<?php

/**
 * SeatTest
 * ทดสอบสถานะแสดงผล ชื่อที่นั่ง และการเปลี่ยนสถานะพร้อมแจ้ง Realtime ของโมเดล Seat
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Events\ZoneSeatsChanged;
use App\Models\Concert;
use App\Models\Seat;
use App\Models\Zone;
use Illuminate\Support\Facades\Event;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class SeatTest extends TestCase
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
     * test_display_status_is_available()
     * UT-SEAT-001: ที่นั่งพร้อมใช้งานและว่าง คืน Seat::DISPLAY_AVAILABLE
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_display_status_is_available(): void
    {
        $seat = new Seat([
            'seat_status'         => 'available',
            'seat_booking_status' => 'available',
        ]);

        $this->assertSame(Seat::DISPLAY_AVAILABLE, $seat->displayStatus());
    }

    /**
     * test_display_status_is_locked()
     * UT-SEAT-002: ที่นั่งที่ถูกล็อก คืน Seat::DISPLAY_LOCKED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_display_status_is_locked(): void
    {
        $seat = new Seat([
            'seat_status'         => Seat::SEAT_AVAILABLE,
            'seat_booking_status' => Seat::STATUS_LOCKED,
        ]);

        $this->assertSame(Seat::DISPLAY_LOCKED, $seat->displayStatus());
    }

    /**
     * test_display_status_is_sold()
     * UT-SEAT-003: ที่นั่งที่ขายแล้ว คืน Seat::DISPLAY_SOLD
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_display_status_is_sold(): void
    {
        $seat = new Seat([
            'seat_status'         => Seat::SEAT_AVAILABLE,
            'seat_booking_status' => Seat::STATUS_SOLD,
        ]);

        $this->assertSame(Seat::DISPLAY_SOLD, $seat->displayStatus());
    }

    /**
     * test_checked_in_seat_displays_as_sold()
     * UT-SEAT-004: ที่นั่งสถานะ CheckedIn แสดงเป็น Seat::DISPLAY_SOLD บนผัง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_checked_in_seat_displays_as_sold(): void
    {
        $seat = new Seat([
            'seat_status'         => Seat::SEAT_AVAILABLE,
            'seat_booking_status' => Seat::STATUS_CHECKED_IN,
        ]);

        $this->assertSame(Seat::DISPLAY_SOLD, $seat->displayStatus());
    }

    /**
     * test_unavailable_physical_seat_displays_as_disabled()
     * UT-SEAT-005: ที่นั่งชำรุด (DAMAGED) แสดงเป็น Seat::DISPLAY_DISABLED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_unavailable_physical_seat_displays_as_disabled(): void
    {
        $seat = new Seat([
            'seat_status'         => Seat::SEAT_DAMAGED,
            'seat_booking_status' => Seat::STATUS_AVAILABLE,
        ]);

        $this->assertSame(Seat::DISPLAY_DISABLED, $seat->displayStatus());
    }

    /**
     * test_unknown_booking_state_displays_as_disabled()
     * UT-SEAT-006: สถานะการจองที่ไม่รู้จัก คืน Seat::DISPLAY_DISABLED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_unknown_booking_state_displays_as_disabled(): void
    {
        $seat = new Seat([
            'seat_status'         => Seat::SEAT_AVAILABLE,
            'seat_booking_status' => 'UNKNOWN',
        ]);

        $this->assertSame(Seat::DISPLAY_DISABLED, $seat->displayStatus());
    }

    /**
     * test_seat_unavailable_overrides_locked_booking()
     * UT-SEAT-007: ที่นั่งที่ปิดใช้งานทางกายภาพ (UNAVAILABLE) ชนะสถานะ LOCKED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_seat_unavailable_overrides_locked_booking(): void
    {
        $seat = new Seat([
            'seat_status'         => Seat::SEAT_UNAVAILABLE,
            'seat_booking_status' => Seat::STATUS_LOCKED,
        ]);

        $this->assertSame(Seat::DISPLAY_DISABLED, $seat->displayStatus());
    }

    /**
     * test_label_concatenates_row_and_number()
     * UT-SEAT-008: label() ต่อแถวกับเลขที่นั่งเป็นชื่อที่นั่ง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_label_concatenates_row_and_number(): void
    {
        $seat = new Seat([
            'row'    => 'A',
            'number' => 12,
        ]);

        $this->assertSame('A12', $seat->label());
    }

    /**
     * test_label_handles_empty_or_null_parts()
     * UT-SEAT-009: label() คืนสตริงว่างเมื่อ row เป็น null และ number ว่างโดยไม่เกิดข้อผิดพลาด
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_label_handles_empty_or_null_parts(): void
    {
        $seat = new Seat([
            'row'    => null,
            'number' => '',
        ]);

        $this->assertSame('', $seat->label());
    }

    /**
     * test_lock_seat_updates_status_to_locked()
     * UT-SEAT-010: lockSeat() อัปเดตสถานะเป็น STATUS_LOCKED และส่งเหตุการณ์ Realtime
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_lock_seat_updates_status_to_locked(): void
    {
        Event::fake();
        $seat = $this->seedSeat(Seat::STATUS_AVAILABLE);

        $seat->lockSeat();

        $this->assertSame(Seat::STATUS_LOCKED, $seat->fresh()->seat_booking_status);
        Event::assertDispatched(ZoneSeatsChanged::class);
    }

    /**
     * test_unlock_seat_updates_status_to_available()
     * UT-SEAT-011: unlockSeat() อัปเดตสถานะเป็น STATUS_AVAILABLE และส่งเหตุการณ์ Realtime
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_unlock_seat_updates_status_to_available(): void
    {
        Event::fake();
        $seat = $this->seedSeat(Seat::STATUS_LOCKED);

        $seat->unlockSeat();

        $this->assertSame(Seat::STATUS_AVAILABLE, $seat->fresh()->seat_booking_status);
        Event::assertDispatched(ZoneSeatsChanged::class);
    }

    /**
     * test_confirm_seat_updates_status_to_sold()
     * UT-SEAT-012: confirmSeat() อัปเดตสถานะเป็น STATUS_SOLD และส่งเหตุการณ์ Realtime
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_confirm_seat_updates_status_to_sold(): void
    {
        Event::fake();
        $seat = $this->seedSeat(Seat::STATUS_LOCKED);

        $seat->confirmSeat();

        $this->assertSame(Seat::STATUS_SOLD, $seat->fresh()->seat_booking_status);
        Event::assertDispatched(ZoneSeatsChanged::class);
    }

    /**
     * seedSeat($bookingStatus)
     * สร้าง Concert, Zone และ Seat ขั้นต่ำใน SQLite :memory: สำหรับทดสอบเปลี่ยนสถานะ
     *
     * @param string $bookingStatus สถานะการจองตั้งต้นของที่นั่ง
     * @return Seat ที่นั่งที่บันทึกแล้ว
     */
    private function seedSeat(string $bookingStatus): Seat
    {
        $concert = Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Seat Test Concert',
            'artist'            => 'Artist',
            'venue'             => 'Hall',
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0010',
        ]);

        $zone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Zone A',
            'zone_type'    => Zone::TYPE_SEATED,
            'price'        => 1000,
            'capacity'     => 10,
        ]);

        return Seat::create([
            's_zone_id'           => $zone->z_id,
            'row'                 => 'A',
            'number'              => 1,
            'seat_booking_status' => $bookingStatus,
            'seat_status'         => Seat::SEAT_AVAILABLE,
        ]);
    }
}
