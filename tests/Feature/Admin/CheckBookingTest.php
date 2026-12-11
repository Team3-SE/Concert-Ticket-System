<?php

/**
 * CheckBookingTest
 * ทดสอบหน้าตรวจสอบการจองและการกรองข้อมูลสำหรับ Admin
 * Author: 67160434 จิตฏิยากร โสภา
 * Created: 08/12/2569
 * Updated: 08/12/2569 67160434 จิตฏิยากร โสภา
 */

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AppUser;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CheckBookingTest extends TestCase
{
    private int $adminId;

    private int $customerId;

    private int $zoneId;

    /**
     * สร้าง schema ขั้นต่ำตามตารางที่หน้าตรวจสอบการจองใช้งาน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createSchema();
        $this->adminId = $this->createUser(AppUser::ROLE_ADMIN, 'admin@example.test');
        $this->customerId = $this->createUser(AppUser::ROLE_CUSTOMER, 'customer@example.test', [
            'first_name' => 'สมชาย',
            'last_name' => 'ใจดี',
            'phone' => '0812345678',
        ]);
        $organizationId = DB::table('organization')->insertGetId(['name' => 'ผู้จัดทดสอบ']);
        $concertId = DB::table('concert')->insertGetId([
            'c_organization_id' => $organizationId,
            'name' => 'คอนเสิร์ตทดสอบ',
            'artist' => 'ศิลปินทดสอบ',
            'venue' => 'กรุงเทพฯ',
            'concert_code' => 'C000024',
            'status' => 'ON_SALE',
        ]);
        $this->zoneId = (int) DB::table('zone')->insertGetId([
            'z_concert_id' => $concertId,
            'name' => 'GA Floor',
            'zone_type' => 'SEATED',
            'price' => 2500,
            'capacity' => 100,
        ]);
    }

    /**
     * แสดงรายละเอียดการจองและไม่ส่งเลขบัตรเต็มไปยังหน้า
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_admin_can_review_booking_details_without_exposing_full_card_number(): void
    {
        $bookingId = $this->createBooking('BKG-C000024-000001', Booking::STATUS_CONFIRMED);
        $intentId = $this->createPaymentIntent($bookingId, PaymentIntent::STATUS_SUCCEEDED);
        $this->createAttempt($intentId, PaymentAttempt::STATUS_COMPLETED, [
            'card' => [
                'brand' => 'Visa',
                'last4' => '4482',
                'number' => 'sensitive-card-number',
            ],
        ]);
        DB::table('booking_seat')->insert([
            'bs_booking_id' => $bookingId,
            'bs_seat_id' => 12,
            'seat_label_snapshot' => 'A12',
        ]);

        $this->actingAs(Admin::query()->findOrFail($this->adminId))
            ->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertSee('BKG-C000024-000001')
            ->assertSee('สมชาย ใจดี')
            ->assertSee('ผู้จัดทดสอบ')
            ->assertSee('คอนเสิร์ตทดสอบ')
            ->assertSee('A12 (GA Floor)')
            ->assertSee('บัตรเครดิต (Visa 4482)')
            ->assertSee('8 ส.ค. 2569 09:15')
            ->assertSee('ชำระเงินสำเร็จ')
            ->assertDontSee('sensitive-card-number');
    }

    /**
     * ค้นหารหัสการจองและกรองเฉพาะรายการที่ attempt ล่าสุดล้มเหลว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_admin_can_search_and_filter_failed_bookings(): void
    {
        $failedBookingId = $this->createBooking('BKG-C000024-000002', Booking::STATUS_PENDING_PAYMENT);
        $intentId = $this->createPaymentIntent($failedBookingId, PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD);
        $this->createAttempt($intentId, PaymentAttempt::STATUS_FAILED);
        $this->createBooking('BKG-C000024-000003', Booking::STATUS_PENDING_PAYMENT);

        $this->actingAs(Admin::query()->findOrFail($this->adminId))
            ->get(route('admin.bookings.index', [
                'search' => 'BKG-C000024-000002',
                'status' => 'failed',
            ]))
            ->assertOk()
            ->assertSee('BKG-C000024-000002')
            ->assertSee('ชำระเงินไม่สำเร็จ')
            ->assertDontSee('BKG-C000024-000003');
    }

    /**
     * แสดงสถานะหมดอายุเมื่อเวลาชำระเงินของการจองผ่านไปแล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_expired_booking_is_available_in_expired_status_filter(): void
    {
        $this->createBooking(
            'BKG-C000024-000004',
            Booking::STATUS_PENDING_PAYMENT,
            now()->subMinute()->toDateTimeString()
        );

        $this->actingAs(Admin::query()->findOrFail($this->adminId))
            ->get(route('admin.bookings.index', ['status' => 'expired']))
            ->assertOk()
            ->assertSee('BKG-C000024-000004')
            ->assertSee('หมดอายุชำระเงิน');
    }

    /**
     * คงสถานะล้มเหลวไว้แม้การจองถูกยกเลิกหลังหมดเวลา
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_failed_payment_remains_failed_after_booking_expiry(): void
    {
        $bookingId = $this->createBooking(
            'BKG-C000024-000005',
            Booking::STATUS_CANCELLED,
            now()->subMinutes(11)->toDateTimeString()
        );
        $intentId = $this->createPaymentIntent($bookingId, PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD);
        $this->createAttempt($intentId, PaymentAttempt::STATUS_FAILED);
        $admin = Admin::query()->findOrFail($this->adminId);

        $this->actingAs($admin)
            ->get(route('admin.bookings.index', ['status' => 'failed']))
            ->assertOk()
            ->assertSee('BKG-C000024-000005')
            ->assertSee('ล้มเหลว')
            ->assertSee('ชำระเงินไม่สำเร็จ');

        $this->actingAs($admin)
            ->get(route('admin.bookings.index', ['status' => 'expired']))
            ->assertOk()
            ->assertDontSee('BKG-C000024-000005');
    }

    /**
     * ปฏิเสธผู้ใช้ที่ไม่ใช่ Admin
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_non_admin_cannot_open_check_booking_page(): void
    {
        $customer = AppUser::query()->findOrFail($this->customerId);

        $this->actingAs($customer)
            ->getJson(route('admin.bookings.index'))
            ->assertForbidden();
    }

    /**
     * แสดงจำนวนรายการและ Pagination เมื่อมีการจองเกินหนึ่งหน้า
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_booking_list_is_paginated(): void
    {
        for ($index = 1; $index <= 11; $index++) {
            $this->createBooking(sprintf('BKG-C000024-%06d', $index), Booking::STATUS_PENDING_PAYMENT);
        }

        $this->actingAs(Admin::query()->findOrFail($this->adminId))
            ->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertSeeText('แสดง 1 - 10 จากทั้งหมด 11 รายการ')
            ->assertSee('page=2');
    }

    /**
     * สร้างตารางที่เกี่ยวข้องกับการทดสอบโดยไม่ใช้ Migration ส่วนกลาง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    private function createSchema(): void
    {
        Schema::create('app_user', function (Blueprint $table): void {
            $table->increments('u_id');
            $table->string('email')->nullable();
            $table->string('password_hash')->nullable();
            $table->string('role');
            $table->tinyInteger('account_status')->default(1);
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('username')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('organization', function (Blueprint $table): void {
            $table->increments('org_id');
            $table->string('name');
        });

        Schema::create('concert', function (Blueprint $table): void {
            $table->increments('c_id');
            $table->integer('c_organization_id');
            $table->string('name');
            $table->string('artist');
            $table->string('venue');
            $table->string('concert_code');
            $table->string('status');
            $table->dateTime('deleted_at')->nullable();
        });

        Schema::create('zone', function (Blueprint $table): void {
            $table->increments('z_id');
            $table->integer('z_concert_id');
            $table->string('name');
            $table->string('zone_type');
            $table->decimal('price', 12, 2);
            $table->integer('capacity');
        });

        Schema::create('booking', function (Blueprint $table): void {
            $table->increments('b_id');
            $table->integer('b_user_id');
            $table->integer('b_zone_id');
            $table->dateTime('booking_date');
            $table->decimal('total_amount', 12, 2);
            $table->string('status');
            $table->dateTime('expiry_time')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->string('booking_code');
            $table->string('order_code_reserved')->nullable();
            $table->decimal('zone_price_snapshot', 12, 2)->default(0);
            $table->string('zone_name_snapshot')->nullable();
            $table->integer('standing_quantity')->nullable();
        });

        Schema::create('booking_seat', function (Blueprint $table): void {
            $table->integer('bs_booking_id');
            $table->integer('bs_seat_id');
            $table->string('seat_label_snapshot');
        });

        Schema::create('payment_intent', function (Blueprint $table): void {
            $table->increments('pi_id');
            $table->integer('pi_booking_id');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('THB');
            $table->string('status');
            $table->string('order_code');
            $table->json('metadata')->nullable();
            $table->integer('succeeded_attempt_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('payment_attempt', function (Blueprint $table): void {
            $table->increments('pa_id');
            $table->integer('pa_payment_intent_id');
            $table->integer('attempt_number');
            $table->string('method');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('THB');
            $table->string('status');
            $table->string('provider')->default('paymock');
            $table->string('provider_transaction_id')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->string('failure_code')->nullable();
            $table->json('gateway_snapshot')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    /**
     * สร้างผู้ใช้ Admin หรือลูกค้าสำหรับทดสอบ
     *
     * @param string $role บทบาทผู้ใช้
     * @param string $email อีเมลผู้ใช้
     * @param array<string, mixed> $attributes ข้อมูลผู้ใช้เพิ่มเติม
     * @return int รหัสผู้ใช้
     */
    private function createUser(string $role, string $email, array $attributes = []): int
    {
        return (int) DB::table('app_user')->insertGetId(array_merge([
            'email' => $email,
            'role' => $role,
            'account_status' => AppUser::STATUS_ACTIVE,
        ], $attributes));
    }

    /**
     * สร้างข้อมูลการจองที่ผูกกับลูกค้าทดสอบ
     *
     * @param string $code รหัสการจอง
     * @param string $status สถานะการจอง
     * @param string|null $expiryTime เวลาหมดอายุของการจอง
     * @return int รหัสการจอง
     */
    private function createBooking(string $code, string $status, ?string $expiryTime = null): int
    {
        return (int) DB::table('booking')->insertGetId([
            'b_user_id' => $this->customerId,
            'b_zone_id' => $this->zoneId,
            'booking_date' => '2026-08-08 09:15:00',
            'total_amount' => 5000,
            'status' => $status,
            'expiry_time' => $expiryTime ?? now()->addMinutes(30),
            'booking_code' => $code,
            'order_code_reserved' => 'ORD-' . substr($code, 4),
            'zone_price_snapshot' => 2500,
            'zone_name_snapshot' => 'GA Floor',
            'standing_quantity' => 0,
        ]);
    }

    /**
     * สร้าง PaymentIntent สำหรับการจอง
     *
     * @param int $bookingId รหัสการจอง
     * @param string $status สถานะ PaymentIntent
     * @return int รหัส PaymentIntent
     */
    private function createPaymentIntent(int $bookingId, string $status): int
    {
        return (int) DB::table('payment_intent')->insertGetId([
            'pi_booking_id' => $bookingId,
            'amount' => 5000,
            'currency' => 'THB',
            'status' => $status,
            'order_code' => 'ORD-' . $bookingId,
        ]);
    }

    /**
     * สร้าง PaymentAttempt สำหรับ PaymentIntent
     *
     * @param int $intentId รหัส PaymentIntent
     * @param string $status สถานะ PaymentAttempt
     * @param array<string, mixed> $snapshot ข้อมูล gateway snapshot
     * @return void ไม่มีค่าส่งกลับ
     */
    private function createAttempt(int $intentId, string $status, array $snapshot = []): void
    {
        DB::table('payment_attempt')->insert([
            'pa_payment_intent_id' => $intentId,
            'attempt_number' => 1,
            'method' => 'CREDIT_CARD',
            'amount' => 5000,
            'currency' => 'THB',
            'status' => $status,
            'gateway_snapshot' => json_encode($snapshot),
        ]);
    }
}
