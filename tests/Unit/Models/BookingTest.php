<?php

/**
 * BookingTest
 * ทดสอบการตรวจสอบวันหมดอายุ การคำนวณยอด การออกเลขคำสั่งซื้อ การยืนยัน ยกเลิก และปล่อยที่นั่งของ Booking
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Events\BookingStatusChanged;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Concert;
use App\Models\CustomerOrder;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\Seat;
use App\Models\SeatLockLog;
use App\Models\Zone;
use App\Models\ZoneInventory;
use App\Services\SeatLockService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class BookingTest extends TestCase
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
     * test_pending_booking_is_expired_after_expiry_time()
     * UT-BOOK-001: checkExpiry() คืน true เมื่อเลยเวลาหมดอายุแล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_pending_booking_is_expired_after_expiry_time(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = new Booking([
            'status'      => Booking::STATUS_PENDING_PAYMENT,
            'expiry_time' => $now->copy()->subSecond(),
        ]);

        $this->assertTrue($booking->checkExpiry());
    }

    /**
     * test_expiry_boundary_is_not_past()
     * UT-BOOK-007: checkExpiry() คืน false เมื่อ expiry_time เท่ากับเวลาปัจจุบันพอดี
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_expiry_boundary_is_not_past(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = new Booking([
            'status'      => Booking::STATUS_PENDING_PAYMENT,
            'expiry_time' => $now->copy(),
        ]);

        $this->assertFalse($booking->checkExpiry());
    }

    /**
     * test_future_or_non_pending_booking_is_not_expired()
     * UT-BOOK-002: checkExpiry() คืน false เมื่อ expiry_time อยู่ในอนาคต
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_future_or_non_pending_booking_is_not_expired(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = new Booking([
            'status'      => Booking::STATUS_PENDING_PAYMENT,
            'expiry_time' => $now->copy()->addSecond(),
        ]);

        $this->assertFalse($booking->checkExpiry());
    }

    /**
     * test_pending_booking_without_expiry_is_not_expired()
     * UT-BOOK-003: checkExpiry() คืน false เมื่อ expiry_time เป็น null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_pending_booking_without_expiry_is_not_expired(): void
    {
        $booking = new Booking([
            'status'      => Booking::STATUS_PENDING_PAYMENT,
            'expiry_time' => null,
        ]);

        $this->assertFalse($booking->checkExpiry());
    }

    /**
     * test_is_standing_requires_positive_quantity()
     * UT-BOOK-004: isStanding() คืน false เมื่อ standing_quantity = 0
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_standing_requires_positive_quantity(): void
    {
        $booking = new Booking(['standing_quantity' => 0]);

        $this->assertFalse($booking->isStanding());
    }

    /**
     * test_positive_standing_quantity_is_standing()
     * UT-BOOK-005: isStanding() คืน true เมื่อ standing_quantity = 1
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_positive_standing_quantity_is_standing(): void
    {
        $booking = new Booking(['standing_quantity' => 1]);

        $this->assertTrue($booking->isStanding());
    }

    /**
     * test_is_standing_at_min_plus_one()
     * UT-BOOK-012: isStanding() คืน true เมื่อ standing_quantity = 2
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_standing_at_min_plus_one(): void
    {
        $booking = new Booking(['standing_quantity' => 2]);

        $this->assertTrue($booking->isStanding());
    }

    /**
     * test_is_standing_rejects_null_and_negative()
     * UT-BOOK-013: isStanding() คืน false เมื่อ standing_quantity เป็น null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_standing_rejects_null_and_negative(): void
    {
        $booking = new Booking(['standing_quantity' => null]);

        $this->assertFalse($booking->isStanding());
    }

    /**
     * test_is_standing_returns_false_for_negative_quantity()
     * UT-BOOK-023: isStanding() คืน false เมื่อ standing_quantity ติดลบ (-1)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_standing_returns_false_for_negative_quantity(): void
    {
        $booking = new Booking(['standing_quantity' => -1]);

        $this->assertFalse($booking->isStanding());
    }

    /**
     * test_standing_ticket_quantity_returns_standing_quantity()
     * UT-BOOK-006: ticketQuantity() ของโซนยืนคืนค่าตาม standing_quantity
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_standing_ticket_quantity_returns_standing_quantity(): void
    {
        $booking = new Booking([
            'standing_quantity'   => 3,
            'zone_price_snapshot' => 250.00,
        ]);

        $this->assertSame(3, $booking->ticketQuantity());
    }

    /**
     * test_calculate_total_uses_zone_price_snapshot()
     * UT-BOOK-021: calculateTotal() คูณจำนวนบัตรกับ zone_price_snapshot
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_calculate_total_uses_zone_price_snapshot(): void
    {
        $booking = new Booking([
            'standing_quantity'   => 3,
            'zone_price_snapshot' => 250.00,
        ]);

        $this->assertSame(750.00, $booking->calculateTotal());
    }

    /**
     * test_ticket_quantity_returns_zero_when_empty()
     * UT-BOOK-016: ticketQuantity() คืน 0 เมื่อไม่มีทั้ง standing_quantity และ booking_seat
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_ticket_quantity_returns_zero_when_empty(): void
    {
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => 1,
            'booking_code'        => 'BK-EMPTY-1',
            'order_code_reserved' => 'ORD-EMPTY-1',
            'standing_quantity'   => null,
            'zone_price_snapshot' => 500.00,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 0,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        $this->assertSame(0, $booking->ticketQuantity());
    }

    /**
     * test_calculate_total_returns_zero_when_empty()
     * UT-BOOK-022: calculateTotal() คืน 0.00 เมื่อจำนวนบัตรเป็น 0
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_calculate_total_returns_zero_when_empty(): void
    {
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => 1,
            'booking_code'        => 'BK-EMPTY-2',
            'order_code_reserved' => 'ORD-EMPTY-2',
            'standing_quantity'   => null,
            'zone_price_snapshot' => 500.00,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 0,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        $this->assertSame(0.00, $booking->calculateTotal());
    }

    /**
     * test_cancelled_booking_is_never_expired()
     * UT-BOOK-011: checkExpiry() คืน false สำหรับการจองสถานะ CANCELLED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_cancelled_booking_is_never_expired(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = new Booking([
            'status'      => Booking::STATUS_CANCELLED,
            'expiry_time' => $now->copy()->subSecond(),
        ]);

        $this->assertFalse($booking->checkExpiry());
    }

    /**
     * test_confirmed_booking_is_never_expired()
     * UT-BOOK-020: checkExpiry() คืน false สำหรับการจองสถานะ CONFIRMED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_confirmed_booking_is_never_expired(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = new Booking([
            'status'      => Booking::STATUS_CONFIRMED,
            'expiry_time' => $now->copy()->subSecond(),
        ]);

        $this->assertFalse($booking->checkExpiry());
    }

    /**
     * test_generate_order_code_continues_sequence_and_guards_overflow()
     * UT-BOOK-008: generateOrderCode() เริ่มต้นที่ลำดับ 000001 เมื่อยังไม่มีเลขเดิม
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_generate_order_code_continues_sequence_and_guards_overflow(): void
    {
        $concert = new Concert(['concert_code' => 'C24']);

        $this->assertSame('ORD-C000024-000001', Booking::generateOrderCode($concert));
    }

    /**
     * test_generate_order_code_returns_second_sequence()
     * UT-BOOK-026: generateOrderCode() ต่อเลขจาก booking เดิมเป็นลำดับ 000002
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_generate_order_code_returns_second_sequence(): void
    {
        $concert = new Concert(['concert_code' => 'C24']);
        Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => 1,
            'booking_code'        => 'BK-SEQ-1',
            'order_code_reserved' => 'ORD-C000024-000001',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        $this->assertSame('ORD-C000024-000002', Booking::generateOrderCode($concert));
    }

    /**
     * test_generate_order_code_returns_999998()
     * UT-BOOK-027: generateOrderCode() ต่อเลขจาก customer_order เดิม 999997 เป็น 999998
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_generate_order_code_returns_999998(): void
    {
        $concert = new Concert(['concert_code' => 'C24']);
        CustomerOrder::create([
            'uo_booking_id'         => 1,
            'uo_payment_attempt_id' => 1,
            'order_code'            => 'ORD-C000024-999997',
        ]);

        $this->assertSame('ORD-C000024-999998', Booking::generateOrderCode($concert));
    }

    /**
     * test_generate_order_code_accepts_max_sequence_999999()
     * UT-BOOK-014: generateOrderCode() ยอมรับลำดับสูงสุด 999999
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_generate_order_code_accepts_max_sequence_999999(): void
    {
        $concert = new Concert(['concert_code' => 'C24']);
        CustomerOrder::create([
            'uo_booking_id'         => 1,
            'uo_payment_attempt_id' => 1,
            'order_code'            => 'ORD-C000024-999998',
        ]);

        $this->assertSame('ORD-C000024-999999', Booking::generateOrderCode($concert));
    }

    /**
     * test_generate_order_code_throws_on_sequence_overflow()
     * UT-BOOK-015: generateOrderCode() โยน RuntimeException เมื่อลำดับเกิน 999999
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_generate_order_code_throws_on_sequence_overflow(): void
    {
        $concert = new Concert(['concert_code' => 'C24']);
        Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => 1,
            'booking_code'        => 'BK-SEQ-MAX',
            'order_code_reserved' => 'ORD-C000024-999999',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        $this->expectException(RuntimeException::class);

        Booking::generateOrderCode($concert);
    }

    /**
     * test_concert_id_returns_zone_concert_id()
     * UT-BOOK-028: concertId() คืน z_concert_id จาก relation zone
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_concert_id_returns_zone_concert_id(): void
    {
        $booking = new Booking();
        $booking->setRelation('zone', new Zone(['z_concert_id' => 42]));

        $this->assertSame(42, $booking->concertId());
    }

    /**
     * test_concert_id_returns_zero_when_zone_missing()
     * UT-BOOK-029: concertId() คืน 0 เมื่อไม่มี relation zone
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_concert_id_returns_zero_when_zone_missing(): void
    {
        $booking = new Booking();
        $booking->setRelation('zone', null);

        $this->assertSame(0, $booking->concertId());
    }

    /**
     * test_confirm_booking_marks_seated_booking_confirmed_and_sold()
     * UT-BOOK-030: confirmBooking() ยืนยันการจองโซนนั่ง เป็น CONFIRMED/SOLD และแจ้ง Realtime
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_confirm_booking_marks_seated_booking_confirmed_and_sold(): void
    {
        Event::fake();

        $zone = Zone::create([
            'z_concert_id' => 1,
            'name'         => 'Seated A',
            'zone_type'    => Zone::TYPE_SEATED,
            'price'        => 1000,
            'capacity'     => 10,
        ]);
        $seat = Seat::create([
            's_zone_id'           => $zone->z_id,
            'row'                 => 'A',
            'number'              => 1,
            'seat_booking_status' => Seat::STATUS_LOCKED,
            'seat_status'         => Seat::SEAT_AVAILABLE,
        ]);
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => $zone->z_id,
            'booking_code'        => 'BK-CONF-1',
            'order_code_reserved' => 'ORD-CONF-1',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Seated A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);
        BookingSeat::create([
            'bs_booking_id'       => $booking->b_id,
            'bs_seat_id'          => $seat->s_id,
            'seat_label_snapshot' => 'A1',
        ]);
        $lockLog = SeatLockLog::create([
            'sll_booking_id' => $booking->b_id,
            'sll_seat_id'    => $seat->s_id,
            'locked_at'      => now(),
        ]);

        $booking->confirmBooking();

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        $this->assertSame(Seat::STATUS_SOLD, $seat->fresh()->seat_booking_status);
        $this->assertNotNull($lockLog->fresh()->sold_at);
        Event::assertDispatched(BookingStatusChanged::class);
    }

    /**
     * test_confirm_booking_moves_standing_inventory_from_held_to_sold()
     * UT-BOOK-031: confirmBooking() ย้ายยอดบัตรยืนใน ZoneInventory จาก held ไป sold
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_confirm_booking_moves_standing_inventory_from_held_to_sold(): void
    {
        Event::fake();

        $zone = Zone::create([
            'z_concert_id' => 1,
            'name'         => 'Standing',
            'zone_type'    => Zone::TYPE_STANDING,
            'price'        => 800,
            'capacity'     => 100,
        ]);
        $inventory = ZoneInventory::create([
            'zi_zone_id' => $zone->z_id,
            'held'       => 3,
            'sold'       => 1,
        ]);
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => $zone->z_id,
            'booking_code'        => 'BK-CONF-2',
            'order_code_reserved' => 'ORD-CONF-2',
            'zone_price_snapshot' => 800,
            'zone_name_snapshot'  => 'Standing',
            'standing_quantity'   => 3,
            'total_amount'        => 2400,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        $booking->confirmBooking();

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        $this->assertSame(0, $inventory->fresh()->held);
        $this->assertSame(4, $inventory->fresh()->sold);
    }

    /**
     * test_cancel_booking_sets_cancelled_and_notifies_realtime()
     * UT-BOOK-032: cancelBooking() เปลี่ยนสถานะเป็น CANCELLED และแจ้ง BookingStatusChanged
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_cancel_booking_sets_cancelled_and_notifies_realtime(): void
    {
        Event::fake();

        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => 1,
            'booking_code'        => 'BK-CANC-1',
            'order_code_reserved' => 'ORD-CANC-1',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        $booking->cancelBooking();

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        Event::assertDispatched(BookingStatusChanged::class);
    }

    /**
     * test_release_seats_releases_locks_attempts_and_cancels_pending_booking()
     * UT-BOOK-033: releaseSeats() ปลดล็อกที่นั่ง ปิด lock log ยกเลิก attempt/intent และปล่อย Redis lock
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_seats_releases_locks_attempts_and_cancels_pending_booking(): void
    {
        Event::fake();

        $zone = Zone::create([
            'z_concert_id' => 1,
            'name'         => 'Seated A',
            'zone_type'    => Zone::TYPE_SEATED,
            'price'        => 1000,
            'capacity'     => 10,
        ]);
        $seat = Seat::create([
            's_zone_id'           => $zone->z_id,
            'row'                 => 'A',
            'number'              => 1,
            'seat_booking_status' => Seat::STATUS_LOCKED,
            'seat_status'         => Seat::SEAT_AVAILABLE,
        ]);
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => $zone->z_id,
            'booking_code'        => 'BK-REL-1',
            'order_code_reserved' => 'ORD-REL-1',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Seated A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);
        BookingSeat::create([
            'bs_booking_id'       => $booking->b_id,
            'bs_seat_id'          => $seat->s_id,
            'seat_label_snapshot' => 'A1',
        ]);
        $lockLog = SeatLockLog::create([
            'sll_booking_id' => $booking->b_id,
            'sll_seat_id'    => $seat->s_id,
            'locked_at'      => now(),
        ]);
        $intent = PaymentIntent::create([
            'pi_booking_id' => $booking->b_id,
            'amount'        => 1000,
            'status'        => PaymentIntent::STATUS_PROCESSING,
            'order_code'    => 'ORD-REL-1',
        ]);
        $attempt = PaymentAttempt::create([
            'pa_payment_intent_id' => $intent->pi_id,
            'attempt_number'       => 1,
            'method'               => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'               => 1000,
            'status'               => PaymentAttempt::STATUS_PENDING,
        ]);

        $this->mock(SeatLockService::class, function ($mock) use ($seat): void {
            $mock->shouldReceive('releaseSeats')
                ->once()
                ->with([$seat->s_id], 'BK-REL-1');
        });

        $booking->releaseSeats();

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(Seat::STATUS_AVAILABLE, $seat->fresh()->seat_booking_status);
        $this->assertNotNull($lockLog->fresh()->released_at);
        $this->assertSame(PaymentAttempt::STATUS_EXPIRED, $attempt->fresh()->status);
        $this->assertSame(PaymentIntent::STATUS_CANCELLED, $intent->fresh()->status);
    }

    /**
     * test_release_seats_ignores_non_pending_booking()
     * UT-BOOK-034: releaseSeats() ไม่ปล่อยซ้ำเมื่อสถานะใน DB ไม่ใช่ PENDING_PAYMENT
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_seats_ignores_non_pending_booking(): void
    {
        $zone = Zone::create([
            'z_concert_id' => 1,
            'name'         => 'Seated A',
            'zone_type'    => Zone::TYPE_SEATED,
            'price'        => 1000,
            'capacity'     => 10,
        ]);
        $seat = Seat::create([
            's_zone_id'           => $zone->z_id,
            'row'                 => 'A',
            'number'              => 1,
            'seat_booking_status' => Seat::STATUS_SOLD,
            'seat_status'         => Seat::SEAT_AVAILABLE,
        ]);
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => $zone->z_id,
            'booking_code'        => 'BK-CONF-DONE',
            'order_code_reserved' => 'ORD-CONF-DONE',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Seated A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_CONFIRMED,
        ]);
        BookingSeat::create([
            'bs_booking_id'       => $booking->b_id,
            'bs_seat_id'          => $seat->s_id,
            'seat_label_snapshot' => 'A1',
        ]);

        $this->mock(SeatLockService::class, function ($mock): void {
            $mock->shouldNotReceive('releaseSeats');
        });

        $booking->releaseSeats();

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        $this->assertSame(Seat::STATUS_SOLD, $seat->fresh()->seat_booking_status);
    }

    /**
     * test_release_redis_seat_locks_forwards_seat_ids_and_code()
     * UT-BOOK-035: releaseRedisSeatLocks() ส่งรหัสที่นั่งและ booking_code ไปยัง SeatLockService::releaseSeats()
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_redis_seat_locks_forwards_seat_ids_and_code(): void
    {
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => 1,
            'booking_code'        => 'BK-001',
            'order_code_reserved' => 'ORD-001',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 2000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);
        BookingSeat::create(['bs_booking_id' => $booking->b_id, 'bs_seat_id' => 11, 'seat_label_snapshot' => 'A1']);
        BookingSeat::create(['bs_booking_id' => $booking->b_id, 'bs_seat_id' => 12, 'seat_label_snapshot' => 'A2']);

        $this->mock(SeatLockService::class, function ($mock): void {
            $mock->shouldReceive('releaseSeats')
                ->once()
                ->with([11, 12], 'BK-001');
        });

        $booking->releaseRedisSeatLocks();
    }

    /**
     * test_release_redis_seat_locks_skips_when_booking_code_empty()
     * UT-BOOK-036: releaseRedisSeatLocks() ข้ามทันทีเมื่อ booking_code ว่าง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_redis_seat_locks_skips_when_booking_code_empty(): void
    {
        $booking = new Booking(['booking_code' => '']);

        $this->mock(SeatLockService::class, function ($mock): void {
            $mock->shouldNotReceive('releaseSeats');
        });

        $booking->releaseRedisSeatLocks();
        $this->assertTrue(true);
    }

    /**
     * test_release_expired_skips_booking_1s_before_expiry()
     * UT-BOOK-037: BVA releaseExpired() ไม่ปล่อยจองเมื่อ expiry_time = T + 1s (ไม่มี attempt)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_expired_skips_booking_1s_before_expiry(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = $this->seedPendingBooking($now->copy()->addSecond(), 'BK-EXP-37');

        $this->assertSame(0, Booking::releaseExpired());
        $this->assertSame(Booking::STATUS_PENDING_PAYMENT, $booking->fresh()->status);
    }

    /**
     * test_release_expired_releases_booking_at_exact_expiry()
     * UT-BOOK-038: BVA releaseExpired() ปล่อยจองทันทีเมื่อ expiry_time = T (ไม่มี attempt)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_expired_releases_booking_at_exact_expiry(): void
    {
        Event::fake();
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = $this->seedPendingBooking($now->copy(), 'BK-EXP-38');

        $this->assertSame(1, Booking::releaseExpired());
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    /**
     * test_release_expired_releases_booking_1s_after_expiry()
     * UT-BOOK-039: BVA releaseExpired() ปล่อยจองทันทีเมื่อ expiry_time = T - 1s (ไม่มี attempt)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_expired_releases_booking_1s_after_expiry(): void
    {
        Event::fake();
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = $this->seedPendingBooking($now->copy()->subSecond(), 'BK-EXP-39');

        $this->assertSame(1, Booking::releaseExpired());
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    /**
     * test_release_expired_with_pending_attempt_skips_1s_before_expiry()
     * UT-BOOK-040: BVA releaseExpired() พร้อม PENDING attempt ยังไม่ปล่อยเมื่อ expiry_time = T + 1s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_expired_with_pending_attempt_skips_1s_before_expiry(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = $this->seedPendingBooking($now->copy()->addSecond(), 'BK-EXP-40', true);

        $this->assertSame(0, Booking::releaseExpired());
        $this->assertSame(Booking::STATUS_PENDING_PAYMENT, $booking->fresh()->status);
    }

    /**
     * test_release_expired_with_pending_attempt_releases_immediately_at_exact_expiry()
     * UT-BOOK-041: BVA releaseExpired() พร้อม PENDING attempt ปล่อยทันทีเมื่อ expiry_time = T (ไม่มีช่วงผ่อนปรน)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_expired_with_pending_attempt_releases_immediately_at_exact_expiry(): void
    {
        Event::fake();
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = $this->seedPendingBooking($now->copy(), 'BK-EXP-41', true);

        $this->assertSame(1, Booking::releaseExpired());
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    /**
     * test_release_expired_with_pending_attempt_releases_immediately_1s_after_expiry()
     * UT-BOOK-042: BVA releaseExpired() พร้อม PENDING attempt ปล่อยทันทีเมื่อ expiry_time = T - 1s (ไม่มีช่วงผ่อนปรน)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_expired_with_pending_attempt_releases_immediately_1s_after_expiry(): void
    {
        Event::fake();
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $booking = $this->seedPendingBooking($now->copy()->subSecond(), 'BK-EXP-42', true);

        $this->assertSame(1, Booking::releaseExpired());
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    /**
     * seedPendingBooking($expiryTime, $code, $withPendingAttempt)
     * สร้าง Booking สถานะ PENDING_PAYMENT และ PaymentAttempt (ถ้าต้องการ) สำหรับทดสอบ releaseExpired
     *
     * @param Carbon $expiryTime เวลาหมดอายุของการจอง
     * @param string $code รหัสการจอง
     * @param bool $withPendingAttempt true = สร้าง PaymentAttempt PENDING ที่มี provider_transaction_id ด้วย
     * @return Booking การจองที่สร้างขึ้น
     */
    private function seedPendingBooking(Carbon $expiryTime, string $code, bool $withPendingAttempt = false): Booking
    {
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => 1,
            'booking_code'        => $code,
            'order_code_reserved' => 'ORD-' . $code,
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
            'expiry_time'         => $expiryTime,
        ]);

        if ($withPendingAttempt) {
            $intent = PaymentIntent::create([
                'pi_booking_id' => $booking->b_id,
                'amount'        => 1000,
                'status'        => PaymentIntent::STATUS_PROCESSING,
                'order_code'    => 'ORD-' . $code,
            ]);

            PaymentAttempt::create([
                'pa_payment_intent_id'    => $intent->pi_id,
                'attempt_number'          => 1,
                'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
                'amount'                  => 1000,
                'status'                  => PaymentAttempt::STATUS_PENDING,
                'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
                'provider_transaction_id' => 'txn_' . $code,
            ]);
        }

        return $booking;
    }
}
