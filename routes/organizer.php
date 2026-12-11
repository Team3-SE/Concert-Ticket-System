<?php

/**
 * routes/organizer.php
 * หลังบ้านของ Organizer: ทุก route ขึ้นต้น /organizer ชื่อขึ้นต้น organizer. ต้อง login และ role = ORGANIZER
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 27/11/2569 67160292 ธีรเมธ พลสาย
 */

/*
 * โหลดจาก routes/web.php
 * เมนูใน sidebar (partials/backoffice/sidebar) ผูกกับชื่อ route ไว้แล้ว เพิ่ม route ชื่อเหล่านี้แล้วเมนูจะกดได้เอง:
 * organizer.concerts.index (จัดการคอนเสิร์ต), organizer.buyers.index (รายการผู้ซื้อตั๋ว),
 * organizer.staff.index (จัดการเจ้าหน้าที่)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 26/11/2569 67160279 กนกพล แซ่ตั๊น
 */

use App\Http\Controllers\CheckInController;
use App\Http\Controllers\Organizer\ConcertManagementController;
use App\Http\Controllers\Organizer\ConcertController;
use App\Http\Controllers\Organizer\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Organizer\StaffManagementController;

Route::prefix('organizer')
    ->name('organizer.')
    ->middleware(['auth', 'role:ORGANIZER'])
    ->group(function () {

        Route::redirect('/', '/organizer/dashboard');

        // แผงควบคุม (Dashboard) – หน้าแรกหลัง login
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // รองรับลิงก์จากหน้าอื่นแบบ /organizer/concert?concert_id={id}
        Route::get('/concert', function (Request $request) {
            $concertId = (int) $request->query('concert_id');

            if ($concertId > 0) {
                return redirect()->route('organizer.concerts.check', ['concertId' => $concertId]);
            }

            return redirect()->route('organizer.concerts.index');
        })->name('concert.detail');

        // จัดการคอนเสิร์ต
        Route::get('/concerts', [ConcertManagementController::class, 'index'])->name('concerts.index');
        Route::get('/concerts/suggest', [ConcertManagementController::class, 'suggest'])->name('concerts.suggest');
        Route::get('/concerts/{concertId}/edit', [ConcertManagementController::class, 'edit'])
            ->whereNumber('concertId')
            ->name('concerts.edit');
        Route::delete('/concerts/{concertId}', [ConcertManagementController::class, 'destroy'])
            ->whereNumber('concertId')
            ->name('concerts.destroy');

        // ตรวจสอบรายละเอียดคอนเสิร์ต ผังที่นั่ง และรายงานยอดขาย
        Route::get('/concerts/{concertId}/check', [ConcertController::class, 'checkConcert'])
            ->whereNumber('concertId')
            ->name('concerts.check');

        // ดึงข้อมูลสถานะคอนเสิร์ตและผังที่นั่งแบบ Real-time (JSON)
        Route::get('/concerts/{concertId}/check/realtime', [ConcertController::class, 'getRealtimeConcertStatus'])
            ->whereNumber('concertId')
            ->name('concerts.check.realtime');

        // เปลี่ยนสถานะการเปิดหรือหยุดจำหน่ายคอนเสิร์ต
        Route::post('/concerts/{concertId}/status', [ConcertController::class, 'updateStatus'])
            ->whereNumber('concertId')
            ->name('concerts.update-status');

        // ตรวจสอบสิทธิ์เข้างาน (แบบจอคอม) – ใช้ระบบตรวจตั๋วเดียวกับหน้า Staff
        Route::get('/check-in', [CheckInController::class, 'organizer'])->name('check-in');
        // จัดการเจ้าหน้าที่ (Staff Management)
        Route::get('/staff', [StaffManagementController::class, 'index'])
            ->name('staff.index');

        Route::post('/staff', [StaffManagementController::class, 'store'])
            ->name('staff.store');

        Route::patch('/staff/{staff}/status', [StaffManagementController::class, 'updateStatus'])
            ->whereNumber('staff')
            ->name('staff.status');

        Route::patch('/staff/{staff}/password', [StaffManagementController::class, 'resetPassword'])
            ->whereNumber('staff')
            ->name('staff.password');

        // จัดการเจ้าหน้าที่ (Staff) – ดูรายการ เพิ่มบัญชี กำหนดคอนเสิร์ต รีเซ็ตรหัสผ่าน ระงับ/ปลดระงับ
        Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');

        // จำกัด 5 ครั้งต่อนาที ตามมาตรฐานบทที่ 5.1.2 สำหรับ endpoint สร้างบัญชีและรหัสผ่าน
        Route::post('/staff', [StaffController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('staff.store');
        Route::put('/staff/{staffId}/concerts', [StaffController::class, 'updateConcerts'])
            ->whereNumber('staffId')
            ->name('staff.concerts.update');
        Route::put('/staff/{staffId}/password', [StaffController::class, 'resetPassword'])
            ->whereNumber('staffId')
            ->middleware('throttle:5,1')
            ->name('staff.password.update');
        Route::patch('/staff/{staffId}/status', [StaffController::class, 'updateStatus'])
            ->whereNumber('staffId')
            ->name('staff.status.update');
    });
