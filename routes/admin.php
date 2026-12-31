<?php

/**
 * routes/admin.php
 * หลังบ้านของ Admin: ทุก route ขึ้นต้น /admin ชื่อขึ้นต้น admin. ต้อง login
 * หน้าจัดการผู้ใช้ใช้ใน flow ปกติ ส่วนหน้า mock เปิดผ่าน URL โดยตรง
 * Organizer ดูหน้า mock ได้ แต่การส่งคำเชิญจำกัด Admin
 * โหลดจาก routes/web.php
 * เมนูใน sidebar (partials/backoffice/sidebar) ผูกกับชื่อ route ไว้แล้ว เพิ่ม route ชื่อเหล่านี้แล้วเมนูจะกดได้เอง:
 *   admin.incidents.index (รายการความผิดปกติ), admin.bookings.index (ตรวจสอบการจอง),
 *   admin.audit-logs.index (ประวัติการใช้งาน), admin.organizations.index (จัดการองค์กร)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

use App\Http\Controllers\Admin\AccountInvitationController;
use App\Http\Controllers\Admin\AnomalyReportController;
use App\Http\Controllers\Admin\CheckBookingController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware('auth')
    ->group(function () {

        Route::view('/dashboard', 'admin.dashboard')
            ->middleware('role:ADMIN')
            ->name('dashboard');

        Route::get('/users', [UserController::class, 'index'])
            ->middleware('role:ADMIN')
            ->name('users.index');

        Route::patch('/users/{userId}/status', [UserController::class, 'updateStatus'])
            ->whereNumber('userId')
            ->middleware(['role:ADMIN', 'throttle:20,1,admin-user-status'])
            ->name('users.status.update');

        Route::middleware('role:ADMIN')->group(function () {
            Route::get('/check-booking', [CheckBookingController::class, 'index'])
                ->name('bookings.index');
            Route::get('/anomaly-report', [AnomalyReportController::class, 'index'])
                ->name('incidents.index');
            Route::get('/anomaly-report/{report}', [AnomalyReportController::class, 'show'])
                ->whereNumber('report')
                ->name('incidents.show');
            Route::post('/anomaly-report/{report}/acknowledge', [AnomalyReportController::class, 'acknowledge'])
                ->whereNumber('report')
                ->name('incidents.acknowledge');
            Route::post('/anomaly-report/{report}/resolve', [AnomalyReportController::class, 'resolve'])
                ->whereNumber('report')
                ->name('incidents.resolve');
            Route::post('/anomaly-report/{report}/suspend-user', [AnomalyReportController::class, 'suspendUser'])
                ->whereNumber('report')
                ->name('incidents.suspend-user');
        });

        // URL สำหรับทดสอบโดยตรง แยกจากหน้าจัดการผู้ใช้
        Route::get('/mock/users', [UserController::class, 'mock'])
            ->middleware('role:ADMIN,ORGANIZER')
            ->name('mock.users.index');

        Route::get('/', function () {
            return auth()->user()->isAdmin()
                ? redirect()->route('admin.users.index')
                : redirect()->route('organizer.dashboard');
        })
            ->middleware('role:ADMIN,ORGANIZER');

        Route::middleware('role:ADMIN')->group(function () {
            Route::post('/mock/users/invitations', [AccountInvitationController::class, 'store'])
                ->middleware('throttle:5,1,admin-account-invite')
                ->name('mock.accounts.invitations.store');
        });
    });
