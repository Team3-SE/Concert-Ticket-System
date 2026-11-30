<?php

/**
 * 2026_11_30_000001_upgrade_schema_to_v3_5_1
 * อัปเกรดฐานข้อมูลจาก schema 3.4.2 เป็น 3.5.1 (ลบตารางเดิมทั้งหมดแล้วสร้างใหม่ ข้อมูลเดิมหาย)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 30/11/2569
 * Updated : 30/11/2569 67160292 ธีรเมธ พลสาย
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ตารางของ schema 3.4.2 / 3.5.1 (ชุดเดียวกัน) เรียงจากตารางลูกไปตารางแม่
     */
    private const TABLES = [
        'ticket_validation_log',
        'ticket',
        'staff_concert',
        'seat_lock_log',
        'user_order',
        'payment',
        'booking_seat',
        'seat',
        'zone_inventory',
        'audit_log',
        'anomaly_attachment',
        'system_anomaly',
        'booking',
        'zone',
        'concert',
        'app_user',
        'organization',
    ];

    /**
     * up()
     * ลบตารางของ 3.4.2 แล้วสร้างตารางตาม 3.5.1 (รวม CHECK constraints)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function up(): void
    {
        $this->dropTables();
        $this->loadSchema('concert_ticketing_schema_v3.5.1.sql');
        $this->restoreAppColumns();
    }

    /**
     * restoreAppColumns()
     * ไฟล์ schema ไม่มีคอลัมน์ที่แอปเพิ่มเอง (concert.banner_path, app_user.remember_token) จึงเติมกลับหลังโหลด schema
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    private function restoreAppColumns(): void
    {
        if (! Schema::hasColumn('concert', 'banner_path')) {
            Schema::table('concert', function (Blueprint $table) {
                $table->string('banner_path')->nullable()->after('poster_path')->comment('path รูปแบนเนอร์แนวนอนของคอนเสิร์ต');
            });
        }

        if (! Schema::hasColumn('app_user', 'remember_token')) {
            Schema::table('app_user', function (Blueprint $table) {
                $table->rememberToken()->comment('token ของช่อง "จำฉันไว้" ตอนเข้าสู่ระบบ (Laravel)');
            });
        }
    }

    /**
     * down()
     * ลบตารางของ 3.5.1 แล้วสร้างตารางตาม 3.4.2 กลับ (ได้คืนแค่โครงสร้าง ข้อมูลไม่กลับมา)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function down(): void
    {
        $this->dropTables();
        $this->loadSchema('concert_ticketing_schema_v3.4.2.sql');
    }

    /**
     * dropTables()
     * ลบตารางทั้งหมดของ schema โดยปิดการตรวจ foreign key ระหว่างลบ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    private function dropTables(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
    }

    /**
     * loadSchema($file)
     * อ่านไฟล์ schema ที่โฟลเดอร์รากของโปรเจกต์ ตัดคำสั่งที่ลบ/สร้าง/เลือกฐานข้อมูลออก
     * เพื่อให้สร้างตารางลงฐานข้อมูลที่ตั้งไว้ใน .env (ไม่ใช่ฐาน concert_ticketing) แล้วรันทั้งไฟล์
     *
     * @param string $file ชื่อไฟล์ .sql ที่โฟลเดอร์รากของโปรเจกต์
     * @return void ไม่มีค่าส่งกลับ
     */
    private function loadSchema(string $file): void
    {
        $sql = file_get_contents(base_path($file));

        $sql = preg_replace('/DROP DATABASE IF EXISTS `concert_ticketing`\s*;/', '', $sql);
        $sql = preg_replace('/CREATE SCHEMA (IF NOT EXISTS )?`concert_ticketing`[^;]*;/', '', $sql);
        $sql = preg_replace('/USE `concert_ticketing`\s*;/', '', $sql);
        $sql = str_replace('`concert_ticketing`.', '', $sql);

        DB::unprepared($sql);
    }
};
