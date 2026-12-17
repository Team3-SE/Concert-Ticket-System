<?php

/**
 * console.php
 * คำสั่ง Artisan และงานตามเวลา (Schedule) เช่น ปล่อยที่นั่งที่หมดเวลาและตรวจรายการชำระเงินที่ค้าง
 * Author :
 * Created :
 * Updated : 11/12/2569 67160292 ธีรเมธ พลสาย
 */

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ล็อกที่นั่งใน Redis หมดอายุเองเมื่อครบ 10 นาที (จองที่นั่งนั้นต่อได้ทันที) แต่ Redis ไม่ได้แจ้งแอป
// จึงตรวจทุก 5 วินาที เพื่อตั้งการจองเป็น CANCELLED ปิดประวัติล็อก และส่ง Real-time ให้ผังที่นั่งกลับเป็นสีว่าง (ต้องมี `php artisan schedule:work` รันอยู่)
// ถ้าไม่ได้รัน ระบบยังปล่อยให้เมื่อมีคนเปิดหน้าเลือกที่นั่ง/กดจอง/เปิดหน้าชำระเงิน
Schedule::call(fn () => \App\Models\Booking::releaseExpired())->everyFiveSeconds()->name('release-expired-bookings');

// ที่นั่งถูกล็อกเฉพาะตอนอยู่หน้าชำระเงิน: ออกจากหน้าแล้วล็อกใน Redis หลุดภายใน 45 วินาที (หรือ 10 วินาทีถ้าหน้าเว็บส่งสัญญาณตอนปิด)
// ตรวจทุก 5 วินาที แล้วยกเลิกการจองที่ล็อกหลุดและยังไม่ได้กดชำระเงิน
Schedule::call(fn () => \App\Models\Booking::releaseAbandoned())->everyFiveSeconds()->name('release-abandoned-bookings');
Schedule::call(fn () => \App\Services\SeatRealtime::flushPendingStats())->everyTenSeconds()->name('flush-pending-realtime-stats');

// ตรวจรายการชำระเงินที่ค้างรอยืนยันกับ PayMock ทุกนาที (กรณี webhook หาย) — ไม่ตั้งค่า PAYMOCK_URL = ข้ามเอง
Schedule::command('payments:reconcile')->everyMinute()->withoutOverlapping()->name('reconcile-payments');
