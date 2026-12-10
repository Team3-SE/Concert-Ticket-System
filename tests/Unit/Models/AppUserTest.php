<?php

/**
 * AppUserTest
 * ทดสอบพฤติกรรมการแสดงชื่อ การตรวจสอบสิทธิ์ สถานะบัญชี และการเข้าสู่ระบบของ AppUser
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\AppUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AppUserTest extends TestCase
{
    /**
     * test_display_name_prefers_full_name()
     * UT-USER-001: displayName() คืนค่าชื่อ-นามสกุลเป็นอันดับแรก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_display_name_prefers_full_name(): void
    {
        $user = new AppUser([
            'first_name' => 'Ada',
            'last_name'  => 'Lovelace',
            'username'   => 'ada',
        ]);

        $this->assertSame('Ada Lovelace', $user->displayName());
    }

    /**
     * test_display_name_falls_back_to_username()
     * UT-USER-002: displayName() ใช้ username เมื่อไม่มีชื่อ-นามสกุล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_display_name_falls_back_to_username(): void
    {
        $user = new AppUser([
            'first_name' => '',
            'last_name'  => '',
            'username'   => 'gate-staff',
            'email'      => 'staff@example.test',
        ]);

        $this->assertSame('gate-staff', $user->displayName());
    }

    /**
     * test_display_name_falls_back_to_email()
     * UT-USER-007: displayName() ใช้ email เมื่อไม่มีทั้งชื่อ-นามสกุลและ username
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_display_name_falls_back_to_email(): void
    {
        $user = new AppUser([
            'first_name' => '',
            'last_name'  => '',
            'username'   => null,
            'email'      => 'staff@example.test',
        ]);

        $this->assertSame('staff@example.test', $user->displayName());
    }

    /**
     * test_banned_user_cannot_login()
     * UT-USER-003: บัญชีที่ถูกระงับไม่สามารถเข้าสู่ระบบได้แม้ว่ารหัสผ่านถูกต้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_banned_user_cannot_login(): void
    {
        Auth::logout();
        $user = new AppUser([
            'account_status' => AppUser::STATUS_BANNED,
            'password_hash'  => Hash::make('Secret123'),
        ]);
        $user->u_id = 10;

        $this->assertFalse($user->login('Secret123'));
        $this->assertFalse(Auth::check());
    }

    /**
     * test_login_verifies_salted_password_hash()
     * UT-USER-004: บัญชีที่ใช้งานได้เข้าสู่ระบบสำเร็จเมื่อรหัสผ่านตรงกับ hash
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_login_verifies_salted_password_hash(): void
    {
        Auth::logout();
        $hash = Hash::make('Pass1234');
        $user = new AppUser([
            'account_status' => AppUser::STATUS_ACTIVE,
            'password_hash'  => $hash,
        ]);
        $user->u_id = 11;

        $this->assertNotSame('Pass1234', $user->password_hash);
        $this->assertTrue($user->login('Pass1234'));
        $this->assertTrue(Auth::check());

        Auth::logout();
    }

    /**
     * test_login_rejects_wrong_password()
     * UT-USER-006: ปฏิเสธการเข้าสู่ระบบเมื่อรหัสผ่านไม่ถูกต้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_login_rejects_wrong_password(): void
    {
        Auth::logout();
        $user = new AppUser([
            'account_status' => AppUser::STATUS_ACTIVE,
            'password_hash'  => Hash::make('Pass1234'),
        ]);
        $user->u_id = 12;

        $this->assertFalse($user->login('WrongPass123'));
        $this->assertFalse(Auth::check());
    }

    /**
     * test_user_role_home_url_and_area_prefix()
     * UT-USER-005: homeUrl() และ areaPrefix() สำหรับ role USER
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_user_role_home_url_and_area_prefix(): void
    {
        $user = new AppUser(['role' => AppUser::ROLE_CUSTOMER]);

        $this->assertSame('/', $user->homeUrl());
        $this->assertNull($user->areaPrefix());
    }

    /**
     * test_organizer_role_home_url_and_area_prefix()
     * UT-USER-008: homeUrl() และ areaPrefix() สำหรับ role ORGANIZER
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_organizer_role_home_url_and_area_prefix(): void
    {
        $user = new AppUser(['role' => AppUser::ROLE_ORGANIZER]);

        $this->assertSame('/organizer/dashboard', $user->homeUrl());
        $this->assertSame('/organizer', $user->areaPrefix());
    }

    /**
     * test_staff_role_home_url_and_area_prefix()
     * UT-USER-009: homeUrl() และ areaPrefix() สำหรับ role STAFF
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_staff_role_home_url_and_area_prefix(): void
    {
        $user = new AppUser(['role' => AppUser::ROLE_STAFF]);

        $this->assertSame('/staff/check-in', $user->homeUrl());
        $this->assertSame('/staff', $user->areaPrefix());
    }

    /**
     * test_admin_role_home_url_and_area_prefix()
     * UT-USER-010: homeUrl() และ areaPrefix() สำหรับ role ADMIN
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_admin_role_home_url_and_area_prefix(): void
    {
        $user = new AppUser(['role' => AppUser::ROLE_ADMIN]);

        $this->assertSame('/admin/users', $user->homeUrl());
        $this->assertSame('/admin', $user->areaPrefix());
    }

    /**
     * test_is_active_returns_true_for_active_status()
     * UT-USER-011: isActive() คืน true เมื่อ account_status เป็น ACTIVE
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_active_returns_true_for_active_status(): void
    {
        $user = new AppUser(['account_status' => AppUser::STATUS_ACTIVE]);

        $this->assertTrue($user->isActive());
    }

    /**
     * test_is_active_returns_false_for_banned_status()
     * UT-USER-012: isActive() คืน false เมื่อ account_status เป็น BANNED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_active_returns_false_for_banned_status(): void
    {
        $user = new AppUser(['account_status' => AppUser::STATUS_BANNED]);

        $this->assertFalse($user->isActive());
    }

    /**
     * test_is_banned_and_is_suspended_return_true_for_banned_user()
     * UT-USER-013: isBanned() และ isSuspended() คืน true เมื่อถูกระงับ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_banned_and_is_suspended_return_true_for_banned_user(): void
    {
        $user = new AppUser(['account_status' => AppUser::STATUS_BANNED]);

        $this->assertTrue($user->isBanned());
        $this->assertTrue($user->isSuspended());
    }

    /**
     * test_is_banned_and_is_suspended_return_false_for_active_user()
     * UT-USER-014: isBanned() และ isSuspended() คืน false เมื่อบัญชีใช้งานได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_is_banned_and_is_suspended_return_false_for_active_user(): void
    {
        $user = new AppUser(['account_status' => AppUser::STATUS_ACTIVE]);

        $this->assertFalse($user->isBanned());
        $this->assertFalse($user->isSuspended());
    }

    /**
     * test_role_predicate_is_customer()
     * UT-USER-015: isCustomer() คืน true โดยไม่สนตัวพิมพ์เล็ก-ใหญ่
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_role_predicate_is_customer(): void
    {
        $user = new AppUser(['role' => 'user']);

        $this->assertTrue($user->isCustomer());
        $this->assertFalse($user->isOrganizer());
        $this->assertFalse($user->isStaff());
        $this->assertFalse($user->isAdmin());
    }

    /**
     * test_role_predicate_is_organizer()
     * UT-USER-016: isOrganizer() คืน true เฉพาะ role ORGANIZER
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_role_predicate_is_organizer(): void
    {
        $user = new AppUser(['role' => AppUser::ROLE_ORGANIZER]);

        $this->assertTrue($user->isOrganizer());
        $this->assertFalse($user->isCustomer());
        $this->assertFalse($user->isStaff());
        $this->assertFalse($user->isAdmin());
    }

    /**
     * test_role_predicate_is_staff()
     * UT-USER-017: isStaff() คืน true เฉพาะ role STAFF
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_role_predicate_is_staff(): void
    {
        $user = new AppUser(['role' => AppUser::ROLE_STAFF]);

        $this->assertTrue($user->isStaff());
        $this->assertFalse($user->isCustomer());
        $this->assertFalse($user->isOrganizer());
        $this->assertFalse($user->isAdmin());
    }

    /**
     * test_role_predicate_is_admin()
     * UT-USER-018: isAdmin() คืน true เฉพาะ role ADMIN
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_role_predicate_is_admin(): void
    {
        $user = new AppUser(['role' => AppUser::ROLE_ADMIN]);

        $this->assertTrue($user->isAdmin());
        $this->assertFalse($user->isCustomer());
        $this->assertFalse($user->isOrganizer());
        $this->assertFalse($user->isStaff());
    }

    /**
     * test_all_role_predicates_return_false_for_unknown_role()
     * UT-USER-019: เมธอดตรวจสอบ role คืน false ทั้งหมดเมื่อไม่ตรงกับ role ใด
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_all_role_predicates_return_false_for_unknown_role(): void
    {
        $user = new AppUser(['role' => 'GUEST']);

        $this->assertFalse($user->isCustomer());
        $this->assertFalse($user->isOrganizer());
        $this->assertFalse($user->isStaff());
        $this->assertFalse($user->isAdmin());
    }
}
