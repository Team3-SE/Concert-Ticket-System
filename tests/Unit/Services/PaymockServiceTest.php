<?php

/**
 * PaymockServiceTest
 * ทดสอบสวิตช์เปิด-ปิด การตรวจลายเซ็น HMAC การแปลง URL การสร้างรายการชำระเงิน และการจับคู่/ปรับผลลัพธ์ PaymockService
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\AppUser;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\CustomerOrder;
use App\Models\Organization;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\SystemAnomaly;
use App\Models\Ticket;
use App\Models\Zone;
use App\Models\ZoneInventory;
use App\Services\PaymockService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class PaymockServiceTest extends TestCase
{
    use CreatesTestingSchema;

    /**
     * setUp()
     * เตรียมฐานข้อมูลจำลองใน RAM และตั้งค่า PayMock พื้นฐานก่อนทดสอบ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();

        Config::set('services.paymock.url', 'http://paymock.test');
        Config::set('services.paymock.api_prefix', '/v1');
        Config::set('services.paymock.api_key', 'secret-api-key');
        Config::set('services.paymock.webhook_secret', 'whsec_test_secret');
        Config::set('services.paymock.tolerance', 300);
        Config::set('services.paymock.public_url', 'https://paymock.example.test');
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
     * test_enabled_returns_true_when_url_and_api_key_are_filled()
     * UT-PAY-037: enabled() คืน true เมื่อ url และ api_key มีค่าครบทั้งคู่
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_enabled_returns_true_when_url_and_api_key_are_filled(): void
    {
        Config::set('services.paymock.url', 'http://paymock:8081');
        Config::set('services.paymock.api_key', 'test-api-key');

        $this->assertTrue((new PaymockService())->enabled());
    }

    /**
     * test_enabled_returns_false_when_url_is_empty()
     * UT-PAY-038: enabled() คืน false เมื่อ services.paymock.url ว่าง (แม้มี api_key)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_enabled_returns_false_when_url_is_empty(): void
    {
        Config::set('services.paymock.url', '');
        Config::set('services.paymock.api_key', 'test-api-key');

        $this->assertFalse((new PaymockService())->enabled());
    }

    /**
     * test_enabled_returns_false_when_api_key_is_empty()
     * UT-PAY-055: enabled() คืน false เมื่อ services.paymock.api_key ว่าง (แม้มี url)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_enabled_returns_false_when_api_key_is_empty(): void
    {
        Config::set('services.paymock.url', 'http://paymock:8081');
        Config::set('services.paymock.api_key', '');

        $this->assertFalse((new PaymockService())->enabled());
    }

    /**
     * test_valid_webhook_signature_is_accepted()
     * UT-PAY-001: verifySignature() ยอมรับลายเซ็น HMAC-SHA256 ที่ถูกต้องภายในช่วงเวลาที่อนุญาต
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_valid_webhook_signature_is_accepted(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $rawBody = '{"id":"txn_1","status":"COMPLETED"}';
        $header = $this->signPayload($now->timestamp, $rawBody);

        $this->assertTrue((new PaymockService())->verifySignature($header, $rawBody));
    }

    /**
     * test_verify_signature_rejects_null_header()
     * UT-PAY-002: verifySignature() ปฏิเสธเมื่อไม่มี header X-Signature
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_rejects_null_header(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 1, 12, 0, 0));

        $this->assertFalse((new PaymockService())->verifySignature(null, '{"id":"txn_1"}'));
    }

    /**
     * test_verify_signature_rejects_non_numeric_timestamp()
     * UT-PAY-028: verifySignature() ปฏิเสธเมื่อค่า timestamp t ไม่ใช่ตัวเลข
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_rejects_non_numeric_timestamp(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 1, 12, 0, 0));

        $rawBody = '{"id":"txn_1"}';
        $sig = hash_hmac('sha256', 'not-a-number.' . $rawBody, 'whsec_test_secret');

        $this->assertFalse((new PaymockService())->verifySignature("t=not-a-number,v1={$sig}", $rawBody));
    }

    /**
     * test_verify_signature_rejects_wrong_hmac()
     * UT-PAY-029: verifySignature() ปฏิเสธเมื่อค่า HMAC ไม่ตรงกัน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_rejects_wrong_hmac(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $this->assertFalse((new PaymockService())->verifySignature("t={$now->timestamp},v1=deadbeef0000", '{"id":"txn_1"}'));
    }

    /**
     * test_verify_signature_rejects_tampered_body()
     * UT-PAY-030: verifySignature() ปฏิเสธเมื่อ rawBody ถูกแก้ไขหลังจากลงนามแล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_rejects_tampered_body(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $header = $this->signPayload($now->timestamp, '{"id":"txn_1","amount":1000}');

        $this->assertFalse((new PaymockService())->verifySignature($header, '{"id":"txn_1","amount":100}'));
    }

    /**
     * test_verify_signature_accepts_tolerance_upper_boundaries()
     * UT-PAY-009: BVA timestamp t = T - 299s ยังผ่านเกณฑ์ tolerance 300s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_accepts_tolerance_upper_boundaries(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $rawBody = '{"id":"txn_1"}';
        $header = $this->signPayload($now->timestamp - 299, $rawBody);

        $this->assertTrue((new PaymockService())->verifySignature($header, $rawBody));
    }

    /**
     * test_verify_signature_accepts_exact_300s_tolerance()
     * UT-PAY-014: BVA timestamp t = T - 300s พอดี ยังผ่านเกณฑ์ tolerance 300s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_accepts_exact_300s_tolerance(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $rawBody = '{"id":"txn_1"}';
        $header = $this->signPayload($now->timestamp - 300, $rawBody);

        $this->assertTrue((new PaymockService())->verifySignature($header, $rawBody));
    }

    /**
     * test_verify_signature_rejects_past_301s_timestamp()
     * UT-PAY-010: BVA timestamp t = T - 301s เกินเกณฑ์ tolerance 300s ถูกปฏิเสธ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_rejects_past_301s_timestamp(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $rawBody = '{"id":"txn_1"}';
        $header = $this->signPayload($now->timestamp - 301, $rawBody);

        $this->assertFalse((new PaymockService())->verifySignature($header, $rawBody));
    }

    /**
     * test_verify_signature_accepts_future_299s_timestamp()
     * UT-PAY-025: BVA timestamp ล่วงหน้า t = T + 299s ยังผ่านเกณฑ์ tolerance 300s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_accepts_future_299s_timestamp(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $rawBody = '{"id":"txn_1"}';
        $header = $this->signPayload($now->timestamp + 299, $rawBody);

        $this->assertTrue((new PaymockService())->verifySignature($header, $rawBody));
    }

    /**
     * test_verify_signature_accepts_future_300s_timestamp()
     * UT-PAY-024: BVA timestamp ล่วงหน้า t = T + 300s พอดี ยังผ่านเกณฑ์ tolerance 300s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_accepts_future_300s_timestamp(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $rawBody = '{"id":"txn_1"}';
        $header = $this->signPayload($now->timestamp + 300, $rawBody);

        $this->assertTrue((new PaymockService())->verifySignature($header, $rawBody));
    }

    /**
     * test_verify_signature_rejects_future_301s_timestamp()
     * UT-PAY-023: BVA timestamp ล่วงหน้า t = T + 301s เกินเกณฑ์ tolerance 300s ถูกปฏิเสธ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_verify_signature_rejects_future_301s_timestamp(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $rawBody = '{"id":"txn_1"}';
        $header = $this->signPayload($now->timestamp + 301, $rawBody);

        $this->assertFalse((new PaymockService())->verifySignature($header, $rawBody));
    }

    /**
     * test_public_url_rewrites_host_and_preserves_query()
     * UT-PAY-003: publicUrl() แปลง host ภายในเป็น public_url โดยคง path และ query เดิมไว้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_public_url_rewrites_host_and_preserves_query(): void
    {
        Config::set('services.paymock.public_url', 'https://paymock.example.test');

        $url = (new PaymockService())->publicUrl('http://host.docker.internal/v1/payments/txn_1?source=qr');

        $this->assertSame('https://paymock.example.test/v1/payments/txn_1?source=qr', $url);
    }

    /**
     * test_public_url_returns_null_for_empty_input()
     * UT-PAY-011: publicUrl() คืน null เมื่อส่ง null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_public_url_returns_null_for_empty_input(): void
    {
        $this->assertNull((new PaymockService())->publicUrl(null));
    }

    /**
     * test_public_url_returns_null_for_empty_string()
     * UT-PAY-031: publicUrl() คืน null เมื่อส่งสตริงว่าง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_public_url_returns_null_for_empty_string(): void
    {
        $this->assertNull((new PaymockService())->publicUrl(''));
    }

    /**
     * test_create_attempt_rejects_mismatched_gateway_metadata()
     * UT-PAY-005: createAttempt() โยน RuntimeException เมื่อข้อมูล response ไม่ตรงกับ attempt
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_create_attempt_rejects_mismatched_gateway_metadata(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        [$booking, , $attempt] = $this->seedPaymentChain(Booking::STATUS_PENDING_PAYMENT, 1000.00, $now->copy()->addMinutes(10));

        Http::fake([
            '*' => Http::response([
                'id'       => 'txn_bad',
                'method'   => 'card',
                'currency' => 'USD',
                'amount'   => 999,
            ], 201),
        ]);

        $this->expectException(RuntimeException::class);

        (new PaymockService())->createAttempt($attempt, $booking);
    }

    /**
     * test_create_attempt_succeeds_and_clamps_expires_in_at_60s()
     * UT-PAY-012: createAttempt() ส่ง Idempotency-Key, expires_in=600 และคืนลิงก์จาก gateway
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_create_attempt_succeeds_and_clamps_expires_in_at_60s(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        [$booking, , $attempt] = $this->seedPaymentChain(Booking::STATUS_PENDING_PAYMENT, 1000.00, $now->copy()->addSeconds(600));

        Http::fake([
            '*' => Http::response([
                'id'                 => 'txn_ok_1',
                'method'             => 'promptpay',
                'currency'           => 'THB',
                'amount'             => 1000.00,
                'qrcode_url'         => '/qr/txn_ok_1.svg',
                'checkout_url'       => '/checkout/txn_ok_1',
                'bank_simulator_url' => '/sim/txn_ok_1',
            ], 201),
        ]);

        $result = (new PaymockService())->createAttempt($attempt, $booking);

        $this->assertSame('txn_ok_1', $result['id']);
        $this->assertSame('/qr/txn_ok_1.svg', $result['qrcode_url']);
        $this->assertSame('/checkout/txn_ok_1', $result['checkout_url']);
        $this->assertSame('/sim/txn_ok_1', $result['bank_simulator_url']);

        Http::assertSent(static fn (ClientRequest $request): bool => $request->hasHeader('Idempotency-Key')
            && ($request['expires_in'] ?? null) === 600);
    }

    /**
     * test_create_attempt_clamps_59s_remaining_to_60()
     * UT-PAY-015: BVA createAttempt() ปรับเวลาที่เหลือ 59 วินาทีขึ้นเป็นขั้นต่ำ expires_in=60
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_create_attempt_clamps_59s_remaining_to_60(): void
    {
        $this->assertCreateAttemptExpiresIn($remainingSeconds = 59, $expectedExpiresIn = 60);
    }

    /**
     * test_create_attempt_sends_exact_60s_remaining()
     * UT-PAY-016: BVA createAttempt() ส่ง expires_in=60 เมื่อเหลือเวลา 60 วินาทีพอดี
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_create_attempt_sends_exact_60s_remaining(): void
    {
        $this->assertCreateAttemptExpiresIn($remainingSeconds = 60, $expectedExpiresIn = 60);
    }

    /**
     * test_create_attempt_sends_61s_remaining()
     * UT-PAY-017: BVA createAttempt() ส่ง expires_in=61 เมื่อเหลือเวลา 61 วินาที
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_create_attempt_sends_61s_remaining(): void
    {
        $this->assertCreateAttemptExpiresIn($remainingSeconds = 61, $expectedExpiresIn = 61);
    }

    /**
     * test_failed_result_reopens_intent_without_cancelling_booking()
     * UT-PAY-006: applyResult() กรณี FAILED เปิด intent ใหม่โดยไม่ยกเลิก booking
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_failed_result_reopens_intent_without_cancelling_booking(): void
    {
        Event::fake();
        [$booking, $intent, $attempt] = $this->seedPaymentChain(Booking::STATUS_PENDING_PAYMENT, 1000.00, now()->addMinutes(5));

        $result = (new PaymockService())->applyResult($attempt, [
            'status'       => 'FAILED',
            'failure_code' => 'INSUFFICIENT_FUNDS',
        ], 'webhook');

        $this->assertSame('failed', $result);
        $this->assertSame(PaymentAttempt::STATUS_FAILED, $attempt->fresh()->status);
        $this->assertSame('INSUFFICIENT_FUNDS', $attempt->fresh()->failure_code);
        $this->assertSame(PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, $intent->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING_PAYMENT, $booking->fresh()->status);
    }

    /**
     * test_late_completion_records_payment_late_anomaly()
     * UT-PAY-007: applyResult() กรณีได้รับเงินหลัง booking ถูกยกเลิก สร้าง SystemAnomaly TYPE_PAYMENT_LATE
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_late_completion_records_payment_late_anomaly(): void
    {
        [$booking, , $attempt] = $this->seedPaymentChain(Booking::STATUS_CANCELLED, 1000.00, now()->subMinute());

        $result = (new PaymockService())->applyResult($attempt, [
            'status' => 'COMPLETED',
            'amount' => 1000.00,
        ], 'webhook');

        $this->assertSame('anomaly', $result);
        $this->assertSame(PaymentAttempt::STATUS_FAILED, $attempt->fresh()->status);
        $this->assertSame('LATE_PAYMENT', $attempt->fresh()->failure_code);
        $this->assertSame(1, SystemAnomaly::where('type', SystemAnomaly::TYPE_PAYMENT_LATE)->count());
        $this->assertSame(0, CustomerOrder::count());
        $this->assertSame(0, Ticket::count());
    }

    /**
     * test_apply_result_enforces_amount_tolerance_boundary()
     * UT-PAY-013: BVA ส่วนต่างยอดเงิน +0.010 (> 0.009) คืน anomaly และบันทึก AMOUNT_MISMATCH
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_apply_result_enforces_amount_tolerance_boundary(): void
    {
        $this->assertAmountResult(1000.01, 'anomaly', false);
    }

    /**
     * test_apply_result_accepts_negative_0_008_tolerance()
     * UT-PAY-033: BVA ส่วนต่างยอดเงิน -0.008 (999.992) ยืนยันการจองสำเร็จ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_apply_result_accepts_negative_0_008_tolerance(): void
    {
        $this->assertAmountResult(999.992, 'completed', true);
    }

    /**
     * test_apply_result_accepts_negative_0_009_tolerance()
     * UT-PAY-034: BVA ส่วนต่างยอดเงิน -0.009 พอดี (999.991) ยืนยันการจองสำเร็จ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_apply_result_accepts_negative_0_009_tolerance(): void
    {
        $this->assertAmountResult(999.991, 'completed', true);
    }

    /**
     * test_apply_result_flags_negative_0_01_mismatch()
     * UT-PAY-035: BVA ส่วนต่างยอดเงิน -0.010 (999.990) คืน anomaly และบันทึก AMOUNT_MISMATCH
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_apply_result_flags_negative_0_01_mismatch(): void
    {
        $this->assertAmountResult(999.990, 'anomaly', false);
    }

    /**
     * test_apply_result_accepts_0009_amount_tolerance()
     * UT-PAY-018: BVA ส่วนต่างยอดเงิน +0.009 พอดี (1000.009) ยืนยันการจองสำเร็จ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_apply_result_accepts_0009_amount_tolerance(): void
    {
        $this->assertAmountResult(1000.009, 'completed', true);
    }

    /**
     * test_apply_result_accepts_positive_0_008_tolerance()
     * UT-PAY-032: BVA ส่วนต่างยอดเงิน +0.008 (1000.008) ยืนยันการจองสำเร็จ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_apply_result_accepts_positive_0_008_tolerance(): void
    {
        $this->assertAmountResult(1000.008, 'completed', true);
    }

    /**
     * test_find_attempt_matches_provider_transaction_id()
     * UT-PAY-039: findAttempt() ค้นหา attempt จาก provider_transaction_id โดยตรง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_find_attempt_matches_provider_transaction_id(): void
    {
        $attempt = PaymentAttempt::create([
            'pa_payment_intent_id'    => 1,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_PENDING,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => 'txn_100',
        ]);

        $found = (new PaymockService())->findAttempt(['id' => 'txn_100']);

        $this->assertNotNull($found);
        $this->assertSame($attempt->pa_id, $found->pa_id);
    }

    /**
     * test_find_attempt_falls_back_to_metadata_and_binds_provider_id()
     * UT-PAY-040: findAttempt() fallback จาก metadata.payment_attempt_id แล้วบันทึก provider_transaction_id
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_find_attempt_falls_back_to_metadata_and_binds_provider_id(): void
    {
        $attempt = PaymentAttempt::create([
            'pa_id'                   => 55,
            'pa_payment_intent_id'    => 1,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_PENDING,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => null,
        ]);

        $found = (new PaymockService())->findAttempt([
            'id'       => 'txn_late_1',
            'metadata' => ['payment_attempt_id' => $attempt->pa_id],
        ]);

        $this->assertNotNull($found);
        $this->assertSame(55, $found->pa_id);
        $this->assertSame('txn_late_1', $attempt->fresh()->provider_transaction_id);
    }

    /**
     * test_find_attempt_returns_null_when_unmatched()
     * UT-PAY-041: findAttempt() คืน null เมื่อไม่พบทั้ง provider_transaction_id และ metadata fallback
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_find_attempt_returns_null_when_unmatched(): void
    {
        PaymentAttempt::create([
            'pa_payment_intent_id'    => 1,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_PENDING,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => 'txn_other',
        ]);

        $found = (new PaymockService())->findAttempt([
            'id'       => 'unknown_txn',
            'metadata' => ['payment_attempt_id' => 99999],
        ]);

        $this->assertNull($found);
    }

    /**
     * signPayload($timestamp, $rawBody)
     * สร้างค่า header X-Signature สำหรับทดสอบ verifySignature()
     *
     * @param int $timestamp Unix timestamp
     * @param string $rawBody เนื้อหา request ดิบ
     * @return string header t=...,v1=...
     */
    private function signPayload(int $timestamp, string $rawBody): string
    {
        $hmac = hash_hmac('sha256', $timestamp . '.' . $rawBody, 'whsec_test_secret');

        return "t={$timestamp},v1={$hmac}";
    }

    /**
     * assertCreateAttemptExpiresIn($remainingSeconds, $expectedExpiresIn)
     * ตัวช่วยทดสอบค่าขอบเขต expires_in ใน createAttempt()
     *
     * @param int $remainingSeconds เวลาคงเหลือของการจอง (วินาที)
     * @param int $expectedExpiresIn ค่า expires_in ที่คาดว่าจะส่งไปยัง PayMock
     * @return void ไม่มีค่าส่งกลับ
     */
    private function assertCreateAttemptExpiresIn(int $remainingSeconds, int $expectedExpiresIn): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        [$booking, , $attempt] = $this->seedPaymentChain(Booking::STATUS_PENDING_PAYMENT, 1000.00, $now->copy()->addSeconds($remainingSeconds));

        Http::fake([
            '*' => Http::response([
                'id'       => 'txn_bva',
                'method'   => 'promptpay',
                'currency' => 'THB',
                'amount'   => 1000.00,
            ], 201),
        ]);

        (new PaymockService())->createAttempt($attempt, $booking);

        Http::assertSent(static fn (ClientRequest $request): bool => ($request['expires_in'] ?? null) === $expectedExpiresIn);
    }

    /**
     * assertAmountResult($paidAmount, $expectedReturn, $shouldConfirm)
     * ตัวช่วยทดสอบเกณฑ์ความคลาดเคลื่อนของยอดชำระเงิน ±0.009 ใน applyResult()
     *
     * @param float $paidAmount ยอดที่ gateway แจ้งว่าได้รับ
     * @param string $expectedReturn ค่าผลลัพธ์ที่คาดหวัง (completed|anomaly)
     * @param bool $shouldConfirm true = ต้องยืนยัน booking สำเร็จ, false = ต้องบันทึก SystemAnomaly
     * @return void ไม่มีค่าส่งกลับ
     */
    private function assertAmountResult(float $paidAmount, string $expectedReturn, bool $shouldConfirm): void
    {
        Event::fake();
        [$booking, , $attempt] = $this->seedPaymentChain(Booking::STATUS_PENDING_PAYMENT, 1000.00, now()->addMinutes(10));

        $result = (new PaymockService())->applyResult($attempt, [
            'status' => 'COMPLETED',
            'amount' => $paidAmount,
        ], 'webhook');

        $this->assertSame($expectedReturn, $result);

        if ($shouldConfirm) {
            $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
            $this->assertSame(0, SystemAnomaly::count());
        } else {
            $this->assertSame(PaymentAttempt::STATUS_FAILED, $attempt->fresh()->status);
            $this->assertSame('AMOUNT_MISMATCH', $attempt->fresh()->failure_code);
            $this->assertSame(1, SystemAnomaly::where('type', SystemAnomaly::TYPE_PAYMENT_AMOUNT_MISMATCH)->count());
        }
    }

    /**
     * seedPaymentChain($bookingStatus, $amount, $expiryTime)
     * สร้างข้อมูลครบชุดสำหรับการทดสอบ PaymockService บน SQLite :memory:
     *
     * @param string $bookingStatus สถานะเริ่มต้นของการจอง
     * @param float $amount ยอดเงินของ attempt
     * @param Carbon|null $expiryTime เวลาหมดอายุของการจอง
     * @return array{0: Booking, 1: PaymentIntent, 2: PaymentAttempt}
     */
    private function seedPaymentChain(string $bookingStatus, float $amount, ?Carbon $expiryTime): array
    {
        $org = Organization::create(['name' => 'Test Org']);
        $user = AppUser::create([
            'email'      => 'buyer@example.test',
            'role'       => AppUser::ROLE_CUSTOMER,
            'first_name' => 'Buyer',
            'last_name'  => 'One',
        ]);
        $concert = Concert::create([
            'c_organization_id' => $org->org_id,
            'name'              => 'PayMock Fest',
            'artist'            => 'Artist',
            'venue'             => 'Arena',
            'event_datetime'    => now()->addDays(5),
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C24',
        ]);
        $zone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Standing GA',
            'zone_type'    => Zone::TYPE_STANDING,
            'price'        => $amount,
            'capacity'     => 100,
        ]);
        ZoneInventory::create([
            'zi_zone_id' => $zone->z_id,
            'held'       => 1,
            'sold'       => 0,
        ]);
        $booking = Booking::create([
            'b_user_id'           => $user->u_id,
            'b_zone_id'           => $zone->z_id,
            'booking_code'        => 'BK-PM-' . uniqid(),
            'order_code_reserved' => 'ORD-C000024-' . random_int(100000, 999999),
            'zone_price_snapshot' => $amount,
            'zone_name_snapshot'  => 'Standing GA',
            'standing_quantity'   => 1,
            'total_amount'        => $amount,
            'status'              => $bookingStatus,
            'expiry_time'         => $expiryTime,
        ]);
        $intent = PaymentIntent::create([
            'pi_booking_id' => $booking->b_id,
            'amount'        => $amount,
            'status'        => PaymentIntent::STATUS_PROCESSING,
            'order_code'    => $booking->order_code_reserved,
        ]);
        $attempt = PaymentAttempt::create([
            'pa_payment_intent_id' => $intent->pi_id,
            'attempt_number'       => 1,
            'method'               => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'               => $amount,
            'status'               => PaymentAttempt::STATUS_PENDING,
            'provider'             => PaymentAttempt::PROVIDER_PAYMOCK,
            'idempotency_key'      => 'pa-key-' . uniqid(),
        ]);

        return [$booking, $intent, $attempt];
    }
}
