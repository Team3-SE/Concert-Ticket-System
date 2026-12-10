<?php

/**
 * ConcertDisplayStatusTest
 * ทดสอบการคำนวณสถานะการแสดงผล การจองได้ การหมดเวลา และจำนวนบัตรคงเหลือของโมเดล Concert
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit;

use App\Models\Concert;
use App\Models\Seat;
use App\Models\Zone;
use App\Models\ZoneInventory;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class ConcertDisplayStatusTest extends TestCase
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
     * tearDown()
     * ล้างเวลาทดสอบที่ถูก freeze ไว้หลังจบแต่ละเคส
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * test_paused_concert_has_its_own_display_status_and_cannot_be_booked()
     * UT-CON-001: สถานะ SALE_SUSPENDED แสดงผลเป็น STATUS_SALE_SUSPENDED และจองไม่ได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_paused_concert_has_its_own_display_status_and_cannot_be_booked(): void
    {
        $concert = new Concert();
        $concert->status = Concert::STATUS_SALE_SUSPENDED;
        $concert->event_datetime = Carbon::now()->addDay();

        $this->assertSame(Concert::STATUS_SALE_SUSPENDED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    /**
     * test_paused_concert_with_expired_sale_window_displays_as_closed()
     * UT-CON-002: SALE_SUSPENDED ที่เลยวันปิดขายแล้วแต่ยังไม่ถึงวันแสดง คืน DISPLAY_SALE_CLOSED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_paused_concert_with_expired_sale_window_displays_as_closed(): void
    {
        $concert = new Concert();
        $concert->status = Concert::STATUS_SALE_SUSPENDED;
        $concert->sale_end_datetime = Carbon::now()->subMinute();
        $concert->event_datetime = Carbon::now()->addDay();

        $this->assertSame(Concert::DISPLAY_SALE_CLOSED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    /**
     * test_completed_concert_can_be_reopened_for_check_in_without_reopening_sales()
     * UT-CON-003: STATUS_SALE_CLOSED แม้เลยวันแสดงแล้ว ยังคงคืน STATUS_SALE_CLOSED และจองไม่ได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_completed_concert_can_be_reopened_for_check_in_without_reopening_sales(): void
    {
        $concert = new Concert();
        $concert->status = Concert::STATUS_SALE_CLOSED;
        $concert->event_datetime = Carbon::now()->subDay();

        $this->assertSame(Concert::STATUS_SALE_CLOSED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    /**
     * test_on_sale_concert_becomes_completed_after_its_event()
     * UT-CON-004: ON_SALE ที่เลยวันแสดงแล้ว คืนค่า DISPLAY_COMPLETED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_on_sale_concert_becomes_completed_after_its_event(): void
    {
        $concert = new Concert();
        $concert->status = Concert::STATUS_ON_SALE;
        $concert->event_datetime = Carbon::now()->subDay();

        $this->assertSame(Concert::DISPLAY_COMPLETED, $concert->displayStatus());
    }

    /**
     * test_sale_and_event_datetime_exact_boundaries()
     * UT-CON-012: BVA sale_start_datetime = T + 1s คืน STATUS_SCHEDULED และ canBook=false
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_sale_and_event_datetime_exact_boundaries(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'              => Concert::STATUS_ON_SALE,
            'sale_start_datetime' => $now->copy()->addSecond(),
            'event_datetime'      => $now->copy()->addDay(),
        ]);

        $this->assertSame(Concert::STATUS_SCHEDULED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    /**
     * test_sale_start_at_exact_now_is_on_sale()
     * UT-CON-024: BVA sale_start_datetime = T (เริ่มขายพอดี) คืน STATUS_ON_SALE และ canBook=true
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_sale_start_at_exact_now_is_on_sale(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'              => Concert::STATUS_ON_SALE,
            'sale_start_datetime' => $now->copy(),
            'event_datetime'      => $now->copy()->addDay(),
        ]);
        $concert->setAttribute('zones_count', 1);
        $concert->setAttribute('available_tickets', 10);

        $this->assertSame(Concert::STATUS_ON_SALE, $concert->displayStatus());
        $this->assertTrue($concert->canBook());
    }

    /**
     * test_sale_start_one_second_ago_is_on_sale()
     * UT-CON-025: BVA sale_start_datetime = T - 1s คืน STATUS_ON_SALE และ canBook=true
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_sale_start_one_second_ago_is_on_sale(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'              => Concert::STATUS_ON_SALE,
            'sale_start_datetime' => $now->copy()->subSecond(),
            'event_datetime'      => $now->copy()->addDay(),
        ]);
        $concert->setAttribute('zones_count', 1);
        $concert->setAttribute('available_tickets', 10);

        $this->assertSame(Concert::STATUS_ON_SALE, $concert->displayStatus());
        $this->assertTrue($concert->canBook());
    }

    /**
     * test_sale_end_one_second_ahead_is_still_on_sale()
     * UT-CON-026: BVA sale_end_datetime = T + 1s ยังคง STATUS_ON_SALE และ canBook=true
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_sale_end_one_second_ahead_is_still_on_sale(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'            => Concert::STATUS_ON_SALE,
            'sale_end_datetime' => $now->copy()->addSecond(),
            'event_datetime'    => $now->copy()->addDay(),
        ]);
        $concert->setAttribute('zones_count', 1);
        $concert->setAttribute('available_tickets', 10);

        $this->assertSame(Concert::STATUS_ON_SALE, $concert->displayStatus());
        $this->assertTrue($concert->canBook());
    }

    /**
     * test_sale_end_at_exact_now_is_still_on_sale()
     * UT-CON-027: BVA sale_end_datetime = T (isPast=false) ยังคง STATUS_ON_SALE และ canBook=true
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_sale_end_at_exact_now_is_still_on_sale(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'            => Concert::STATUS_ON_SALE,
            'sale_end_datetime' => $now->copy(),
            'event_datetime'    => $now->copy()->addDay(),
        ]);
        $concert->setAttribute('zones_count', 1);
        $concert->setAttribute('available_tickets', 10);

        $this->assertSame(Concert::STATUS_ON_SALE, $concert->displayStatus());
        $this->assertTrue($concert->canBook());
    }

    /**
     * test_event_one_second_ahead_has_not_ended()
     * UT-CON-028: BVA event_datetime = T + 1s คืน STATUS_ON_SALE และ hasEnded=false
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_event_one_second_ahead_has_not_ended(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'         => Concert::STATUS_ON_SALE,
            'event_datetime' => $now->copy()->addSecond(),
        ]);
        $concert->setAttribute('zones_count', 1);
        $concert->setAttribute('available_tickets', 10);

        $this->assertFalse($concert->hasEnded());
        $this->assertSame(Concert::STATUS_ON_SALE, $concert->displayStatus());
    }

    /**
     * test_event_at_exact_now_is_completed()
     * UT-CON-029: BVA event_datetime = T (lte(now)=true) คืน DISPLAY_COMPLETED, hasEnded=true, canBook=false
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_event_at_exact_now_is_completed(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'         => Concert::STATUS_ON_SALE,
            'event_datetime' => $now->copy(),
        ]);

        $this->assertTrue($concert->hasEnded());
        $this->assertSame(Concert::DISPLAY_COMPLETED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    /**
     * test_is_sold_out_true_when_zones_exist_and_zero_available()
     * UT-CON-006: isSoldOut() คืน true เมื่อมีโซนและบัตรคงเหลือเป็น 0
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_sold_out_true_when_zones_exist_and_zero_available(): void
    {
        $concert = new Concert();
        $concert->setAttribute('zones_count', 2);
        $concert->setAttribute('available_tickets', 0);

        $this->assertTrue($concert->isSoldOut());
    }

    /**
     * test_is_sold_out_false_when_no_zones()
     * UT-CON-031: isSoldOut() คืน false เมื่อยังไม่มีโซน (zones_count = 0)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_sold_out_false_when_no_zones(): void
    {
        $concert = new Concert();
        $concert->setAttribute('zones_count', 0);
        $concert->setAttribute('available_tickets', 0);

        $this->assertFalse($concert->isSoldOut());
    }

    /**
     * test_is_sold_out_false_when_tickets_remain()
     * UT-CON-032: isSoldOut() คืน false เมื่อยังมีบัตรคงเหลือ > 0
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_sold_out_false_when_tickets_remain(): void
    {
        $concert = new Concert();
        $concert->setAttribute('zones_count', 2);
        $concert->setAttribute('available_tickets', 5);

        $this->assertFalse($concert->isSoldOut());
    }

    /**
     * test_future_sale_start_and_sold_out_display_statuses()
     * UT-CON-007: ON_SALE ที่ยังไม่ถึงวันเปิดขาย คืน STATUS_SCHEDULED และ canBook=false
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_future_sale_start_and_sold_out_display_statuses(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'              => Concert::STATUS_ON_SALE,
            'sale_start_datetime' => $now->copy()->addHour(),
            'event_datetime'      => $now->copy()->addDay(),
        ]);

        $this->assertSame(Concert::STATUS_SCHEDULED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    /**
     * test_sold_out_concert_displays_sold_out_and_cannot_book()
     * UT-CON-033: ON_SALE ในช่วงขายที่บัตรหมดแล้ว คืน DISPLAY_SOLD_OUT และ canBook=false
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_sold_out_concert_displays_sold_out_and_cannot_book(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $concert = new Concert([
            'status'              => Concert::STATUS_ON_SALE,
            'sale_start_datetime' => $now->copy()->subHour(),
            'sale_end_datetime'   => $now->copy()->addHour(),
            'event_datetime'      => $now->copy()->addDay(),
        ]);
        $concert->setAttribute('zones_count', 1);
        $concert->setAttribute('available_tickets', 0);

        $this->assertSame(Concert::DISPLAY_SOLD_OUT, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    /**
     * test_booking_blocked_message_matches_display_status()
     * UT-CON-008: bookingBlockedMessage() สำหรับสถานะ DISPLAY_SOLD_OUT
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_booking_blocked_message_matches_display_status(): void
    {
        $concert = Mockery::mock(Concert::class)->makePartial();
        $concert->shouldReceive('displayStatus')->andReturn(Concert::DISPLAY_SOLD_OUT);

        $this->assertSame('บัตรหมดแล้ว', $concert->bookingBlockedMessage());
    }

    /**
     * test_booking_blocked_message_for_completed()
     * UT-CON-034: bookingBlockedMessage() สำหรับสถานะ DISPLAY_COMPLETED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_booking_blocked_message_for_completed(): void
    {
        $concert = Mockery::mock(Concert::class)->makePartial();
        $concert->shouldReceive('displayStatus')->andReturn(Concert::DISPLAY_COMPLETED);

        $this->assertSame('การแสดงจบแล้ว', $concert->bookingBlockedMessage());
    }

    /**
     * test_booking_blocked_message_for_sale_ended()
     * UT-CON-035: bookingBlockedMessage() สำหรับสถานะ DISPLAY_SALE_CLOSED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_booking_blocked_message_for_sale_ended(): void
    {
        $concert = Mockery::mock(Concert::class)->makePartial();
        $concert->shouldReceive('displayStatus')->andReturn(Concert::DISPLAY_SALE_CLOSED);

        $this->assertSame('ปิดการขายบัตรแล้ว', $concert->bookingBlockedMessage());
    }

    /**
     * test_booking_blocked_message_for_scheduled()
     * UT-CON-036: bookingBlockedMessage() สำหรับสถานะ STATUS_SCHEDULED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_booking_blocked_message_for_scheduled(): void
    {
        $concert = Mockery::mock(Concert::class)->makePartial();
        $concert->shouldReceive('displayStatus')->andReturn(Concert::STATUS_SCHEDULED);

        $this->assertSame('ยังไม่เปิดขายบัตร', $concert->bookingBlockedMessage());
    }

    /**
     * test_booking_blocked_message_default_fallback()
     * UT-CON-030: bookingBlockedMessage() สำหรับสถานะ default (UNPUBLISHED)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_booking_blocked_message_default_fallback(): void
    {
        $concert = new Concert(['status' => Concert::STATUS_UNPUBLISHED]);

        $this->assertSame('ยังไม่เปิดขายบัตร', $concert->bookingBlockedMessage());
    }

    /**
     * test_available_tickets_sums_seated_and_standing_zones()
     * UT-CON-045: availableTickets() รวมที่นั่งว่างที่ใช้ได้กับบัตรยืนคงเหลือ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_tickets_sums_seated_and_standing_zones(): void
    {
        $concert = Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Live Fest',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0001',
        ]);

        $seatedZone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Seated A',
            'zone_type'    => Zone::TYPE_SEATED,
            'price'        => 1500,
            'capacity'     => 4,
        ]);

        Seat::create(['s_zone_id' => $seatedZone->z_id, 'row' => 'A', 'number' => 1, 'seat_booking_status' => Seat::STATUS_AVAILABLE, 'seat_status' => Seat::SEAT_AVAILABLE]);
        Seat::create(['s_zone_id' => $seatedZone->z_id, 'row' => 'A', 'number' => 2, 'seat_booking_status' => Seat::STATUS_AVAILABLE, 'seat_status' => Seat::SEAT_AVAILABLE]);
        Seat::create(['s_zone_id' => $seatedZone->z_id, 'row' => 'A', 'number' => 3, 'seat_booking_status' => Seat::STATUS_LOCKED, 'seat_status' => Seat::SEAT_AVAILABLE]);
        Seat::create(['s_zone_id' => $seatedZone->z_id, 'row' => 'A', 'number' => 4, 'seat_booking_status' => Seat::STATUS_AVAILABLE, 'seat_status' => Seat::SEAT_DAMAGED]);

        $standingZone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Standing GA',
            'zone_type'    => Zone::TYPE_STANDING,
            'price'        => 900,
            'capacity'     => 10,
        ]);

        ZoneInventory::create([
            'zi_zone_id' => $standingZone->z_id,
            'held'       => 3,
            'sold'       => 2,
        ]);

        $this->assertSame(7, $concert->availableTickets());
    }

    /**
     * test_available_tickets_clamps_overbooked_standing_zone_to_zero()
     * UT-CON-046: availableTickets() clamp โซนยืนที่ overbooked เป็น 0 ไม่ติดลบไปหักโซนอื่น
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_tickets_clamps_overbooked_standing_zone_to_zero(): void
    {
        $concert = Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Overbook Test',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0002',
        ]);

        $seatedZone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Seated A',
            'zone_type'    => Zone::TYPE_SEATED,
            'price'        => 1500,
            'capacity'     => 3,
        ]);

        foreach ([1, 2, 3] as $seatNumber) {
            Seat::create([
                's_zone_id'           => $seatedZone->z_id,
                'row'                 => 'A',
                'number'              => $seatNumber,
                'seat_booking_status' => Seat::STATUS_AVAILABLE,
                'seat_status'         => Seat::SEAT_AVAILABLE,
            ]);
        }

        $standingZone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Standing GA',
            'zone_type'    => Zone::TYPE_STANDING,
            'price'        => 900,
            'capacity'     => 5,
        ]);

        ZoneInventory::create([
            'zi_zone_id' => $standingZone->z_id,
            'held'       => 4,
            'sold'       => 3,
        ]);

        $this->assertSame(3, $concert->availableTickets());
    }
}
