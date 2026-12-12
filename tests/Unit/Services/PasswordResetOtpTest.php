<?php

/**
 * PasswordResetOtpTest
 * ทดสอบการสร้าง ตรวจสอบ การนับครั้งผิด หมดอายุ และ cooldown ของบริการ PasswordResetOtp
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\AppUser;
use App\Notifications\PasswordResetCode;
use App\Services\PasswordResetOtp;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PasswordResetOtpTest extends TestCase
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
     * test_fifth_wrong_code_locks_and_forgets_otp()
     * UT-IAM-001: กรอกรหัสผิดครั้งที่ 5 คืน LOCKED และลบ OTP ออกจาก Cache
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_fifth_wrong_code_locks_and_forgets_otp(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 4, $now->copy()->addMinutes(10)->timestamp, $now->timestamp);

        $result = PasswordResetOtp::check($email, '999999');

        $this->assertSame(PasswordResetOtp::LOCKED, $result['status']);
        $this->assertSame(0, $result['left']);
        $this->assertSame(0, PasswordResetOtp::secondsLeft($email));
    }

    /**
     * test_correct_otp_is_single_use()
     * UT-IAM-002: รหัสที่ถูกต้องใช้ได้เพียงครั้งเดียวแล้วถูกลบทันที
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_correct_otp_is_single_use(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 0, $now->copy()->addMinutes(10)->timestamp, $now->timestamp, 77);

        $first = PasswordResetOtp::check($email, '123456');
        $second = PasswordResetOtp::check($email, '123456');

        $this->assertSame(PasswordResetOtp::OK, $first['status']);
        $this->assertSame(77, $first['user_id']);
        $this->assertSame(PasswordResetOtp::EXPIRED, $second['status']);
        $this->assertNull($second['user_id']);
    }

    /**
     * test_first_wrong_attempt_returns_invalid_with_four_left()
     * UT-IAM-008: กรอกผิดครั้งแรกคืน INVALID และเหลือโอกาส 4 ครั้ง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_first_wrong_attempt_returns_invalid_with_four_left(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 0, $now->copy()->addSeconds(600)->timestamp, $now->timestamp);

        $result = PasswordResetOtp::check($email, '000000');

        $this->assertSame(PasswordResetOtp::INVALID, $result['status']);
        $this->assertSame(4, $result['left']);
        $this->assertSame(1, Cache::get($this->cacheKey($email))['attempts']);
    }

    /**
     * test_second_wrong_code_returns_invalid_with_left_three()
     * UT-IAM-018: กรอกผิดครั้งที่ 2 คืน INVALID และเหลือโอกาส 3 ครั้ง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_second_wrong_code_returns_invalid_with_left_three(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 1, $now->copy()->addSeconds(600)->timestamp, $now->timestamp);

        $result = PasswordResetOtp::check($email, '000000');

        $this->assertSame(PasswordResetOtp::INVALID, $result['status']);
        $this->assertSame(3, $result['left']);
        $this->assertSame(2, Cache::get($this->cacheKey($email))['attempts']);
    }

    /**
     * test_fourth_wrong_attempt_leaves_one_attempt()
     * UT-IAM-009: กรอกผิดครั้งที่ 4 คืน INVALID และเหลือโอกาสอีก 1 ครั้ง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_fourth_wrong_attempt_leaves_one_attempt(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 3, $now->copy()->addSeconds(600)->timestamp, $now->timestamp);

        $result = PasswordResetOtp::check($email, '000000');

        $this->assertSame(PasswordResetOtp::INVALID, $result['status']);
        $this->assertSame(1, $result['left']);
        $this->assertSame(4, Cache::get($this->cacheKey($email))['attempts']);
    }

    /**
     * test_otp_is_valid_one_second_before_expiry()
     * UT-IAM-010: BVA รหัสยังใช้ได้ก่อนหมดอายุ 1 วินาที (expires_at = T + 1s)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_otp_is_valid_one_second_before_expiry(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 0, $now->copy()->addSecond()->timestamp, $now->timestamp, 55);

        $result = PasswordResetOtp::check($email, '123456');

        $this->assertSame(PasswordResetOtp::OK, $result['status']);
        $this->assertSame(55, $result['user_id']);
        $this->assertNull(Cache::get($this->cacheKey($email)));
    }

    /**
     * test_otp_expires_at_exact_expiry_timestamp()
     * UT-IAM-011: BVA รหัสหมดอายุพอดีเมื่อ expires_at == T
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_otp_expires_at_exact_expiry_timestamp(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 0, $now->timestamp, $now->copy()->subMinutes(10)->timestamp);

        $result = PasswordResetOtp::check($email, '123456');

        $this->assertSame(PasswordResetOtp::EXPIRED, $result['status']);
        $this->assertNull($result['user_id']);
        $this->assertNull(Cache::get($this->cacheKey($email)));
    }

    /**
     * test_expired_otp_is_removed()
     * UT-IAM-003: รหัสที่เลยเวลาหมดอายุแล้วคืน EXPIRED และถูกลบออกจาก Cache
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_expired_otp_is_removed(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 0, $now->copy()->subSecond()->timestamp, $now->copy()->subMinutes(11)->timestamp);

        $result = PasswordResetOtp::check($email, '123456');

        $this->assertSame(PasswordResetOtp::EXPIRED, $result['status']);
        $this->assertNull($result['user_id']);
        $this->assertSame(0, $result['left']);
        $this->assertNull(Cache::get($this->cacheKey($email)));
    }

    /**
     * test_countdowns_are_zero_without_otp()
     * UT-IAM-004: secondsLeft() คืน 0 เมื่อไม่มี OTP ใน Cache
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_countdowns_are_zero_without_otp(): void
    {
        $this->assertSame(0, PasswordResetOtp::secondsLeft('missing@example.test'));
    }

    /**
     * test_cooldown_left_returns_zero_when_missing()
     * UT-IAM-015: cooldownLeft() คืน 0 เมื่อไม่มี OTP ใน Cache
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_cooldown_left_returns_zero_when_missing(): void
    {
        $this->assertSame(0, PasswordResetOtp::cooldownLeft('missing@example.test'));
    }

    /**
     * test_seconds_left_clamps_at_zero_when_expired()
     * UT-IAM-005: secondsLeft() ไม่คืนค่าติดลบเมื่อ OTP หมดอายุแล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_seconds_left_clamps_at_zero_when_expired(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $email = 'user@example.test';
        $this->seedOtp($email, '123456', 0, $now->copy()->subSeconds(10)->timestamp, $now->copy()->subMinutes(11)->timestamp);

        $this->assertSame(0, PasswordResetOtp::secondsLeft($email));
    }

    /**
     * test_countdown_positive_boundaries_before_zero()
     * UT-IAM-012: BVA cooldownLeft() เหลือ 1 วินาทีเมื่อผ่านไป 59 วินาที
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_countdown_positive_boundaries_before_zero(): void
    {
        $base = Carbon::create(2026, 11, 1, 12, 0, 0);
        $email = 'user@example.test';
        Carbon::setTestNow($base);
        $this->seedOtp($email, '123456', 0, $base->copy()->addSeconds(600)->timestamp, $base->timestamp);

        Carbon::setTestNow($base->copy()->addSeconds(59));

        $this->assertSame(1, PasswordResetOtp::cooldownLeft($email));
    }

    /**
     * test_cooldown_is_zero_at_exact_60s()
     * UT-IAM-013: BVA cooldownLeft() เป็น 0 เมื่อครบ 60 วินาทีพอดี
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_cooldown_is_zero_at_exact_60s(): void
    {
        $base = Carbon::create(2026, 11, 1, 12, 0, 0);
        $email = 'user@example.test';
        Carbon::setTestNow($base);
        $this->seedOtp($email, '123456', 0, $base->copy()->addSeconds(600)->timestamp, $base->timestamp);

        Carbon::setTestNow($base->copy()->addSeconds(60));

        $this->assertSame(0, PasswordResetOtp::cooldownLeft($email));
    }

    /**
     * test_cooldown_left_clamps_to_zero_at_61s()
     * UT-IAM-017: BVA cooldownLeft() คืน 0 (clamp) เมื่อผ่านไป 61 วินาที
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_cooldown_left_clamps_to_zero_at_61s(): void
    {
        $base = Carbon::create(2026, 11, 1, 12, 0, 0);
        $email = 'user@example.test';
        Carbon::setTestNow($base);
        $this->seedOtp($email, '123456', 0, $base->copy()->addSeconds(600)->timestamp, $base->timestamp);

        Carbon::setTestNow($base->copy()->addSeconds(61));

        $this->assertSame(0, PasswordResetOtp::cooldownLeft($email));
    }

    /**
     * test_seconds_left_is_one_before_expiry()
     * UT-IAM-014: BVA secondsLeft() เหลือ 1 วินาทีเมื่อผ่านไป 599 วินาที
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_seconds_left_is_one_before_expiry(): void
    {
        $base = Carbon::create(2026, 11, 1, 12, 0, 0);
        $email = 'user@example.test';
        Carbon::setTestNow($base);
        $this->seedOtp($email, '123456', 0, $base->copy()->addSeconds(600)->timestamp, $base->timestamp);

        Carbon::setTestNow($base->copy()->addSeconds(599));

        $this->assertSame(1, PasswordResetOtp::secondsLeft($email));
    }

    /**
     * test_seconds_left_is_zero_at_exact_600s()
     * UT-IAM-016: BVA secondsLeft() คืน 0 เมื่อครบ 600 วินาทีพอดี
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_seconds_left_is_zero_at_exact_600s(): void
    {
        $base = Carbon::create(2026, 11, 1, 12, 0, 0);
        $email = 'user@example.test';
        Carbon::setTestNow($base);
        $this->seedOtp($email, '123456', 0, $base->copy()->addSeconds(600)->timestamp, $base->timestamp);

        Carbon::setTestNow($base->copy()->addSeconds(600));

        $this->assertSame(0, PasswordResetOtp::secondsLeft($email));
    }

    /**
     * test_send_hashes_code_and_sends_reference()
     * UT-IAM-006: send() เก็บรหัสแบบ hash สร้าง reference 6 ตัวอักษรที่ถูกต้อง และส่งอีเมลแจ้งเตือน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_send_hashes_code_and_sends_reference(): void
    {
        Notification::fake();

        $user = new AppUser([
            'email'      => 'reset@example.test',
            'first_name' => 'Somchai',
        ]);
        $user->u_id = 99;

        PasswordResetOtp::send($user);

        $cached = Cache::get($this->cacheKey('reset@example.test'));
        $this->assertIsArray($cached);
        $this->assertSame(0, $cached['attempts']);
        $this->assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{6}$/', $cached['reference']);

        Notification::assertSentOnDemand(
            PasswordResetCode::class,
            static function (PasswordResetCode $notification, array $channels, AnonymousNotifiable $notifiable) use ($cached): bool {
                $mailMessage = $notification->toMail($notifiable);
                $code = (string) ($mailMessage->viewData['code'] ?? '');
                $reference = (string) ($mailMessage->viewData['reference'] ?? '');

                return $notifiable->routeNotificationFor('mail') === 'reset@example.test'
                    && $reference === $cached['reference']
                    && Hash::check($code, $cached['hash'])
                    && $code !== $cached['hash'];
            }
        );
    }

    /**
     * test_send_cleans_otp_when_notification_fails()
     * UT-IAM-007: เมื่อส่งอีเมลไม่สำเร็จ send() ลบ OTP ใน Cache แล้วโยน exception ต่อ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_send_cleans_otp_when_notification_fails(): void
    {
        $dispatcher = Mockery::mock(Dispatcher::class);
        $dispatcher->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('SMTP error'));
        $this->app->instance(Dispatcher::class, $dispatcher);
        Notification::swap($dispatcher);

        $user = new AppUser([
            'email'      => 'fail@example.test',
            'first_name' => 'Fail',
        ]);
        $user->u_id = 100;

        try {
            PasswordResetOtp::send($user);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('SMTP error', $exception->getMessage());
            $this->assertSame(0, PasswordResetOtp::secondsLeft('fail@example.test'));
        }
    }

    /**
     * test_reference_returns_cached_reference_case_insensitively()
     * UT-IAM-019: reference() ค้นหาแบบไม่สนตัวพิมพ์เล็ก-ใหญ่และช่องว่างหัวท้าย
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_reference_returns_cached_reference_case_insensitively(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $this->seedOtp('user@example.test', '123456', 0, $now->copy()->addMinutes(10)->timestamp, $now->timestamp, 1, 'AB12CD');

        $this->assertSame('AB12CD', PasswordResetOtp::reference(' USER@EXAMPLE.TEST '));
    }

    /**
     * test_reference_returns_null_when_missing()
     * UT-IAM-020: reference() คืน null เมื่อไม่มี OTP ใน Cache
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_reference_returns_null_when_missing(): void
    {
        $this->assertNull(PasswordResetOtp::reference('missing@example.test'));
    }

    /**
     * test_forget_removes_cached_otp()
     * UT-IAM-021: forget() ลบ OTP ออกจาก Cache ทั้ง reference() และ secondsLeft()
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_forget_removes_cached_otp(): void
    {
        Notification::fake();

        $user = new AppUser([
            'email'      => 'forget@example.test',
            'first_name' => 'Forget',
        ]);
        $user->u_id = 101;

        PasswordResetOtp::send($user);
        PasswordResetOtp::forget($user->email);

        $this->assertNull(PasswordResetOtp::reference($user->email));
        $this->assertSame(0, PasswordResetOtp::secondsLeft($user->email));
    }

    /**
     * cacheKey($email)
     * คำนวณ cache key แบบเดียวกับ PasswordResetOtp::key()
     *
     * @param string $email อีเมล
     * @return string คีย์ใน Cache
     */
    private function cacheKey(string $email): string
    {
        return 'password_otp:' . sha1(mb_strtolower(trim($email)));
    }

    /**
     * seedOtp($email, $code, $attempts, $expiresAt, $sentAt, $userId, $reference)
     * ใส่ข้อมูล OTP จำลองลงใน Cache โดยตรงสำหรับทดสอบเงื่อนไขเวลาและจำนวนครั้ง
     *
     * @param string $email อีเมล
     * @param string $code รหัส 6 หลัก
     * @param int $attempts จำนวนครั้งที่กรอกผิด
     * @param int $expiresAt Unix timestamp วันหมดอายุ
     * @param int $sentAt Unix timestamp เวลาที่ส่ง
     * @param int $userId รหัสผู้ใช้
     * @param string $reference รหัสอ้างอิง
     * @return void ไม่มีค่าส่งกลับ
     */
    private function seedOtp(
        string $email,
        string $code,
        int $attempts,
        int $expiresAt,
        int $sentAt,
        int $userId = 1,
        string $reference = 'REF123'
    ): void {
        Cache::put($this->cacheKey($email), [
            'user_id'    => $userId,
            'hash'       => Hash::make($code),
            'reference'  => $reference,
            'attempts'   => $attempts,
            'sent_at'    => $sentAt,
            'expires_at' => $expiresAt,
        ], now()->addHour());
    }
}
