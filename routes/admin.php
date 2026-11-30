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
 * Updated : 27/11/2569 67160279 กนกพล แซ่ตั๊น
 */

use App\Http\Controllers\Admin\AccountInvitationController;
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
