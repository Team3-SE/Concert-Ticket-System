<?php

/**
 * console.php
 * คำสั่ง Artisan และงานตามเวลา (Schedule) เช่น ปล่อยที่นั่งที่หมดเวลาและตรวจรายการชำระเงินที่ค้าง
 * Author :
 * Created :
 * Updated : 27/11/2569 67160292 ธีรเมธ พลสาย
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย (คืนที่นั่งหมดเวลาทุก 10 วินาที)
 */

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ปล่อยที่นั่งของการจองที่ครบ 10 นาทีแล้วไม่ชำระ ทุก 10 วินาที เพื่อให้ผังที่นั่งกลับเป็นสีว่างเร็วที่สุด (ต้องมี `php artisan schedule:work` รันอยู่)
// ถ้าไม่ได้รัน ระบบยังปล่อยให้เมื่อมีคนเปิดหน้าเลือกที่นั่ง/กดจอง/เปิดหน้าชำระเงิน
Schedule::call(fn () => \App\Models\Booking::releaseExpired())->everyTenSeconds()->name('release-expired-bookings');
Schedule::call(fn () => \App\Services\SeatRealtime::flushPendingStats())->everyTenSeconds()->name('flush-pending-realtime-stats');

// ตรวจรายการชำระเงินที่ค้างรอยืนยันกับ PayMock ทุกนาที (กรณี webhook หาย) — ไม่ตั้งค่า PAYMOCK_URL = ข้ามเอง
Schedule::command('payments:reconcile')->everyMinute()->withoutOverlapping()->name('reconcile-payments');
