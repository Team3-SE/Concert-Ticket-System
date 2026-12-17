<?php

/**
 * 2026_11_30_000001_upgrade_schema_to_v3_6_0
 * migration หลัก (baseline) สร้างฐานข้อมูลตาม schema 3.6.0 ทั้งหมด (รวมแทน migration ชุดเก่า ไม่รองรับ rollback ไปเวอร์ชันก่อนหน้า)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 30/11/2569
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ตารางของ schema 3.6.0 เรียงจากตารางลูกไปตารางแม่ ('payment' เป็นตารางเดิมของ 3.5.1 ที่เหลือในฐานข้อมูลเก่า ต้องลบทิ้งด้วย)
     */
    private const TABLES = [
        'ticket_validation_log',
        'ticket',
        'staff_concert',
        'seat_lock_log',
        'user_order',
        'payment_webhook_receipt',
        'payment_attempt',
        'payment_intent',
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
     * ลบตารางเดิม (ถ้ามี) แล้วสร้างตารางตาม 3.6.0 (รวม CHECK constraints)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function up(): void
    {
        $this->dropTables();
        $this->loadSchema('concert_ticketing_schema_v3.6.0.sql');
    }

    /**
     * down()
     * ลบตารางทั้งหมดของ schema (ไม่ย้อนกลับไปเวอร์ชันเก่า)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function down(): void
    {
        $this->dropTables();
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
     * อ่านไฟล์ schema ที่โฟลเดอร์รากของโปรเจกต์ หาชื่อฐานข้อมูลจากบรรทัด CREATE SCHEMA ในไฟล์
     * แล้วตัดคำสั่งที่ลบ/สร้าง/เลือกฐานข้อมูลนั้นออก เพื่อให้สร้างตารางลงฐานข้อมูลที่ตั้งไว้ใน .env แล้วรันทั้งไฟล์
     *
     * @param string $file ชื่อไฟล์ .sql ที่โฟลเดอร์รากของโปรเจกต์
     * @return void ไม่มีค่าส่งกลับ
     */
    private function loadSchema(string $file): void
    {
        $sql = file_get_contents(base_path($file));

        // ชื่อฐานข้อมูลในไฟล์ schema (ไม่ผูกกับชื่อใดชื่อหนึ่ง เผื่อมีการเปลี่ยนชื่อในไฟล์ .sql)
        preg_match('/CREATE SCHEMA (?:IF NOT EXISTS )?`(\w+)`/', $sql, $matches);
        $schema = preg_quote($matches[1] ?? 'concert_ticketing', '/');

        $sql = preg_replace('/DROP DATABASE IF EXISTS `' . $schema . '`\s*;/', '', $sql);
        $sql = preg_replace('/CREATE SCHEMA (IF NOT EXISTS )?`' . $schema . '`[^;]*;/', '', $sql);
        $sql = preg_replace('/USE `' . $schema . '`\s*;/', '', $sql);
        $sql = preg_replace('/`' . $schema . '`\./', '', $sql);

        DB::unprepared($sql);
    }
};
