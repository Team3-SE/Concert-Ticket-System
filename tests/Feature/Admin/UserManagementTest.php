<?php

/**
 * UserManagementTest
 * ทดสอบระบบ Backend หน้าจัดการผู้ใช้ของ Admin (สิทธิ์การเข้าถึง ค้นหา กรอง แบ่งหน้า ระงับ/ปลดระงับ และ middleware)
 * Author : 67160282 คมชาญ ปุเรตัง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

namespace Tests\Feature\Admin;

use App\Models\AppUser;
use App\Models\Organization;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    /**
     * setUp()
     * สร้างตารางขั้นต่ำใน SQLite memory สำหรับทดสอบหน้าจัดการผู้ใช้และ audit_log
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        Schema::create('organization', function (Blueprint $table): void {
            $table->increments('org_id');
            $table->string('name');
        });

        Schema::create('app_user', function (Blueprint $table): void {
            $table->increments('u_id');
            $table->string('email')->nullable();
            $table->string('password_hash')->nullable();
            $table->string('role');
            $table->tinyInteger('account_status')->default(AppUser::STATUS_ACTIVE);
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('username')->nullable();
            $table->integer('u_created_by_app_user_id')->nullable();
            $table->integer('u_organization_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('audit_log', function (Blueprint $table): void {
            $table->increments('al_id');
            $table->integer('al_user_id')->nullable();
            $table->string('type');
            $table->dateTime('created_at');
            $table->string('ip_address')->nullable();
            $table->text('metadata_details')->nullable();
        });

        $this->withoutVite();
    }

    /**
     * test_admin_can_access_users_index_and_organizer_is_blocked()
     * ตรวจว่า Admin เข้าหน้าจัดการผู้ใช้ได้พร้อมข้อมูลตาราง ส่วน Organizer ถูกกันสิทธิ์
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_admin_can_access_users_index_and_organizer_is_blocked(): void
    {
        $admin = $this->createUser(['role' => AppUser::ROLE_ADMIN, 'email' => 'admin@example.test']);
        $organizer = $this->createUser(['role' => AppUser::ROLE_ORGANIZER, 'email' => 'org@example.test']);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertViewHasAll(['users', 'roleOptions', 'filters']);

        $this->actingAs($organizer)
            ->get(route('admin.users.index'))
            ->assertRedirect(route('organizer.dashboard', [], false));

        $this->actingAs($organizer)
            ->getJson(route('admin.users.index'))
            ->assertForbidden();
    }

    /**
     * test_user_model_role_and_contact_labels()
     * ตรวจการแสดงชื่อบทบาทและลำดับข้อมูลติดต่อของ AppUser (รวมกรณี Staff ไม่มีอีเมล)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_user_model_role_and_contact_labels(): void
    {
        $customer = $this->createUser([
            'role'  => AppUser::ROLE_CUSTOMER,
            'email' => 'cust@example.test',
            'phone' => '0812345678',
        ]);
        $staffWithoutEmail = $this->createUser([
            'role'     => AppUser::ROLE_STAFF,
            'email'    => null,
            'phone'    => null,
            'username' => 'staff_gate_01',
        ]);
        $organizerWithPhoneOnly = $this->createUser([
            'role'     => AppUser::ROLE_ORGANIZER,
            'email'    => null,
            'phone'    => '0899999999',
            'username' => 'org_user',
        ]);

        $this->assertSame('Customer', $customer->roleLabel());
        $this->assertSame('cust@example.test', $customer->contactLabel());

        $this->assertSame('Staff', $staffWithoutEmail->roleLabel());
        $this->assertSame('staff_gate_01', $staffWithoutEmail->contactLabel());

        $this->assertSame('Organizer', $organizerWithPhoneOnly->roleLabel());
        $this->assertSame('0899999999', $organizerWithPhoneOnly->contactLabel());
    }

    /**
     * test_search_role_filter_and_pagination_preserve_query_string()
     * ตรวจการค้นหาชื่อเต็ม อีเมล ชื่อองค์กร การกรองบทบาท และการแบ่งหน้าละ 10 รายการ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_search_role_filter_and_pagination_preserve_query_string(): void
    {
        $admin = $this->createUser(['role' => AppUser::ROLE_ADMIN, 'email' => 'admin@example.test']);
        $organization = Organization::query()->create(['name' => 'Burapha Live Music']);

        $targetOrganizer = $this->createUser([
            'role'              => AppUser::ROLE_ORGANIZER,
            'first_name'        => 'Somchai',
            'last_name'         => 'Jaidee',
            'email'             => 'somchai@music.test',
            'u_organization_id' => $organization->getKey(),
        ]);

        for ($index = 1; $index <= 12; $index++) {
            $this->createUser([
                'role'       => AppUser::ROLE_CUSTOMER,
                'first_name' => 'Customer' . $index,
                'last_name'  => 'Tester',
                'email'      => 'customer' . $index . '@example.test',
                'created_at' => now()->subMinutes($index),
            ]);
        }

        // ค้นหาด้วยชื่อเต็ม
        $fullNameResponse = $this->actingAs($admin)
            ->get(route('admin.users.index', ['q' => 'Somchai Jaidee']))
            ->assertOk();
        $fullNameUsers = $fullNameResponse->viewData('users');
        $this->assertSame(1, $fullNameUsers->total());
        $this->assertSame($targetOrganizer->getKey(), $fullNameUsers->first()->getKey());

        // ค้นหาด้วยชื่อองค์กร + กรองบทบาท Organizer
        $orgResponse = $this->actingAs($admin)
            ->get(route('admin.users.index', ['q' => 'Burapha Live', 'role' => 'organizer']))
            ->assertOk();
        $orgUsers = $orgResponse->viewData('users');
        $this->assertSame(1, $orgUsers->total());

        // กรองบทบาท Customer พร้อมตรวจการแบ่งหน้า 10 รายการและเก็บ query string
        $pageResponse = $this->actingAs($admin)
            ->get(route('admin.users.index', ['role' => 'customer', 'page' => 2]))
            ->assertOk();
        $pageUsers = $pageResponse->viewData('users');
        $this->assertSame(12, $pageUsers->total());
        $this->assertCount(2, $pageUsers->items());
        $this->assertStringContainsString('role=customer', (string) $pageUsers->previousPageUrl());
    }

    /**
     * test_admin_can_suspend_and_activate_user_with_audit_log()
     * ตรวจการระงับและปลดระงับบัญชีลูกค้า พร้อมตรวจ JSON response และแถวใน audit_log
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_admin_can_suspend_and_activate_user_with_audit_log(): void
    {
        $admin = $this->createUser(['role' => AppUser::ROLE_ADMIN, 'email' => 'admin@example.test']);
        $customer = $this->createUser([
            'role'       => AppUser::ROLE_CUSTOMER,
            'first_name' => 'Narin',
            'last_name'  => 'Srisuk',
            'email'      => 'narin@example.test',
        ]);

        // ระงับบัญชี
        $this->actingAs($admin)
            ->patchJson(route('admin.users.status.update', $customer->getKey()), [
                'status' => 'banned',
                'reason' => '  ตรวจสอบพบการใช้บอท  ',
            ])
            ->assertOk()
            ->assertJson([
                'ok'          => true,
                'name'        => 'Narin Srisuk',
                'status'      => 'banned',
                'statusLabel' => 'ถูกระงับ',
                'reason'      => 'ตรวจสอบพบการใช้บอท',
            ]);

        $this->assertDatabaseHas('app_user', [
            'u_id'           => $customer->getKey(),
            'account_status' => AppUser::STATUS_BANNED,
        ]);

        // ปลดระงับบัญชี
        $this->actingAs($admin)
            ->patchJson(route('admin.users.status.update', $customer->getKey()), [
                'status' => 'active',
                'reason' => 'ตรวจสอบแล้วไม่พบการกระทำผิด',
            ])
            ->assertOk()
            ->assertJson([
                'ok'          => true,
                'name'        => 'Narin Srisuk',
                'status'      => 'active',
                'statusLabel' => 'ปกติ',
                'reason'      => 'ตรวจสอบแล้วไม่พบการกระทำผิด',
            ]);

        $this->assertDatabaseHas('app_user', [
            'u_id'           => $customer->getKey(),
            'account_status' => AppUser::STATUS_ACTIVE,
        ]);

        $logs = DB::table('audit_log')->orderBy('al_id')->get();
        $this->assertCount(2, $logs);

        $suspendMeta = json_decode((string) $logs[0]->metadata_details, true);
        $this->assertSame('UserManagement', $logs[0]->type);
        $this->assertSame('account_suspended', $suspendMeta['action']);
        $this->assertSame($customer->getKey(), $suspendMeta['target_user_id']);
        $this->assertSame('ตรวจสอบพบการใช้บอท', $suspendMeta['reason']);

        $activateMeta = json_decode((string) $logs[1]->metadata_details, true);
        $this->assertSame('UserManagement', $logs[1]->type);
        $this->assertSame('account_activated', $activateMeta['action']);
        $this->assertSame('ตรวจสอบแล้วไม่พบการกระทำผิด', $activateMeta['reason']);
    }

    /**
     * test_status_update_validation_and_business_rules()
     * ตรวจการปฏิเสธเมื่อไม่กรอกเหตุผล เป้าหมายเป็น Admin/ตัวเอง สถานะซ้ำ และไม่พบผู้ใช้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_update_validation_and_business_rules(): void
    {
        $admin = $this->createUser(['role' => AppUser::ROLE_ADMIN, 'email' => 'admin1@example.test']);
        $otherAdmin = $this->createUser(['role' => AppUser::ROLE_ADMIN, 'email' => 'admin2@example.test']);
        $activeCustomer = $this->createUser(['role' => AppUser::ROLE_CUSTOMER, 'email' => 'active@example.test']);
        $bannedCustomer = $this->createUser([
            'role'           => AppUser::ROLE_CUSTOMER,
            'email'          => 'banned@example.test',
            'account_status' => AppUser::STATUS_BANNED,
        ]);

        // ไม่กรอกเหตุผล (ช่องว่างล้วน)
        $this->actingAs($admin)
            ->patchJson(route('admin.users.status.update', $activeCustomer->getKey()), [
                'status' => 'banned',
                'reason' => '   ',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        // ห้ามระงับ Admin อื่น
        $this->actingAs($admin)
            ->patchJson(route('admin.users.status.update', $otherAdmin->getKey()), [
                'status' => 'banned',
                'reason' => 'ทดสอบยิงตรงไปที่ Admin',
            ])
            ->assertUnprocessable();

        // ห้ามระงับตัวเอง
        $this->actingAs($admin)
            ->patchJson(route('admin.users.status.update', $admin->getKey()), [
                'status' => 'banned',
                'reason' => 'ทดสอบยิงตรงไปที่ตัวเอง',
            ])
            ->assertUnprocessable();

        // ระงับบัญชีที่ถูกระงับอยู่แล้ว
        $this->actingAs($admin)
            ->patchJson(route('admin.users.status.update', $bannedCustomer->getKey()), [
                'status' => 'banned',
                'reason' => 'ซ้ำ',
            ])
            ->assertUnprocessable();

        // ปลดระงับบัญชีที่ใช้งานได้อยู่แล้ว
        $this->actingAs($admin)
            ->patchJson(route('admin.users.status.update', $activeCustomer->getKey()), [
                'status' => 'active',
                'reason' => 'ซ้ำ',
            ])
            ->assertUnprocessable();

        // ไม่พบผู้ใช้เป้าหมาย
        $this->actingAs($admin)
            ->patchJson(route('admin.users.status.update', 999999), [
                'status' => 'banned',
                'reason' => 'ไม่มีผู้ใช้นี้',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('audit_log', 0);
    }

    /**
     * test_banned_user_is_logged_out_immediately_by_middleware()
     * ตรวจว่าผู้ใช้ที่ถูกระงับจะถูกบังคับออกจากระบบทันทีใน request ถัดไป
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_banned_user_is_logged_out_immediately_by_middleware(): void
    {
        $bannedCustomer = $this->createUser([
            'role'           => AppUser::ROLE_CUSTOMER,
            'email'          => 'kicked@example.test',
            'account_status' => AppUser::STATUS_BANNED,
        ]);

        $this->actingAs($bannedCustomer)
            ->get(route('admin.users.index'))
            ->assertRedirect('/')
            ->assertSessionHasErrors(['auth']);

        $this->assertGuest();

        $this->actingAs($bannedCustomer)
            ->getJson(route('admin.users.index'))
            ->assertForbidden()
            ->assertJsonPath('message', 'บัญชีนี้ถูกระงับการใช้งาน');
    }

    /**
     * test_mock_users_page_still_works()
     * ตรวจว่าหน้า mock เชิญบัญชียังทำงานได้ตามปกติไม่ถูกกระทบ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_mock_users_page_still_works(): void
    {
        $admin = $this->createUser(['role' => AppUser::ROLE_ADMIN, 'email' => 'admin@example.test']);
        Organization::query()->create(['name' => 'Demo Org']);

        $this->actingAs($admin)
            ->get(route('admin.mock.users.index'))
            ->assertOk()
            ->assertViewHas('organizations');
    }

    /**
     * createUser($attributes)
     * สร้างข้อมูลผู้ใช้จำลองในตาราง app_user สำหรับใช้ใน test case
     *
     * @param array<string, mixed> $attributes ค่าคอลัมน์ที่ต้องการกำหนดเพิ่มเติม
     * @return AppUser ผู้ใช้ที่สร้างขึ้น
     */
    private function createUser(array $attributes = []): AppUser
    {
        return AppUser::query()->create(array_merge([
            'email'          => 'user@example.test',
            'role'           => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_ACTIVE,
            'first_name'     => 'Test',
            'last_name'      => 'User',
            'created_at'     => now(),
        ], $attributes));
    }
}
