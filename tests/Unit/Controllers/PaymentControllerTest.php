<?php

/**
 * PaymentControllerTest
 * ทดสอบการคำนวณยอดชำระ การจำกัดอัตราความล้มเหลว (Rate Limit) การตรวจสถานะ และการหมดอายุใน PaymentController
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Controllers;

use App\Http\Controllers\User\PaymentController;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Mockery;
use ReflectionMethod;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class PaymentControllerTest extends TestCase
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
     * test_calculate_amount_without_protection()
     * UT-PAY-004: คำนวณยอดชำระเมื่อไม่เลือกประกัน (ค่าบริการ 30 บาท, ค่าประกัน 0.00)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_calculate_amount_without_protection(): void
    {
        $booking = new Booking(['total_amount' => 1500.00]);

        $this->assertSame(0.00, $this->invokeFee($booking, []));
        $this->assertSame(1530.00, $this->invokeAmount($booking, []));
    }

    /**
     * test_calculate_amount_with_one_protection()
     * UT-PAY-026: คำนวณยอดชำระเมื่อเลือกประกัน 1 ตัวเลือก (5% = 75.00 + ค่าบริการ 30)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_calculate_amount_with_one_protection(): void
    {
        $booking = new Booking(['total_amount' => 1500.00]);

        $this->assertSame(75.00, $this->invokeFee($booking, ['show']));
        $this->assertSame(1605.00, $this->invokeAmount($booking, ['show']));
    }

    /**
     * test_calculate_amount_with_two_protections()
     * UT-PAY-027: คำนวณยอดชำระเมื่อเลือกประกัน 2 ตัวเลือก (150.00 + ค่าบริการ 30)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_calculate_amount_with_two_protections(): void
    {
        $booking = new Booking(['total_amount' => 1500.00]);

        $this->assertSame(150.00, $this->invokeFee($booking, ['show', 'travel']));
        $this->assertSame(1680.00, $this->invokeAmount($booking, ['show', 'travel']));
    }

    /**
     * test_protection_fee_and_total_at_min_plus_one_0_01()
     * UT-PAY-036: BVA ยอดบัตร 0.01 บาทพร้อมประกัน 1 ตัวเลือก คืนค่าประกัน 0.00 และยอดรวม 30.01
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_protection_fee_and_total_at_min_plus_one_0_01(): void
    {
        $booking = new Booking(['total_amount' => 0.01]);

        $this->assertSame(0.00, $this->invokeFee($booking, ['show']));
        $this->assertSame(30.01, $this->invokeAmount($booking, ['show']));
    }

    /**
     * test_rate_limit_allows_zero_failures()
     * UT-PAY-042: BVA Rate Limit อนุญาตเมื่อไม่มีความล้มเหลว (0 ครั้ง = Min)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_allows_zero_failures(): void
    {
        $this->seedFailedAttempts(0, '1.2.3.4', 'fp-1', now());

        $this->assertTrue((new PaymentController())->checkRateLimit(1, '1.2.3.4', 'fp-1'));
    }

    /**
     * test_rate_limit_allows_one_failure()
     * UT-PAY-043: BVA Rate Limit อนุญาตเมื่อมีความล้มเหลว 1 ครั้ง (Min+1)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_allows_one_failure(): void
    {
        $this->seedFailedAttempts(1, '1.2.3.4', null, now());

        $this->assertTrue((new PaymentController())->checkRateLimit(1, '1.2.3.4', null));
    }

    /**
     * test_rate_limit_allows_four_failures()
     * UT-PAY-044: BVA Rate Limit อนุญาตเมื่อมีความล้มเหลว 4 ครั้ง (Max-1)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_allows_four_failures(): void
    {
        $this->seedFailedAttempts(4, '1.2.3.4', null, now());

        $this->assertTrue((new PaymentController())->checkRateLimit(1, '1.2.3.4', null));
    }

    /**
     * test_rate_limit_blocks_at_five_failures()
     * UT-PAY-045: BVA Rate Limit บล็อกเมื่อมีความล้มเหลวครบ 5 ครั้ง (Max)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_blocks_at_five_failures(): void
    {
        $this->seedFailedAttempts(5, '1.2.3.4', null, now());

        $this->assertFalse((new PaymentController())->checkRateLimit(1, '1.2.3.4', null));
    }

    /**
     * test_rate_limit_blocks_above_five_failures()
     * UT-PAY-046: BVA Rate Limit บล็อกเมื่อมีความล้มเหลว 6 ครั้ง (Max+1)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_blocks_above_five_failures(): void
    {
        $this->seedFailedAttempts(6, '1.2.3.4', null, now());

        $this->assertFalse((new PaymentController())->checkRateLimit(1, '1.2.3.4', null));
    }

    /**
     * test_rate_limit_counts_failures_at_899s()
     * UT-PAY-047: BVA ช่วงเวลา 15 นาที นับรวมรายการที่เกิดเมื่อ T - 899 วินาที
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_counts_failures_at_899s(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now->copy()->subSeconds(899));
        $this->seedFailedAttempts(5, '1.2.3.4', null, $now->copy()->subSeconds(899));

        Carbon::setTestNow($now);

        $this->assertFalse((new PaymentController())->checkRateLimit(1, '1.2.3.4', null));
    }

    /**
     * test_rate_limit_counts_failures_at_exact_900s()
     * UT-PAY-048: BVA ช่วงเวลา 15 นาที นับรวมรายการที่เกิดเมื่อ T - 900 วินาทีพอดี (>=)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_counts_failures_at_exact_900s(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now->copy()->subSeconds(900));
        $this->seedFailedAttempts(5, '1.2.3.4', null, $now->copy()->subSeconds(900));

        Carbon::setTestNow($now);

        $this->assertFalse((new PaymentController())->checkRateLimit(1, '1.2.3.4', null));
    }

    /**
     * test_rate_limit_ignores_failures_older_than_900s()
     * UT-PAY-049: BVA ช่วงเวลา 15 นาที ไม่นับรายการที่เก่ากว่า 900 วินาที (T - 901s)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_ignores_failures_older_than_900s(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now->copy()->subSeconds(901));
        $this->seedFailedAttempts(5, '1.2.3.4', null, $now->copy()->subSeconds(901));

        Carbon::setTestNow($now);

        $this->assertTrue((new PaymentController())->checkRateLimit(1, '1.2.3.4', null));
    }

    /**
     * test_rate_limit_matches_device_fingerprint_across_ips()
     * UT-PAY-050: checkRateLimit() ตรวจจับ deviceFingerprint เดียวกันแม้เปลี่ยน IP
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rate_limit_matches_device_fingerprint_across_ips(): void
    {
        $this->seedFailedAttempts(5, '9.9.9.9', 'fp-shared', now());

        $this->assertFalse((new PaymentController())->checkRateLimit(1, '1.2.3.4', 'fp-shared'));
    }

    /**
     * test_verify_payment_returns_true_when_completed()
     * UT-PAY-051: verifyPayment() คืน true เมื่อ attempt มีสถานะ COMPLETED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_payment_returns_true_when_completed(): void
    {
        $attempt = PaymentAttempt::create([
            'pa_payment_intent_id' => 1,
            'attempt_number'       => 1,
            'method'               => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'               => 1000,
            'status'               => PaymentAttempt::STATUS_COMPLETED,
        ]);

        $this->assertTrue((new PaymentController())->verifyPayment($attempt->pa_id));
    }

    /**
     * test_verify_payment_returns_false_when_not_completed()
     * UT-PAY-052: verifyPayment() คืน false เมื่อ attempt ยังไม่เป็น COMPLETED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_payment_returns_false_when_not_completed(): void
    {
        $attempt = PaymentAttempt::create([
            'pa_payment_intent_id' => 1,
            'attempt_number'       => 1,
            'method'               => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'               => 1000,
            'status'               => PaymentAttempt::STATUS_PENDING,
        ]);

        $this->assertFalse((new PaymentController())->verifyPayment($attempt->pa_id));
    }

    /**
     * test_verify_payment_throws_when_attempt_missing()
     * UT-PAY-053: verifyPayment() โยน ModelNotFoundException เมื่อไม่พบ paymentId
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_payment_throws_when_attempt_missing(): void
    {
        $this->expectException(ModelNotFoundException::class);

        (new PaymentController())->verifyPayment(999999);
    }

    /**
     * test_expire_booking_delegates_to_release_seats()
     * UT-PAY-054: expireBooking() เรียก $booking->releaseSeats() เพื่อปล่อยที่นั่งและยกเลิกการจอง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_expire_booking_delegates_to_release_seats(): void
    {
        $bookingMock = Mockery::mock(Booking::class);
        $bookingMock->shouldReceive('releaseSeats')->once();

        $controller = new PaymentController();
        $method = new ReflectionMethod($controller, 'expireBooking');
        $method->setAccessible(true);
        $method->invoke($controller, $bookingMock);

        $this->assertTrue(true);
    }

    /**
     * invokeFee($booking, $protection)
     * เรียกเมธอด private calculateProtectionFee() ผ่าน ReflectionMethod
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param array<int, string> $protection ตัวเลือกประกัน
     * @return float ค่าประกันรวม
     */
    private function invokeFee(Booking $booking, array $protection): float
    {
        $controller = new PaymentController();
        $method = new ReflectionMethod($controller, 'calculateProtectionFee');
        $method->setAccessible(true);

        return $method->invoke($controller, $booking, $protection);
    }

    /**
     * invokeAmount($booking, $protection)
     * เรียกเมธอด private calculateAmount() ผ่าน ReflectionMethod
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param array<int, string> $protection ตัวเลือกประกัน
     * @return float ยอดชำระรวม
     */
    private function invokeAmount(Booking $booking, array $protection): float
    {
        $controller = new PaymentController();
        $method = new ReflectionMethod($controller, 'calculateAmount');
        $method->setAccessible(true);

        return $method->invoke($controller, $booking, $protection);
    }

    /**
     * seedFailedAttempts($count, $ip, $fingerprint, $createdAt)
     * สร้าง Booking, PaymentIntent และ PaymentAttempt สถานะ FAILED ตามจำนวนที่ต้องการ
     *
     * @param int $count จำนวน attempt ที่ล้มเหลว
     * @param string $ip ที่อยู่ IP ใน gateway_snapshot
     * @param string|null $fingerprint รหัสอุปกรณ์ใน gateway_snapshot
     * @param Carbon $createdAt เวลาที่สร้างรายการ
     * @return void ไม่มีค่าส่งกลับ
     */
    private function seedFailedAttempts(int $count, string $ip, ?string $fingerprint, Carbon $createdAt): void
    {
        $booking = Booking::create([
            'b_user_id'           => 1,
            'b_zone_id'           => 1,
            'booking_code'        => 'BK-RL-1',
            'order_code_reserved' => 'ORD-RL-1',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        $intent = PaymentIntent::create([
            'pi_booking_id' => $booking->b_id,
            'amount'        => 1000,
            'status'        => PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
            'order_code'    => 'ORD-RL-1',
        ]);

        for ($attemptNumber = 1; $attemptNumber <= $count; $attemptNumber++) {
            $attempt = PaymentAttempt::create([
                'pa_payment_intent_id' => $intent->pi_id,
                'attempt_number'       => $attemptNumber,
                'method'               => PaymentAttempt::METHOD_CREDIT_CARD,
                'amount'               => 1000,
                'status'               => PaymentAttempt::STATUS_FAILED,
                'gateway_snapshot'     => [
                    'client' => array_filter([
                        'ipAddress'         => $ip,
                        'deviceFingerprint' => $fingerprint,
                    ], static fn ($value): bool => $value !== null),
                ],
            ]);
            $attempt->created_at = $createdAt;
            $attempt->save();
        }
    }
}
