<?php

/**
 * PendingAccountInvitationTest
 * ทดสอบการจัดเก็บ เปิดใช้งานแทนที่ token เดิม ส่งอีเมล และหมดอายุของ PendingAccountInvitation
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\AppUser;
use App\Notifications\AccountPasswordSetup;
use App\Services\PendingAccountInvitation;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PendingAccountInvitationTest extends TestCase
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
     * test_stored_invitation_requires_activation()
     * UT-ACCT-001: find() คืน null หากยังไม่ได้เรียก activate() ผูกดัชนีอีเมล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_stored_invitation_requires_activation(): void
    {
        $token = PendingAccountInvitation::store([
            'email' => 'org@example.test',
            'role'  => AppUser::ROLE_ORGANIZER,
        ]);

        $this->assertNull(PendingAccountInvitation::find($token));
    }

    /**
     * test_activation_indexes_invitation_by_normalized_email()
     * UT-ACCT-002: activate() ผูก token กับอีเมลที่ normalize แล้วและค้นพบได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_activation_indexes_invitation_by_normalized_email(): void
    {
        $data = [
            'email' => 'org@example.test',
            'role'  => AppUser::ROLE_ORGANIZER,
        ];
        $token = PendingAccountInvitation::store($data);
        PendingAccountInvitation::activate($token, $data['email']);

        $this->assertSame($data, PendingAccountInvitation::find($token));
        $this->assertSame($token, PendingAccountInvitation::tokenForEmail(' ORG@EXAMPLE.TEST '));
    }

    /**
     * test_activation_replaces_previous_token()
     * UT-ACCT-003: activate() token ใหม่จะยกเลิก token เดิมของอีเมลเดียวกัน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_activation_replaces_previous_token(): void
    {
        $email = 'org@example.test';
        $tokenA = PendingAccountInvitation::store(['email' => $email, 'role' => AppUser::ROLE_ORGANIZER]);
        PendingAccountInvitation::activate($tokenA, $email);

        $tokenB = PendingAccountInvitation::store(['email' => $email, 'role' => AppUser::ROLE_ORGANIZER, 'version' => 2]);
        PendingAccountInvitation::activate($tokenB, $email);

        $this->assertNull(PendingAccountInvitation::find($tokenA));
        $this->assertSame(2, PendingAccountInvitation::find($tokenB)['version']);
    }

    /**
     * test_forget_stale_token_preserves_new_email_index()
     * UT-ACCT-004: forget() token เก่าต้องไม่ลบดัชนีอีเมลที่ชี้ไปยัง token ใหม่
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_forget_stale_token_preserves_new_email_index(): void
    {
        $email = 'org@example.test';
        $oldToken = PendingAccountInvitation::store(['email' => $email, 'role' => AppUser::ROLE_ORGANIZER]);
        PendingAccountInvitation::activate($oldToken, $email);

        $newToken = PendingAccountInvitation::store(['email' => $email, 'role' => AppUser::ROLE_ORGANIZER]);
        PendingAccountInvitation::activate($newToken, $email);

        PendingAccountInvitation::forget($oldToken, ' ORG@EXAMPLE.TEST ');

        $this->assertSame($newToken, PendingAccountInvitation::tokenForEmail($email));
        $this->assertIsArray(PendingAccountInvitation::find($newToken));
    }

    /**
     * test_send_notifies_with_setup_url_ttl_and_role()
     * UT-ACCT-005: send() ส่ง AccountPasswordSetup พร้อมลิงก์ตั้งรหัสผ่าน TTL 60 นาทีและ role
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_send_notifies_with_setup_url_ttl_and_role(): void
    {
        Notification::fake();

        $token = 'invite-token-xyz';
        $data = [
            'email' => 'organizer@example.test',
            'role'  => AppUser::ROLE_ORGANIZER,
        ];

        PendingAccountInvitation::send($token, $data);

        Notification::assertSentOnDemand(
            AccountPasswordSetup::class,
            static function (AccountPasswordSetup $notification, array $channels, AnonymousNotifiable $notifiable) use ($token): bool {
                $mailMessage = $notification->toMail($notifiable);
                $setupUrl = (string) ($mailMessage->viewData['url'] ?? '');
                $ttl = $mailMessage->viewData['ttl'] ?? null;
                $roleLabel = $mailMessage->viewData['roleLabel'] ?? null;

                return $notifiable->routeNotificationFor('mail') === 'organizer@example.test'
                    && str_contains($setupUrl, $token)
                    && $ttl === PendingAccountInvitation::TTL_MINUTES
                    && $roleLabel === 'Organizer';
            }
        );
    }

    /**
     * test_invitation_ttl_boundaries()
     * UT-ACCT-006: BVA คำเชิญยังคงใช้ได้ก่อนหมดอายุที่ T + 3599s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_invitation_ttl_boundaries(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $data = ['email' => 'org@example.test', 'role' => AppUser::ROLE_ORGANIZER];
        $token = PendingAccountInvitation::store($data);
        PendingAccountInvitation::activate($token, $data['email']);

        Carbon::setTestNow($now->copy()->addSeconds(3599));

        $this->assertSame($data, PendingAccountInvitation::find($token));
    }

    /**
     * test_invitation_expires_at_exact_3600s()
     * UT-ACCT-008: BVA คำเชิญหมดอายุพอดีที่ T + 3600s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_invitation_expires_at_exact_3600s(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $data = ['email' => 'org@example.test', 'role' => AppUser::ROLE_ORGANIZER];
        $token = PendingAccountInvitation::store($data);
        PendingAccountInvitation::activate($token, $data['email']);

        Carbon::setTestNow($now->copy()->addSeconds(3600));

        $this->assertNull(PendingAccountInvitation::find($token));
    }

    /**
     * test_invitation_expires_after_60_minutes()
     * UT-ACCT-007: BVA คำเชิญหมดอายุหลังผ่านไป 3601s
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_invitation_expires_after_60_minutes(): void
    {
        $now = Carbon::create(2026, 11, 1, 12, 0, 0);
        Carbon::setTestNow($now);

        $data = ['email' => 'org@example.test', 'role' => AppUser::ROLE_ORGANIZER];
        $token = PendingAccountInvitation::store($data);
        PendingAccountInvitation::activate($token, $data['email']);

        Carbon::setTestNow($now->copy()->addSeconds(3601));

        $this->assertNull(PendingAccountInvitation::find($token));
    }

    /**
     * test_token_for_email_returns_active_token()
     * UT-ACCT-009: tokenForEmail() คืน token เมื่อผ่าน activate() แล้วโดย normalize อีเมล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_token_for_email_returns_active_token(): void
    {
        $token = PendingAccountInvitation::store(['email' => 'org@example.test', 'role' => AppUser::ROLE_ORGANIZER]);
        PendingAccountInvitation::activate($token, 'org@example.test');

        $this->assertSame($token, PendingAccountInvitation::tokenForEmail(' ORG@EXAMPLE.TEST '));
    }

    /**
     * test_token_for_email_returns_null_before_activation()
     * UT-ACCT-010: tokenForEmail() คืน null เมื่อยังไม่เรียก activate()
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_token_for_email_returns_null_before_activation(): void
    {
        PendingAccountInvitation::store(['email' => 'org@example.test', 'role' => AppUser::ROLE_ORGANIZER]);

        $this->assertNull(PendingAccountInvitation::tokenForEmail('org@example.test'));
    }
}
