<?php

/**
 * SystemAnomalySeeder
 * สร้างข้อมูลตัวอย่าง 10 รายการในตาราง system_anomaly ที่มีอยู่แล้ว
 * Author : 67160434 จิตฏิยากร โสภา
 * Created : 03/12/2569
 * Updated : 03/12/2569 67160434 จิตฏิยากร โสภา
 */

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\Booking;
use App\Models\SystemAnomaly;
use Illuminate\Database\Seeder;

class SystemAnomalySeeder extends Seeder
{
    /**
     * เพิ่มข้อมูลตัวอย่างโดยอ้างอิง booking, user และ Admin ที่มีอยู่
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function run(): void
    {
        $booking = Booking::query()->with('customer')->orderBy('b_id')->firstOrFail();
        $user = $booking->customer;
        $admin = Admin::query()->orderBy('u_id')->firstOrFail();

        if ($user === null) {
            throw new \RuntimeException('SystemAnomalySeeder requires a booking with an associated user.');
        }

        $samples = [
            ['ERR-C000024-000012', SystemAnomaly::TYPE_PAYMENT_FRAUD_CARD_TESTING, SystemAnomaly::STATUS_RESOLVED, '2026-07-30 10:05:12', 'ตรวจพบการกด Capture วงเงินผ่าน Stripe แบบแมนนวลก่อนที่วงเงินจะหมดอายุ', 'ยืนยันกับผู้ใช้และตรวจสอบรายการชำระเงินแล้ว ไม่พบความเสี่ยงเพิ่มเติม'],
            ['ERR-C000023-000002', SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE, SystemAnomaly::STATUS_UNRESOLVED, '2026-07-30 09:45:00', 'ตรวจพบการจองที่นั่งซ้ำหลายรายการในช่วงเวลาสั้น'],
            ['ERR-C000023-000010', SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE, SystemAnomaly::STATUS_UNRESOLVED, '2026-07-30 09:42:00', 'พบการล็อกที่นั่งจำนวนมากจากบัญชีเดียว'],
            ['ERR-C000019-000072', SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE, SystemAnomaly::STATUS_UNRESOLVED, '2026-07-30 09:40:00', 'การจองที่นั่งจำนวนมากถูกสร้างต่อเนื่องผิดปกติ'],
            ['ERR-C000017-000062', SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE, SystemAnomaly::STATUS_UNRESOLVED, '2026-07-30 09:35:00', 'พบการยกเลิกและจองที่นั่งซ้ำหลายครั้ง'],
            ['ERR-C000015-000002', SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE, SystemAnomaly::STATUS_UNRESOLVED, '2026-07-30 09:32:00', 'ตรวจพบการถือครองที่นั่งนานเกินกว่ารูปแบบปกติ'],
            ['ERR-C000014-000032', SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE, SystemAnomaly::STATUS_UNRESOLVED, '2026-07-30 09:25:00', 'พบการส่งคำขอล็อกที่นั่งจากบัญชีเดิมซ้ำหลายครั้ง'],
            ['ERR-C000012-000372', SystemAnomaly::TYPE_PAYMENT_FRAUD_CARD_TESTING, SystemAnomaly::STATUS_INVESTIGATED, '2026-07-30 09:30:15', 'ตรวจพบการทดลองชำระเงินหลายครั้งจากบัญชีเดียว'],
            ['ERR-C000011-000772', SystemAnomaly::TYPE_PAYMENT_FRAUD_CARD_TESTING, SystemAnomaly::STATUS_UNRESOLVED, '2026-07-30 08:47:02', 'ตรวจพบการทดสอบบัตรหลายครั้งด้วยข้อมูลชำระเงินที่แตกต่างกัน'],
            ['ERR-C000009-000062', SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE, SystemAnomaly::STATUS_RESOLVED, '2026-07-29 22:05:55', 'ตรวจพบการจองและยกเลิกที่นั่งผิดปกติ', 'ตรวจสอบแล้วเป็นการใช้งานปกติและยืนยันการคืนที่นั่งเรียบร้อย'],
        ];

        foreach ($samples as $sample) {
            [$errorCode, $type, $status, $detectedAt, $message] = $sample;
            $resolvedAt = $status === SystemAnomaly::STATUS_RESOLVED ? $detectedAt : null;
            $resolutionNote = $sample[5] ?? null;

            SystemAnomaly::query()->firstOrCreate(
                ['anomaly_code' => $errorCode],
                [
                    'sa_booking_id' => $booking->getKey(),
                    'sa_caused_by_user_id' => $user->getKey(),
                    'sa_managed_by_admin_id' => $status === SystemAnomaly::STATUS_UNRESOLVED ? null : $admin->getKey(),
                    'type' => $type,
                    'message' => $message,
                    'status' => $status,
                    'resolved_at' => $resolvedAt,
                    'acked_at' => $status === SystemAnomaly::STATUS_UNRESOLVED ? null : $detectedAt,
                    'resolve_reason' => $resolutionNote,
                    'detected_at' => $detectedAt,
                ]
            );
        }
    }
}
