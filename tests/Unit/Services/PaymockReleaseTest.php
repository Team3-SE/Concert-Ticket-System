<?php

/**
 * PaymockReleaseTest
 * ทดสอบการปิดรายการชำระเงินที่ PayMock และผลที่ส่งมาหลังรายการถูกปิด
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\AppUser;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\Organization;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\SystemAnomaly;
use App\Models\Zone;
use App\Models\ZoneInventory;
use App\Services\PaymockService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class PaymockReleaseTest extends TestCase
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
     * test_completed_after_attempt_expired_records_late_payment()
     * UT-PAY-056: เมื่อเงินเข้าหลังระบบปิดรายการชำระเงินนั้นไปแล้ว (attempt เป็น EXPIRED) ระบบบันทึก SystemAnomaly(PAYMENT_LATE) และไม่ยืนยันการจอง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_completed_after_attempt_expired_records_late_payment(): void
    {
        [$booking, , $attempt] = $this->pending();
        $attempt->update(['status' => PaymentAttempt::STATUS_EXPIRED]);
        $this->assertSame('anomaly', (new PaymockService())->applyResult($attempt, ['status' => 'COMPLETED', 'amount' => 1000], 'webhook'));
        $this->assertSame([PaymentAttempt::STATUS_FAILED, 'LATE_PAYMENT'], [$attempt->fresh()->status, $attempt->fresh()->failure_code]);
        $this->assertSame(1, SystemAnomaly::where('type', SystemAnomaly::TYPE_PAYMENT_LATE)->count());
        $this->assertNotSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    /**
     * test_unknown_status_stays_pending()
     * UT-PAY-057: ผลที่ยังไม่สิ้นสุดหรือไม่รู้จักจาก Gateway ไม่เปลี่ยนสถานะรายการชำระเงิน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_unknown_status_stays_pending(): void
    {
        [, , $attempt] = $this->pending();
        foreach ([['status' => 'PENDING'], ['status' => 'SOMETHING'], []] as $data) {
            $this->assertSame('pending', (new PaymockService())->applyResult($attempt, $data, 'webhook'));
        }
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $attempt->fresh()->status);
    }

    /**
     * test_processed_attempt_is_ignored()
     * UT-PAY-058: ผลที่ส่งซ้ำหลังชำระเงินสำเร็จแล้วถูกข้าม
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_processed_attempt_is_ignored(): void
    {
        [, , $attempt] = $this->pending();
        $attempt->update(['status' => PaymentAttempt::STATUS_COMPLETED]);
        foreach (['COMPLETED', 'FAILED', 'EXPIRED'] as $status) {
            $this->assertSame('ignored', (new PaymockService())->applyResult($attempt, ['status' => $status, 'amount' => 1000], 'webhook'));
        }
        $this->assertSame(PaymentAttempt::STATUS_COMPLETED, $attempt->fresh()->status);
        $this->assertSame(0, SystemAnomaly::count());
    }

    /**
     * test_close_payment_returns_true_when_cancelled()
     * UT-PAY-059: ปิดรายการสำเร็จเมื่อ PayMock ตอบ 200
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_close_payment_returns_true_when_cancelled(): void
    {
        [, , $attempt] = $this->pending();
        Http::fake(['*' => Http::response([], 200)]);
        $this->assertTrue((new PaymockService())->closePayment($attempt));
        Http::assertSent(static fn (ClientRequest $request): bool => $request->method() === 'POST' && $request->url() === 'http://paymock.test/v1/payments/txn_1/cancel');
        Http::assertSentCount(1);
    }

    /**
     * test_close_payment_returns_true_when_not_found()
     * UT-PAY-060: ถือว่าปิดรายการสำเร็จเมื่อ PayMock ไม่มีรายการนี้แล้ว (404)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_close_payment_returns_true_when_not_found(): void
    {
        [, , $attempt] = $this->pending();
        Http::fake(['*' => Http::response([], 404)]);
        $this->assertTrue((new PaymockService())->closePayment($attempt));
    }

    /**
     * test_close_payment_syncs_when_cannot_cancel()
     * UT-PAY-061: เมื่อ PayMock ตอบ 409 ระบบดึงสถานะจริงมาอัปเดตรายการชำระเงิน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_close_payment_syncs_when_cannot_cancel(): void
    {
        [, , $attempt] = $this->pending();
        Http::fake(['*/cancel' => Http::response([], 409), '*' => Http::response(['status' => 'FAILED', 'failure_code' => 'card_declined'])]);
        $this->assertTrue((new PaymockService())->closePayment($attempt));
        $this->assertSame([PaymentAttempt::STATUS_FAILED, 'card_declined'], [$attempt->fresh()->status, $attempt->fresh()->failure_code]);
    }

    /**
     * test_close_payment_returns_false_when_gateway_fails()
     * UT-PAY-062: ปิดรายการไม่สำเร็จเมื่อ PayMock ตอบ 500 หรือเชื่อมต่อไม่ได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_close_payment_returns_false_when_gateway_fails(): void
    {
        [, , $attempt] = $this->pending();
        Http::fake(['*' => Http::sequence()->push([], 500)->pushFailedConnection()]);
        $this->assertFalse((new PaymockService())->closePayment($attempt));
        $this->assertFalse((new PaymockService())->closePayment($attempt));
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $attempt->fresh()->status);
    }

    /**
     * test_cancel_released_payments_cancels_every_payment_when_enabled()
     * UT-PAY-063: ระบบสั่งยกเลิกทุกรายการของการจองที่ถูกปล่อย และไม่ส่งคำขอเมื่อไม่มีรายการหรือปิดใช้ PayMock
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_cancel_released_payments_cancels_every_payment_when_enabled(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        (new PaymockService())->cancelReleasedPayments([]);
        Config::set('services.paymock.api_key', '');
        (new PaymockService())->cancelReleasedPayments(['txn_1']);
        Http::assertNothingSent();
        Config::set('services.paymock.api_key', 'secret-api-key');
        (new PaymockService())->cancelReleasedPayments(['txn_1', 'txn_2']);
        Http::assertSentCount(2);
        Http::assertSent(static fn (ClientRequest $request): bool => str_ends_with($request->url(), '/payments/txn_2/cancel'));
    }

    /**
     * pending()
     * สร้างการจองที่รอชำระพร้อมรายการชำระเงินที่ PayMock
     *
     * @return array ผลลัพธ์ที่ใช้ตรวจ
     */
    private function pending(): array
    {
        Event::fake();
        $chain = $this->seedPaymentChain(Booking::STATUS_PENDING_PAYMENT, 1000.00, now()->addMinutes(10));
        $chain[2]->update(['provider_transaction_id' => 'txn_1']);

        return $chain;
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
            'method'               => 'PROMPTPAY',
            'amount'               => $amount,
            'status'               => PaymentAttempt::STATUS_PENDING,
            'provider'             => PaymentAttempt::PROVIDER_PAYMOCK,
            'idempotency_key'      => 'pa-key-' . uniqid(),
        ]);

        return [$booking, $intent, $attempt];
    }
}
