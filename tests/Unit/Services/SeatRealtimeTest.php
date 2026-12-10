<?php

/**
 * SeatRealtimeTest
 * ทดสอบการรวม batch เหตุการณ์ Realtime การจำกัดความถี่ (throttle) และข้อมูล meta sequence
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Events\BookingStatusChanged;
use App\Events\SalesStatsUpdated;
use App\Events\ZoneAvailabilityChanged;
use App\Events\ZoneSeatsChanged;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\Seat;
use App\Models\Zone;
use App\Services\SeatRealtime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class SeatRealtimeTest extends TestCase
{
    use CreatesTestingSchema;

    /**
     * setUp()
     * เตรียมฐานข้อมูลจำลองใน RAM และล้าง Cache ก่อนทดสอบ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();
        Cache::flush();
        SeatRealtime::flush();
    }

    /**
     * tearDown()
     * ล้างเวลาทดสอบและคิวค้างหลังจบแต่ละเคส
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        SeatRealtime::flush();
        parent::tearDown();
    }

    /**
     * test_flush_batches_and_deduplicates_events()
     * UT-RT-001: รวมรายการเปลี่ยนสถานะที่นั่ง โซน และการจองแบบไม่ซ้ำแล้วส่งหลัง commit
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_flush_batches_and_deduplicates_events(): void
    {
        Event::fake([
            ZoneSeatsChanged::class,
            ZoneAvailabilityChanged::class,
            BookingStatusChanged::class,
            SalesStatsUpdated::class,
        ]);

        $concert = Concert::create([
            'c_organization_id' => 1,
            'name'              => 'RT Concert',
            'artist'            => 'Artist',
            'venue'             => 'Hall',
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0030',
        ]);

        $seatedZone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Seated A',
            'zone_type'    => Zone::TYPE_SEATED,
            'price'        => 1000,
            'capacity'     => 10,
        ]);

        $standingZone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Standing B',
            'zone_type'    => Zone::TYPE_STANDING,
            'price'        => 800,
            'capacity'     => 20,
        ]);

        $seat = Seat::create([
            's_zone_id'           => $seatedZone->z_id,
            'row'                 => 'A',
            'number'              => 1,
            'seat_booking_status' => Seat::STATUS_LOCKED,
            'seat_status'         => Seat::SEAT_AVAILABLE,
        ]);

        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => $seatedZone->z_id,
            'booking_code'        => 'BK-RT-1',
            'order_code_reserved' => 'ORD-RT-1',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Seated A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        DB::transaction(function () use ($seat, $standingZone, $booking): void {
            SeatRealtime::seatChanged($seat);
            SeatRealtime::seatChanged($seat);
            SeatRealtime::zoneChanged($standingZone->z_id);
            SeatRealtime::bookingChanged($booking);
        });

        Event::assertDispatchedTimes(ZoneSeatsChanged::class, 1);
        Event::assertDispatched(ZoneSeatsChanged::class, fn (ZoneSeatsChanged $event): bool => count($event->seats) === 1);
        Event::assertDispatchedTimes(ZoneAvailabilityChanged::class, 1);
        Event::assertDispatchedTimes(BookingStatusChanged::class, 1);

        // คิวภายในถูกล้างจนว่างแล้ว เรียก flush() ซ้ำไม่ส่ง event เพิ่ม
        SeatRealtime::flush();
        Event::assertDispatchedTimes(ZoneSeatsChanged::class, 1);
    }

    /**
     * test_stats_changed_dispatches_immediately_when_not_throttled()
     * UT-RT-002: statsChanged() ส่ง SalesStatsUpdated ทันทีเมื่อไม่มี throttle lock
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_stats_changed_dispatches_immediately_when_not_throttled(): void
    {
        Event::fake([SalesStatsUpdated::class]);

        SeatRealtime::statsChanged(10, 'payment');

        Event::assertDispatchedTimes(SalesStatsUpdated::class, 1);
        Event::assertDispatched(SalesStatsUpdated::class, fn (SalesStatsUpdated $event): bool => $event->concertId === 10 && $event->reason === 'payment');
    }

    /**
     * test_stats_changed_queues_pending_when_throttled()
     * UT-RT-003: เมื่อติด throttle 1 วินาที statsChanged() เก็บค้างไว้ใน realtime:stats:pending
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_stats_changed_queues_pending_when_throttled(): void
    {
        Event::fake([SalesStatsUpdated::class]);
        Cache::put('realtime:stats:throttle:10', 1, 10);

        SeatRealtime::statsChanged(10, 'checkin');

        Event::assertNotDispatched(SalesStatsUpdated::class);
        $this->assertSame([10 => 'checkin'], Cache::get('realtime:stats:pending'));
    }

    /**
     * test_flush_pending_stats_dispatches_queued_concerts()
     * UT-RT-004: flushPendingStats() ส่งรายการที่ค้างอยู่และล้างคิวออกจาก Cache
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_flush_pending_stats_dispatches_queued_concerts(): void
    {
        Event::fake([SalesStatsUpdated::class]);
        Cache::put('realtime:stats:pending', [10 => 'checkin', 11 => 'status'], 60);

        $processed = SeatRealtime::flushPendingStats();

        $this->assertSame(2, $processed);
        Event::assertDispatchedTimes(SalesStatsUpdated::class, 2);
        $this->assertNull(Cache::get('realtime:stats:pending'));
    }

    /**
     * test_meta_increments_channel_sequence_and_includes_timestamp()
     * UT-RT-005: meta() คืนเวลา server_time แบบ ISO-8601 และเพิ่ม sequence ทีละ 1 ต่อ channel
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_meta_increments_channel_sequence_and_includes_timestamp(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $first = SeatRealtime::meta('zone.5');
        $second = SeatRealtime::meta('zone.5');

        $this->assertSame(1, $first['sequence']);
        $this->assertSame(2, $second['sequence']);
        $this->assertSame($now->toIso8601String(), $first['server_time']);
    }

    /**
     * test_realtime_swallows_transport_exceptions_safely()
     * UT-RT-006: จับ Throwable จาก Cache/Broadcast แล้วคืนค่าอย่างปลอดภัยโดยไม่ทำลายธุรกรรม
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_realtime_swallows_transport_exceptions_safely(): void
    {
        Cache::shouldReceive('add')->andThrow(new RuntimeException('Cache down'));
        Cache::shouldReceive('lock')->andThrow(new RuntimeException('Lock down'));

        $meta = SeatRealtime::meta('zone.5');
        $flushed = SeatRealtime::flushPendingStats();
        SeatRealtime::flush();

        $this->assertNull($meta['sequence']);
        $this->assertSame(0, $flushed);
    }
}
