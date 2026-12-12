<?php

/**
 * PendingRegistrationTest
 * ทดสอบการจัดเก็บ ค้นหา ส่งอีเมลยืนยัน และการหมดอายุ TTL ของ PendingRegistration
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Notifications\RegistrationVerification;
use App\Services\PendingRegistration;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PendingRegistrationTest extends TestCase
{
    /**
     * setUp()
     * ล้าง Cache ก่อนทดสอบแต่ละเคส
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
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
     * test_email_lookup_normalizes_case_and_whitespace()
     * UT-REG-001: ตัดช่องว่างและปรับอีเมลเป็นตัวพิมพ์เล็กก่อนตรวจและดึงข้อมูล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_email_lookup_normalizes_case_and_whitespace(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 1, 12, 0, 0));

        $token = PendingRegistration::store([
            'email'      => ' User@Example.test ',
            'first_name' => 'Ada',
        ]);

        $this->assertTrue(PendingRegistration::hasEmail('user@example.test'));
        $this->assertSame(' User@Example.test ', PendingRegistration::find($token)['email']);
    }

    /**
     * test_missing_token_returns_null()
     * UT-REG-002: find() คืน null เมื่อไม่พบ token
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_missing_token_returns_null(): void
    {
        $this->assertNull(PendingRegistration::find('missing-token'));
    }

    /**
     * test_forget_removes_token_and_email_index()
     * UT-REG-003: forget() ลบทั้งข้อมูล token และดัชนีอีเมล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_forget_removes_token_and_email_index(): void
    {
        $email = 'user@example.test';
        $token = PendingRegistration::store(['email' => $email]);

        PendingRegistration::forget($token, $email);

        $this->assertNull(PendingRegistration::find($token));
        $this->assertNull(PendingRegistration::tokenForEmail($email));
        $this->assertFalse(PendingRegistration::hasEmail($email));
    }

    /**
     * test_send_stores_payload_and_notifies_with_signed_url()
     * UT-REG-004: send() บันทึกข้อมูลและส่งเมล RegistrationVerification พร้อม signed URL ที่มี token
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_send_stores_payload_and_notifies_with_signed_url(): void
    {
        Notification::fake();

        $token = 'reg-token-123';
        $data = [
            'email'      => 'ada@example.test',
            'first_name' => 'Ada',
        ];

        PendingRegistration::send($token, $data);

        $this->assertSame($data, PendingRegistration::find($token));
        $this->assertTrue(PendingRegistration::hasEmail('ada@example.test'));

        Notification::assertSentOnDemand(
            RegistrationVerification::class,
            static function (RegistrationVerification $notification, array $channels, AnonymousNotifiable $notifiable) use ($token): bool {
                $mailTarget = $notifiable->routeNotificationFor('mail');
                $mailMessage = $notification->toMail($notifiable);
                $verifyUrl = (string) ($mailMessage->viewData['url'] ?? '');

                return $mailTarget === 'ada@example.test'
                    && str_contains($verifyUrl, $token)
                    && str_contains($verifyUrl, 'signature=');
            }
        );
    }

    /**
     * test_pending_registration_remains_valid_at_59m59s()
     * UT-REG-006: BVA ข้อมูลยังคงใช้งานได้ก่อนครบ TTL ที่ T + 3599s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_pending_registration_remains_valid_at_59m59s(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'ttl@example.test';
        $token = PendingRegistration::store(['email' => $email]);

        Carbon::setTestNow($now->copy()->addSeconds(3599));

        $this->assertIsArray(PendingRegistration::find($token));
        $this->assertTrue(PendingRegistration::hasEmail($email));
    }

    /**
     * test_pending_registration_expires_at_exact_3600s()
     * UT-REG-007: BVA ข้อมูลหมดอายุพอดีที่ T + 3600s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_pending_registration_expires_at_exact_3600s(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'ttl@example.test';
        $token = PendingRegistration::store(['email' => $email]);

        Carbon::setTestNow($now->copy()->addSeconds(3600));

        $this->assertNull(PendingRegistration::find($token));
        $this->assertFalse(PendingRegistration::hasEmail($email));
    }

    /**
     * test_pending_registration_expires_at_3601s()
     * UT-REG-005: BVA ข้อมูลหมดอายุหลังครบ TTL ที่ T + 3601s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_pending_registration_expires_at_3601s(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'ttl@example.test';
        $token = PendingRegistration::store(['email' => $email]);

        Carbon::setTestNow($now->copy()->addSeconds(3601));

        $this->assertNull(PendingRegistration::find($token));
        $this->assertFalse(PendingRegistration::hasEmail($email));
    }

    /**
     * test_token_for_email_normalizes_input()
     * UT-REG-008: tokenForEmail() คืน token โดยไม่สนใจตัวพิมพ์และช่องว่าง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_token_for_email_normalizes_input(): void
    {
        $token = PendingRegistration::store(['email' => 'user@example.test']);

        $this->assertSame($token, PendingRegistration::tokenForEmail(' User@Example.test '));
    }

    /**
     * test_token_for_email_returns_null_when_missing()
     * UT-REG-009: tokenForEmail() คืน null เมื่อไม่มีข้อมูลใน Cache
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_token_for_email_returns_null_when_missing(): void
    {
        $this->assertNull(PendingRegistration::tokenForEmail('unknown@example.test'));
    }
}
