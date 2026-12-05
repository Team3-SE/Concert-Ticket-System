<?php

/**
 * Updated : 04/12/2569 67160434 จิตฏิยากร โสภา
 */

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AppUser;
use App\Models\SystemAnomaly;
use Database\Seeders\SystemAnomalySeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnomalyReportTest extends TestCase
{
    /**
     * สร้าง schema ขั้นต่ำจากคอลัมน์จริงสำหรับทดสอบระบบ anomaly เดิม
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        Schema::create('app_user', function (Blueprint $table): void {
            $table->increments('u_id');
            $table->string('email')->nullable();
            $table->string('password_hash')->nullable();
            $table->string('role');
            $table->tinyInteger('account_status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('audit_log', function (Blueprint $table): void {
            $table->increments('al_id');
            $table->integer('al_user_id');
            $table->string('type');
            $table->dateTime('created_at');
            $table->string('ip_address')->nullable();
            $table->text('metadata_details')->nullable();
        });

        Schema::create('booking', function (Blueprint $table): void {
            $table->increments('b_id');
            $table->integer('b_user_id');
            $table->string('booking_code');
            $table->string('order_code_reserved')->nullable();
        });

        Schema::create('system_anomaly', function (Blueprint $table): void {
            $table->increments('sa_id');
            $table->integer('sa_booking_id');
            $table->integer('sa_managed_by_admin_id')->nullable();
            $table->integer('sa_caused_by_user_id')->nullable();
            $table->string('type');
            $table->text('message')->nullable();
            $table->string('status');
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('acked_at')->nullable();
            $table->text('resolve_reason')->nullable();
            $table->string('anomaly_code')->unique();
            $table->dateTime('detected_at');
        });

        Schema::create('anomaly_attachment', function (Blueprint $table): void {
            $table->increments('aa_id');
            $table->integer('aa_anomaly_id');
            $table->string('file_path');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        $this->withoutVite();
    }

    /**
     * ตรวจการแสดงรายละเอียด รับทราบ แนบหลักฐานตอนแก้ไข และระงับบัญชีพร้อมเหตุผล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_admin_can_review_and_manage_system_anomaly(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createCustomer();
        $bookingId = $this->createBooking($user);
        $report = $this->createAnomaly($user, $bookingId);

        $this->actingAs($admin)
            ->get(route('admin.incidents.index'))
            ->assertOk()
            ->assertSee('รายการความผิดปกติ')
            ->assertSee('ERR-C000024-000012')
            ->assertSee('30/07/2569 10:05:12');

        $this->actingAs($admin)
            ->getJson(route('admin.incidents.show', $report))
            ->assertOk()
            ->assertJsonPath('status', 'unresolved')
            ->assertJsonPath('booking_code', 'BKG-C000024-000042')
            ->assertJsonPath('user_email', 'customer@example.test');

        $this->actingAs($admin)
            ->postJson(route('admin.incidents.acknowledge', $report))
            ->assertOk()
            ->assertJsonPath('report.status', 'investigating');

        $this->assertDatabaseHas('system_anomaly', [
            'sa_id' => $report->getKey(),
            'status' => SystemAnomaly::STATUS_INVESTIGATED,
            'sa_managed_by_admin_id' => $admin->getKey(),
        ]);
        $this->assertNotNull(DB::table('system_anomaly')->where('sa_id', $report->getKey())->value('acked_at'));

        Storage::fake('public');
        $resolveResponse = $this->actingAs($admin)
            ->post(route('admin.incidents.resolve', $report), [
                'resolution_note' => 'ตรวจสอบและแก้ไขเรียบร้อย',
                'evidence' => UploadedFile::fake()->image('evidence-screenshot.png')->size(240),
            ], ['Accept' => 'application/json']);
        $resolveResponse
            ->assertOk()
            ->assertJsonPath('report.status', 'resolved')
            ->assertJsonPath('report.resolution_note', 'ตรวจสอบและแก้ไขเรียบร้อย')
            ->assertJsonCount(1, 'report.evidence_files');

        $attachmentPath = DB::table('anomaly_attachment')->where('aa_anomaly_id', $report->getKey())->value('file_path');
        $this->assertNotNull($attachmentPath);
        Storage::disk('public')->assertExists($attachmentPath);
        $this->assertDatabaseHas('anomaly_attachment', [
            'aa_anomaly_id' => $report->getKey(),
            'file_path' => $attachmentPath,
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.incidents.suspend-user', $report), [
                'reason' => 'ตรวจสอบพบการใช้สคริปต์จองที่นั่ง',
            ])
            ->assertOk()
            ->assertJsonPath('report.can_suspend_user', false);

        $this->assertDatabaseHas('app_user', [
            'u_id' => $user->getKey(),
            'account_status' => AppUser::STATUS_BANNED,
        ]);
        $this->assertDatabaseHas('audit_log', [
            'al_user_id' => $admin->getKey(),
            'type' => 'SystemAnomalyAndFraud',
        ]);
        $auditMetadata = json_decode((string) DB::table('audit_log')->value('metadata_details'), true);
        $this->assertSame('ตรวจสอบพบการใช้สคริปต์จองที่นั่ง', $auditMetadata['reason']);
    }

    /**
     * ปฏิเสธการแก้ไขรายการที่ยังไม่ได้รับทราบก่อน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_system_anomaly_must_be_investigated_before_resolution(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createCustomer();
        $bookingId = $this->createBooking($user);
        $report = $this->createAnomaly($user, $bookingId);

        $this->actingAs($admin)
            ->postJson(route('admin.incidents.resolve', $report), [
                'resolution_note' => 'ทดสอบการป้องกัน transition ที่ไม่ถูกต้อง',
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('system_anomaly', [
            'sa_id' => $report->getKey(),
            'status' => SystemAnomaly::STATUS_UNRESOLVED,
        ]);
    }

    /**
     * ตรวจว่า Seeder เพิ่มข้อมูล 10 รายการใน system_anomaly ครบทั้งสามสถานะ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_seeder_creates_ten_system_anomalies_across_all_statuses(): void
    {
        $this->createAdmin();
        $user = $this->createCustomer();
        $this->createBooking($user);

        $this->seed(SystemAnomalySeeder::class);

        $this->assertDatabaseCount('system_anomaly', 10);
        $this->assertEqualsCanonicalizing(
            [
                SystemAnomaly::STATUS_UNRESOLVED,
                SystemAnomaly::STATUS_INVESTIGATED,
                SystemAnomaly::STATUS_RESOLVED,
            ],
            SystemAnomaly::query()->distinct()->orderBy('status')->pluck('status')->all()
        );
    }

    /**
     * สร้างบัญชี Admin สำหรับการทดสอบ route
     *
     * @return Admin บัญชี Admin
     */
    private function createAdmin(): Admin
    {
        return Admin::query()->create([
            'email' => 'admin@example.test',
            'role' => AppUser::ROLE_ADMIN,
            'account_status' => AppUser::STATUS_ACTIVE,
        ]);
    }

    /**
     * สร้างบัญชีลูกค้าสำหรับการทดสอบ route
     *
     * @return AppUser บัญชีลูกค้า
     */
    private function createCustomer(): AppUser
    {
        return AppUser::query()->create([
            'email' => 'customer@example.test',
            'role' => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_ACTIVE,
        ]);
    }

    /**
     * สร้าง booking พร้อมผูกกับผู้ใช้
     *
     * @param  AppUser  $user  ผู้ใช้เจ้าของ booking
     * @return int รหัส booking
     */
    private function createBooking(AppUser $user): int
    {
        return (int) DB::table('booking')->insertGetId([
            'b_user_id' => $user->getKey(),
            'booking_code' => 'BKG-C000024-000042',
            'order_code_reserved' => 'ORD-C000024-000042',
        ]);
    }

    /**
     * สร้าง SystemAnomaly ที่อ้างอิง booking และผู้ใช้
     *
     * @param  AppUser  $user  ผู้ใช้ที่เกี่ยวข้อง
     * @param  int  $bookingId  รหัส booking ที่เกี่ยวข้อง
     * @param  array<string, mixed>  $attributes  ค่าเพิ่มเติมสำหรับรายการ anomaly
     * @return SystemAnomaly รายการ anomaly ที่สร้าง
     */
    private function createAnomaly(AppUser $user, int $bookingId, array $attributes = []): SystemAnomaly
    {
        return SystemAnomaly::query()->create(array_merge([
            'sa_booking_id' => $bookingId,
            'sa_caused_by_user_id' => $user->getKey(),
            'type' => SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE,
            'message' => 'ตรวจพบความผิดปกติ',
            'status' => SystemAnomaly::STATUS_UNRESOLVED,
            'anomaly_code' => 'ERR-C000024-000012',
            'detected_at' => '2026-07-30 10:05:12',
        ], $attributes));
    }
}
