<?php

/**
 * CheckInControllerTest
 * ทดสอบสิทธิ์การเข้าถึงคอนเสิร์ต การนับสถิติบัตร และการจัดรูปแบบผลการสแกนใน CheckInController
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Controllers;

use App\Http\Controllers\CheckInController;
use App\Models\AppUser;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\StaffConcert;
use App\Models\Ticket;
use App\Models\TicketValidationLog;
use App\Models\Zone;
use Illuminate\Support\Carbon;
use ReflectionMethod;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class CheckInControllerTest extends TestCase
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
     * test_available_concerts_allows_organizer_own_active_concert()
     * UT-CHK-001: Organizer เห็นคอนเสิร์ตขององค์กรตนเองที่เปิดขายอยู่โดยไม่ต้องมี StaffConcert
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_concerts_allows_organizer_own_active_concert(): void
    {
        $this->useMysqlTestingSchema();

        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $organizer = AppUser::create([
            'email'             => 'org@example.test',
            'role'              => AppUser::ROLE_ORGANIZER,
            'u_organization_id' => 1,
        ]);

        $concert = Concert::create([
            'c_organization_id'   => 1,
            'name'                => 'Org Active Concert',
            'artist'              => 'Artist',
            'venue'               => 'Arena',
            'sale_start_datetime' => $now->copy()->subHour(),
            'event_datetime'      => $now->copy()->addHours(2),
            'status'              => Concert::STATUS_ON_SALE,
            'concert_code'        => 'C0101',
        ]);

        $ids = $this->invokeAvailableConcerts($organizer)->pluck('c_id')->all();

        $this->assertContains($concert->c_id, $ids);
    }

    /**
     * test_available_concerts_returns_actively_assigned_concert_for_staff()
     * UT-CHK-002: Staff เห็นเฉพาะคอนเสิร์ตที่ได้รับมอบหมายสถานะ ACTIVE ในองค์กรเดียวกัน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_concerts_returns_actively_assigned_concert_for_staff(): void
    {
        $this->useMysqlTestingSchema();

        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $staff = AppUser::create([
            'email'             => 'staff@example.test',
            'role'              => AppUser::ROLE_STAFF,
            'u_organization_id' => 1,
        ]);

        $concert = Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Assigned Concert',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'event_datetime'    => $now->copy()->addHours(2),
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0102',
        ]);

        StaffConcert::create([
            'sc_staff_id'   => $staff->u_id,
            'sc_concert_id' => $concert->c_id,
            'status'        => StaffConcert::STATUS_ACTIVE,
        ]);

        $ids = $this->invokeAvailableConcerts($staff)->pluck('c_id')->all();

        $this->assertSame([$concert->c_id], $ids);
    }

    /**
     * test_available_concerts_excludes_unassigned_or_inactive_staff_concerts()
     * UT-CHK-003: Staff ไม่เห็นคอนเสิร์ตที่ไม่ได้รับมอบหมายหรือถูกเพิกถอนสิทธิ์ (STATUS_REVOKED)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_concerts_excludes_unassigned_or_inactive_staff_concerts(): void
    {
        $this->useMysqlTestingSchema();

        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $staff = AppUser::create([
            'email'             => 'staff2@example.test',
            'role'              => AppUser::ROLE_STAFF,
            'u_organization_id' => 1,
        ]);

        $revokedConcert = Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Revoked Concert',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'event_datetime'    => $now->copy()->addHours(2),
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0103',
        ]);
        StaffConcert::create([
            'sc_staff_id'   => $staff->u_id,
            'sc_concert_id' => $revokedConcert->c_id,
            'status'        => StaffConcert::STATUS_REVOKED,
        ]);

        Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Unassigned Concert',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'event_datetime'    => $now->copy()->addHours(2),
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0104',
        ]);

        $ids = $this->invokeAvailableConcerts($staff)->pluck('c_id')->all();

        $this->assertSame([], $ids);
    }

    /**
     * test_available_concerts_excludes_unstarted_and_organizer_closed_concerts()
     * UT-CHK-004: ไม่คืนคอนเสิร์ตที่ยังไม่เปิดขายหรือผู้จัดปิดแล้ว แต่ยังคืนคอนเสิร์ตที่เลยเวลาแสดงและผู้จัดยังไม่ปิด
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_available_concerts_excludes_unstarted_and_organizer_closed_concerts(): void
    {
        $this->useMysqlTestingSchema();

        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $organizer = AppUser::create([
            'email'             => 'org2@example.test',
            'role'              => AppUser::ROLE_ORGANIZER,
            'u_organization_id' => 1,
        ]);

        Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Scheduled',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'event_datetime'    => $now->copy()->addDay(),
            'status'            => Concert::STATUS_SCHEDULED,
            'concert_code'      => 'C0105',
        ]);
        Concert::create([
            'c_organization_id'   => 1,
            'name'                => 'Not Started Sale',
            'artist'              => 'Artist',
            'venue'               => 'Arena',
            'sale_start_datetime' => $now->copy()->addHour(),
            'event_datetime'      => $now->copy()->addDay(),
            'status'              => Concert::STATUS_ON_SALE,
            'concert_code'        => 'C0106',
        ]);
        $ended = Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Ended Concert',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'event_datetime'    => $now->copy()->subMinute(),
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0107',
        ]);

        Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Closed By Organizer',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'event_datetime'    => $now->copy()->addHours(2),
            'status'            => Concert::STATUS_COMPLETED,
            'concert_code'      => 'C0108',
        ]);

        $ids = $this->invokeAvailableConcerts($organizer)->pluck('c_id')->all();

        $this->assertSame([$ended->c_id], $ids);
    }

    /**
     * test_get_ticket_stats_counts_only_valid_confirmed_tickets()
     * UT-CHK-005: getTicketStats() นับเฉพาะตั๋ว status=valid ของ booking สถานะ CONFIRMED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_get_ticket_stats_counts_only_valid_confirmed_tickets(): void
    {
        $zone = Zone::create([
            'z_concert_id' => 50,
            'name'         => 'Zone A',
            'zone_type'    => Zone::TYPE_STANDING,
            'price'        => 1000,
            'capacity'     => 100,
        ]);

        $confirmedBooking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => $zone->z_id,
            'booking_code'        => 'BK-CHK-1',
            'order_code_reserved' => 'ORD-CHK-1',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 3000,
            'status'              => Booking::STATUS_CONFIRMED,
        ]);

        $pendingBooking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => $zone->z_id,
            'booking_code'        => 'BK-CHK-2',
            'order_code_reserved' => 'ORD-CHK-2',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        Ticket::create(['t_booking_id' => $confirmedBooking->b_id, 't_zone_id' => $zone->z_id, 'ticket_code' => 'T1', 'qr_code' => 'Q1', 'status' => Ticket::STATUS_VALID, 'is_used' => true, 'slot_no' => 1]);
        Ticket::create(['t_booking_id' => $confirmedBooking->b_id, 't_zone_id' => $zone->z_id, 'ticket_code' => 'T2', 'qr_code' => 'Q2', 'status' => Ticket::STATUS_VALID, 'is_used' => false, 'slot_no' => 2]);
        Ticket::create(['t_booking_id' => $confirmedBooking->b_id, 't_zone_id' => $zone->z_id, 'ticket_code' => 'T3', 'qr_code' => 'Q3', 'status' => Ticket::STATUS_VOID, 'is_used' => false, 'slot_no' => 3]);
        Ticket::create(['t_booking_id' => $pendingBooking->b_id, 't_zone_id' => $zone->z_id, 'ticket_code' => 'T4', 'qr_code' => 'Q4', 'status' => Ticket::STATUS_VALID, 'is_used' => false, 'slot_no' => 1]);

        $controller = new CheckInController();
        $method = new ReflectionMethod($controller, 'getTicketStats');
        $method->setAccessible(true);

        $stats = $method->invoke($controller, 50);

        $this->assertSame([
            'checkedIn'    => 1,
            'notCheckedIn' => 1,
            'total'        => 2,
        ], $stats);
    }

    /**
     * test_format_scan_applies_snapshots_standing_fallback_and_labels()
     * UT-CHK-006: formatScan() ใช้ snapshot โซน, fallback "บัตรยืน" และแปลงสถานะเป็น "ผ่าน"
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_format_scan_applies_snapshots_standing_fallback_and_labels(): void
    {
        $customer = AppUser::create([
            'email'      => 'vip@example.test',
            'role'       => AppUser::ROLE_CUSTOMER,
            'first_name' => 'Somchai',
            'last_name'  => 'Jaidee',
        ]);
        $zone = Zone::create([
            'z_concert_id' => 1,
            'name'         => 'VIP Live',
            'zone_type'    => Zone::TYPE_STANDING,
            'price'        => 2500,
            'capacity'     => 50,
        ]);
        $booking = Booking::create([
            'b_user_id'           => $customer->u_id,
            'b_zone_id'           => $zone->z_id,
            'booking_code'        => 'BK-FMT-1',
            'order_code_reserved' => 'ORD-FMT-1',
            'zone_price_snapshot' => 2500,
            'zone_name_snapshot'  => 'VIP',
            'standing_quantity'   => 1,
            'total_amount'        => 2500,
            'status'              => Booking::STATUS_CONFIRMED,
        ]);
        $ticket = Ticket::create([
            't_booking_id'        => $booking->b_id,
            't_zone_id'           => $zone->z_id,
            'ticket_code'         => 'TKT-FMT-1',
            'qr_code'             => 'QR-FMT-1',
            'seat_label_snapshot' => null,
            'status'              => Ticket::STATUS_VALID,
            'is_used'             => true,
            'slot_no'             => 1,
        ]);
        $log = TicketValidationLog::create([
            'tvl_ticket_id'   => $ticket->t_id,
            'tvl_staff_id'    => 1,
            'validation_time' => '2026-11-01 18:30:45',
            'result'          => true,
        ]);
        $log->load(['ticket.booking.customer', 'ticket.zone', 'ticket.seat']);

        $controller = new CheckInController();
        $method = new ReflectionMethod($controller, 'formatScan');
        $method->setAccessible(true);

        $formatted = $method->invoke($controller, $log);

        $this->assertSame('VIP', $formatted['zone']);
        $this->assertSame('บัตรยืน', $formatted['seat']);
        $this->assertTrue($formatted['status']);
        $this->assertSame('ผ่าน', $formatted['statusLabel']);
        $this->assertSame('Somchai Jaidee', $formatted['name']);
    }

    /**
     * invokeAvailableConcerts($user)
     * เรียกเมธอด private availableConcerts() ผ่าน ReflectionMethod แล้วดึงผลลัพธ์
     *
     * @param AppUser $user บัญชีผู้ใช้ Organizer หรือ Staff
     * @return \Illuminate\Database\Eloquent\Collection รายการคอนเสิร์ตที่เข้าเงื่อนไข
     */
    private function invokeAvailableConcerts(AppUser $user)
    {
        $controller = new CheckInController();
        $method = new ReflectionMethod($controller, 'availableConcerts');
        $method->setAccessible(true);

        return $method->invoke($controller, $user)->get();
    }
}
