<?php

/**
 * CreatesTestingSchema
 * สร้างตารางฐานข้อมูลจำลองบน SQLite :memory: สำหรับ Unit Test ที่ต้อง query DB โดยไม่แตะฐานข้อมูลจริง
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait CreatesTestingSchema
{
    /**
     * setUpTestingSchema()
     * สร้างตารางที่จำเป็นทั้งหมดบน SQLite :memory: และลงทะเบียนฟังก์ชัน SQLite ที่โค้ดจริงใช้งาน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUpTestingSchema(): void
    {
        if (config('database.default') === 'sqlite' && config('database.connections.sqlite.database') === ':memory:') {
            DB::purge();
        }

        if (DB::getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $pdo->sqliteCreateFunction('GREATEST', static fn (...$args) => max($args), -1);
            $pdo->sqliteCreateFunction('NOW', static fn (): string => now()->format('Y-m-d H:i:s'), 0);
        }

        // ป้องกันการเชื่อมต่อ Redis จริงเมื่อทดสอบเมธอดที่เรียก SeatLockService ผ่าน Booking::releaseSeats()
        config(['cache.stores.redis' => ['driver' => 'array']]);

        $this->createSchemaTables();
    }

    /**
     * useMysqlTestingSchema()
     * สลับไปใช้ MySQL สำหรับเมธอดที่ใช้คำสั่งเฉพาะ MySQL (เช่น TIMESTAMPDIFF) และย้อนข้อมูลคืนเมื่อจบเคส
     * ใช้เฉพาะฐานข้อมูลที่ชื่อลงท้ายด้วย _test เพื่อไม่ให้แตะฐานข้อมูลจริง ถ้าไม่ได้ตั้งค่า TEST_MYSQL_HOST จะข้ามเคสนี้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function useMysqlTestingSchema(): void
    {
        $host = (string) env('TEST_MYSQL_HOST', '');
        $database = (string) env('TEST_MYSQL_DATABASE', '');

        if ($host === '') {
            $this->markTestSkipped('ต้องใช้ MySQL: ตั้งค่า TEST_MYSQL_HOST และ TEST_MYSQL_DATABASE ก่อนรัน');
        }

        if (! str_ends_with($database, '_test')) {
            $this->fail('TEST_MYSQL_DATABASE ต้องลงท้ายด้วย _test เพื่อไม่ให้แตะฐานข้อมูลจริง');
        }

        config([
            'database.connections.mysql_test' => array_merge(config('database.connections.mysql'), [
                'url'      => null,
                'host'     => $host,
                'port'     => env('TEST_MYSQL_PORT', '3306'),
                'database' => $database,
                'username' => env('TEST_MYSQL_USERNAME', 'root'),
                'password' => env('TEST_MYSQL_PASSWORD', ''),
            ]),
            'database.default' => 'mysql_test',
        ]);

        $this->createSchemaTables();

        // CREATE TABLE ใน MySQL จะ commit เอง จึงเริ่ม transaction หลังสร้างตาราง
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(static function (): void {
            DB::connection('mysql_test')->rollBack();
            DB::purge('mysql_test');
        });
    }

    /**
     * createSchemaTables()
     * สร้างตารางตาม schema 3.6.0 (ผ่อนปรนคอลัมน์ที่ไม่เกี่ยวข้องกับ unit test เพื่อให้ seed ข้อมูลขั้นต่ำได้)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    private function createSchemaTables(): void
    {
        if (! Schema::hasTable('organization')) {
            Schema::create('organization', function (Blueprint $table): void {
                $table->increments('org_id');
                $table->string('name')->default('Test Org');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('app_user')) {
            Schema::create('app_user', function (Blueprint $table): void {
                $table->increments('u_id');
                $table->string('email')->nullable();
                $table->string('password_hash')->nullable();
                $table->string('role')->default('USER');
                $table->tinyInteger('account_status')->default(1);
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('phone')->nullable();
                $table->string('username')->nullable();
                $table->integer('u_created_by_app_user_id')->nullable();
                $table->integer('u_organization_id')->nullable();
                $table->string('remember_token')->nullable();
            });
        }

        if (! Schema::hasTable('concert')) {
            Schema::create('concert', function (Blueprint $table): void {
                $table->increments('c_id');
                $table->integer('c_organization_id')->default(1);
                $table->string('name')->default('Test Concert');
                $table->string('artist')->default('Test Artist');
                $table->string('venue')->default('Test Venue');
                $table->dateTime('event_datetime')->nullable();
                $table->text('description')->nullable();
                $table->string('phone')->nullable();
                $table->string('email')->nullable();
                $table->string('facebook')->nullable();
                $table->string('line')->nullable();
                $table->string('poster_path')->nullable();
                $table->string('banner_path')->nullable();
                $table->string('seat_map_image_path')->nullable();
                $table->dateTime('sale_start_datetime')->nullable();
                $table->dateTime('sale_end_datetime')->nullable();
                $table->integer('max_ticket_per_order')->nullable();
                $table->string('status')->default('ON_SALE');
                $table->string('concert_code')->default('C0001');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();
            });
        }

        if (! Schema::hasTable('zone')) {
            Schema::create('zone', function (Blueprint $table): void {
                $table->increments('z_id');
                $table->integer('z_concert_id')->default(1);
                $table->string('name')->default('Zone A');
                $table->string('zone_type')->default('SEATED');
                $table->string('pattern_type')->nullable();
                $table->string('prefix')->nullable();
                $table->decimal('price', 12, 2)->default(1000);
                $table->integer('capacity')->default(100);
                $table->integer('total_rows')->nullable();
                $table->integer('seats_per_row')->nullable();
                $table->integer('seat_number_start')->nullable()->default(1);
                $table->string('row_alphabet_start')->nullable()->default('A');
                $table->string('color')->nullable();
                $table->text('custom_items')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('seat')) {
            Schema::create('seat', function (Blueprint $table): void {
                $table->increments('s_id');
                $table->integer('s_zone_id')->default(1);
                $table->string('row')->nullable();
                $table->integer('number')->nullable();
                $table->string('seat_booking_status')->default('AVAILABLE');
                $table->string('seat_status')->default('AVAILABLE');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('zone_inventory')) {
            Schema::create('zone_inventory', function (Blueprint $table): void {
                $table->integer('zi_zone_id')->primary();
                $table->integer('held')->default(0);
                $table->integer('sold')->default(0);
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('booking')) {
            Schema::create('booking', function (Blueprint $table): void {
                $table->increments('b_id');
                $table->integer('b_user_id')->default(1);
                $table->integer('b_zone_id')->default(1);
                $table->dateTime('booking_date')->nullable();
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->string('status')->default('PENDING_PAYMENT');
                $table->dateTime('expiry_time')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->string('booking_code')->default('');
                $table->string('order_code_reserved')->default('');
                $table->decimal('zone_price_snapshot', 12, 2)->default(0);
                $table->string('zone_name_snapshot')->default('Zone A');
                $table->integer('standing_quantity')->nullable();
            });
        }

        if (! Schema::hasTable('booking_seat')) {
            Schema::create('booking_seat', function (Blueprint $table): void {
                $table->integer('bs_booking_id');
                $table->integer('bs_seat_id');
                $table->string('seat_label_snapshot')->default('');
                $table->primary(['bs_booking_id', 'bs_seat_id']);
            });
        }

        if (! Schema::hasTable('seat_lock_log')) {
            Schema::create('seat_lock_log', function (Blueprint $table): void {
                $table->increments('sll_id');
                $table->integer('sll_booking_id')->default(1);
                $table->integer('sll_seat_id')->default(1);
                $table->dateTime('locked_at')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->dateTime('released_at')->nullable();
                $table->dateTime('sold_at')->nullable();
            });
        }

        if (! Schema::hasTable('payment_intent')) {
            Schema::create('payment_intent', function (Blueprint $table): void {
                $table->increments('pi_id');
                $table->integer('pi_booking_id')->default(1);
                $table->decimal('amount', 12, 2)->default(0);
                $table->string('currency', 3)->default('THB');
                $table->string('status')->default('REQUIRES_PAYMENT_METHOD');
                $table->string('order_code')->default('ORD-C000001-000001');
                $table->string('provider_payment_intent_id')->nullable();
                $table->text('metadata')->nullable();
                $table->integer('succeeded_attempt_id')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('payment_attempt')) {
            Schema::create('payment_attempt', function (Blueprint $table): void {
                $table->increments('pa_id');
                $table->integer('pa_payment_intent_id')->default(1);
                $table->integer('attempt_number')->default(1);
                $table->string('method')->default('PROMPTPAY');
                $table->decimal('amount', 12, 2)->default(0);
                $table->string('currency', 3)->default('THB');
                $table->string('status')->default('PENDING');
                $table->string('provider')->default('paymock');
                $table->string('provider_transaction_id')->nullable();
                $table->string('idempotency_key')->nullable();
                $table->string('failure_code')->nullable();
                $table->text('gateway_snapshot')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->dateTime('paid_at')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('payment_webhook_receipt')) {
            Schema::create('payment_webhook_receipt', function (Blueprint $table): void {
                $table->increments('pwr_id');
                $table->string('event_id')->unique();
                $table->string('event_type')->default('payment.completed');
                $table->integer('pwr_attempt_id')->nullable();
                $table->string('provider_transaction_id')->nullable();
                $table->dateTime('received_at')->nullable();
                $table->dateTime('processed_at')->nullable();
            });
        }

        if (! Schema::hasTable('user_order')) {
            Schema::create('user_order', function (Blueprint $table): void {
                $table->increments('uo_id');
                $table->integer('uo_booking_id');
                $table->integer('uo_payment_attempt_id');
                $table->dateTime('order_date')->nullable();
                $table->string('order_code');
                $table->string('concert_name_snapshot')->default('');
                $table->string('artist_snapshot')->default('');
                $table->string('venue_snapshot')->default('');
                $table->dateTime('event_datetime_snapshot')->nullable();
                $table->string('organization_name_snapshot')->default('');
                $table->string('user_firstname_snapshot')->default('');
                $table->string('user_lastname_snapshot')->default('');
                $table->string('user_phone_snapshot')->nullable();
                $table->string('user_email_snapshot')->nullable();
                $table->string('zone_name_snapshot')->default('');
                $table->decimal('unit_price_snapshot', 12, 2)->default(0);
                $table->decimal('total_amount_snapshot', 12, 2)->default(0);
                $table->integer('quantity')->default(1);
            });
        }

        if (! Schema::hasTable('ticket')) {
            Schema::create('ticket', function (Blueprint $table): void {
                $table->increments('t_id');
                $table->integer('t_booking_id')->default(1);
                $table->integer('t_zone_id')->nullable();
                $table->integer('t_seat_id')->nullable();
                $table->string('qr_code')->nullable();
                $table->boolean('is_used')->default(false);
                $table->string('ticket_code')->default('TKT-C000001-000001');
                $table->string('seat_label_snapshot')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->string('status')->default('valid');
                $table->dateTime('voided_at')->nullable();
                $table->integer('t_replaced_by_ticket_id')->nullable();
                $table->integer('slot_no')->default(1);
            });
        }

        if (! Schema::hasTable('ticket_validation_log')) {
            Schema::create('ticket_validation_log', function (Blueprint $table): void {
                $table->increments('tvl_id');
                $table->integer('tvl_ticket_id');
                $table->integer('tvl_staff_id');
                $table->dateTime('validation_time')->nullable();
                $table->boolean('result')->default(true);
            });
        }

        if (! Schema::hasTable('staff_concert')) {
            Schema::create('staff_concert', function (Blueprint $table): void {
                $table->integer('sc_staff_id');
                $table->integer('sc_concert_id');
                $table->dateTime('assigned_at')->nullable();
                $table->tinyInteger('status')->default(1);
                $table->dateTime('revoked_at')->nullable();
                $table->primary(['sc_staff_id', 'sc_concert_id']);
            });
        }

        if (! Schema::hasTable('system_anomaly')) {
            Schema::create('system_anomaly', function (Blueprint $table): void {
                $table->increments('sa_id');
                $table->integer('sa_booking_id')->default(1);
                $table->integer('sa_managed_by_admin_id')->nullable();
                $table->string('type')->default('PAYMENT_AMOUNT_MISMATCH');
                $table->text('message')->nullable();
                $table->string('status')->default('UNRESOLVED');
                $table->dateTime('resolved_at')->nullable();
                $table->dateTime('acked_at')->nullable();
                $table->text('resolve_reason')->nullable();
                $table->string('anomaly_code')->unique();
                $table->dateTime('detected_at')->nullable();
                $table->integer('sa_caused_by_user_id')->nullable();
            });
        }

        if (! Schema::hasTable('anomaly_attachment')) {
            Schema::create('anomaly_attachment', function (Blueprint $table): void {
                $table->increments('aa_id');
                $table->integer('aa_anomaly_id');
                $table->string('file_path');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('audit_log')) {
            Schema::create('audit_log', function (Blueprint $table): void {
                $table->increments('al_id');
                $table->integer('al_user_id')->nullable();
                $table->string('type')->default('Authentication');
                $table->dateTime('created_at')->nullable();
                $table->string('ip_address')->nullable();
                $table->text('metadata_details')->nullable();
            });
        }
    }
}
