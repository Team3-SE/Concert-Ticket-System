<?php

/**
 * ReconcilePaymentsCommandTest
 * ทดสอบคำสั่ง payments:reconcile ในการข้ามเมื่อปิด PayMock และกรองรายการที่เข้าเกณฑ์
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Commands;

use App\Models\PaymentAttempt;
use App\Services\PaymockService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class ReconcilePaymentsCommandTest extends TestCase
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
     * test_reconcile_skips_when_paymock_disabled()
     * UT-PAY-008: ข้ามการทำงานทันทีเมื่อ PaymockService::enabled() คืน false
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_reconcile_skips_when_paymock_disabled(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now->copy()->subMinutes(5));

        PaymentAttempt::create([
            'pa_payment_intent_id'    => 1,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_PENDING,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => 'txn_disabled_1',
        ]);

        Carbon::setTestNow($now);

        $this->mock(PaymockService::class, function ($mock): void {
            $mock->shouldReceive('enabled')->once()->andReturn(false);
            $mock->shouldNotReceive('syncAttempt');
        });

        $this->artisan('payments:reconcile', ['--minutes' => 1])
            ->assertExitCode(Command::SUCCESS);
    }

    /**
     * test_reconcile_syncs_eligible_pending_attempts()
     * UT-PAY-021: เรียก syncAttempt() เฉพาะ attempt PENDING ของ PAYMOCK ที่เข้าช่วงอายุ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_reconcile_syncs_eligible_pending_attempts(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now->copy()->subMinutes(5));

        $eligible = PaymentAttempt::create([
            'pa_payment_intent_id'    => 1,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_PENDING,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => 'txn_eligible_1',
        ]);

        Carbon::setTestNow($now);

        $this->mock(PaymockService::class, function ($mock) use ($eligible): void {
            $mock->shouldReceive('enabled')->once()->andReturn(true);
            $mock->shouldReceive('syncAttempt')
                ->once()
                ->withArgs(fn (PaymentAttempt $attempt, string $source): bool => $attempt->pa_id === $eligible->pa_id && $source === 'reconcile')
                ->andReturn('completed');
        });

        $this->artisan('payments:reconcile', ['--minutes' => 1])
            ->assertExitCode(Command::SUCCESS);
    }

    /**
     * test_reconcile_ignores_ineligible_attempts()
     * UT-PAY-022: ไม่เรียก syncAttempt() กับรายการที่ขาด txn id, ไม่ใช่ PENDING หรืออยู่นอกช่วงเวลา
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_reconcile_ignores_ineligible_attempts(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);

        // ไม่มี provider_transaction_id
        Carbon::setTestNow($now->copy()->subMinutes(5));
        PaymentAttempt::create([
            'pa_payment_intent_id'    => 1,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_PENDING,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => null,
        ]);

        // สถานะไม่ใช่ PENDING
        PaymentAttempt::create([
            'pa_payment_intent_id'    => 2,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_COMPLETED,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => 'txn_done',
        ]);

        // อายุน้อยกว่า 1 นาที
        Carbon::setTestNow($now->copy()->subSeconds(30));
        PaymentAttempt::create([
            'pa_payment_intent_id'    => 3,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_PENDING,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => 'txn_too_new',
        ]);

        // เก่าเกิน 1 วัน
        Carbon::setTestNow($now->copy()->subDay()->subSecond());
        PaymentAttempt::create([
            'pa_payment_intent_id'    => 4,
            'attempt_number'          => 1,
            'method'                  => PaymentAttempt::METHOD_PROMPTPAY,
            'amount'                  => 1000,
            'status'                  => PaymentAttempt::STATUS_PENDING,
            'provider'                => PaymentAttempt::PROVIDER_PAYMOCK,
            'provider_transaction_id' => 'txn_too_old',
        ]);

        Carbon::setTestNow($now);

        $this->mock(PaymockService::class, function ($mock): void {
            $mock->shouldReceive('enabled')->once()->andReturn(true);
            $mock->shouldNotReceive('syncAttempt');
        });

        $this->artisan('payments:reconcile', ['--minutes' => 1])
            ->assertExitCode(Command::SUCCESS);
    }
}
