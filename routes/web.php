<?php

/**
 * routes/web.php
 * route ฝั่ง User (ลูกค้า + คนที่ยังไม่ login) และเข้าสู่ระบบ/ออกจากระบบ
 * Author :
 * Created :
 * Updated : 11/12/2569 67160292 ธีรเมธ พลสาย
 */

/*
 * หลังบ้านแยกไฟล์ (require ท้ายไฟล์นี้): routes/organizer.php, routes/admin.php, routes/staff.php
 * role ของแต่ละ route ตรวจด้วย middleware role (app/Http/Middleware/EnsureRole.php)
 *   - role:GUEST,USER = ลูกค้าและคนที่ยังไม่ login เท่านั้น (Organizer/Admin/Staff ถูกพากลับหน้าแรกของ role ตัวเอง)
 *   - role:GUEST = เฉพาะคนที่ยังไม่ login (หน้าต่างลืมรหัสผ่าน)
 * Updated : 27/11/2569 67160279 กนกพล แซ่ตั๊น
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย (เพิ่ม route สถานะที่นั่งสำหรับ Real-time)
 */

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Organizer\ConcertImageController;
use App\Http\Controllers\Organizer\PasswordSetupController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymockWebhookController;
use App\Http\Controllers\User\BookingController;
use App\Http\Controllers\User\ConcertController;
use App\Http\Controllers\User\EmailVerificationController;
use App\Http\Controllers\User\HomeController;
use App\Http\Controllers\User\OrderController;
use App\Http\Controllers\User\PaymentController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\TicketController;
use App\Http\Controllers\Test\TestController;
use Illuminate\Support\Facades\Route;

// ===== จัดการรูปภาพคอนเสิร์ต (หน้าเดิม ยังไม่ได้จำกัด role: view อยู่ที่ organizer/concerts/manage-images) =====
Route::get('/manage-images', [ConcertImageController::class, 'index'])->name('manage.images');
Route::put('/manage/concerts/{concertId}', [ConcertImageController::class, 'update'])->name('manage.concerts.update');
Route::post('/manage/images/{concertId}/{type}', [ConcertImageController::class, 'upload']);
Route::delete('/manage/images/{concertId}/{type}', [ConcertImageController::class, 'destroy']);

// ===== ฝั่ง User: เปิดได้ทั้งลูกค้าและคนที่ยังไม่ login =====
Route::middleware('role:GUEST,USER')->group(function () {

    // Main home page (using team3-ticket mockup)
    Route::get('/', [HomeController::class, 'index']);

    // หน้า "คอนเสิร์ตทั้งหมด" (ปุ่ม Show All)
    Route::get('/concerts', [ConcertController::class, 'index'])->name('concerts.index');

    // ค้นหาคอนเสิร์ตแบบแนะนำขณะพิมพ์ (JSON) – ใช้กับช่องค้นหาหน้า Home / คอนเสิร์ตทั้งหมด
    Route::get('/concerts/suggest', [ConcertController::class, 'suggest'])->name('concerts.suggest');

    // Route Concert-detail
    Route::get('/concert-detail', [BookingController::class, 'showConcertDetail']);

    // Route Booking
    Route::get('/booking', [BookingController::class, 'showBooking']);

    // สถานะที่นั่งล่าสุดของทุกโซน (JSON) ให้หน้า booking/concert-detail ดึงซ้ำตอน Real-time หลุดหรือเพิ่งเชื่อมต่อ
    Route::get('/concerts/{concertId}/seat-status', [BookingController::class, 'getSeatStatus'])
        ->whereNumber('concertId')
        ->middleware('throttle:seat-status')
        ->name('concerts.seat-status');

    // Route Payment
    Route::get('/payment', [PaymentController::class, 'index']);

    // ===== สมัครสมาชิก + ยืนยันอีเมล =====
    // หน้าแจ้งตรวจอีเมลเป็นหน้าต่างใน user/partials/auth-modals แล้ว: GET /email/verify (ลิงก์เดิม) พาไปหน้าแรกพร้อมเปิดหน้าต่าง
    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1,register')->name('auth.register');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    // GET = หน้าให้กดปุ่มยืนยัน (ไม่สร้างบัญชี กันโปรแกรมสแกนลิงก์ของอีเมลเปิดลิงก์แทนผู้ใช้), POST = สร้างบัญชีจริง
    Route::get('/email/verify/{token}', [EmailVerificationController::class, 'confirm'])
        ->middleware(['signed', 'throttle:6,1,verify-email'])->name('verification.verify');
    Route::post('/email/verify/{token}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1,verify-email-confirm'])->name('verification.confirm');
    Route::post('/email/resend', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:3,1,verify-resend')->name('verification.resend');
});

// ===== ฝั่ง User ที่ต้อง login ก่อน (เฉพาะลูกค้า) =====
Route::middleware(['auth', 'role:USER'])->group(function () {

    // ===== PROFILE =====

    // แสดงหน้าแก้ไขข้อมูลส่วนตัว
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');

    // บันทึกการแก้ไขชื่อ / นามสกุล / เบอร์โทร
    Route::put('/profile/update', [ProfileController::class, 'update'])->name('profile.update');

    // เปลี่ยนรหัสผ่าน
    Route::put('/profile/password/update', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    // ===== TICKETS =====

    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/{ticketCode}', [TicketController::class, 'show'])->name('tickets.show');

    // ===== ORDER HISTORY =====

    Route::get('/orders/history', [OrderController::class, 'history'])->name('orders.history');

    // ===== BOOKING & PAYMENT =====

    // สร้างการจองจากที่นั่งที่เลือก (ล็อกที่นั่ง) แล้วไปหน้าชำระเงิน
    Route::post('/bookings', [BookingController::class, 'reserveBooking'])->name('bookings.store');

    // สร้างรายการชำระเงิน + ออกหมายเลขคำสั่งซื้อ (แสดงในหน้าต่าง QR)
    Route::post('/payments', [PaymentController::class, 'store'])->name('payments.store');

    // Hosted card checkout กลับมาที่นี่เพื่อ reconcile กับ gateway ฝั่ง backend ก่อนแสดงผล
    Route::get('/bookings/{bookingId}/payment-return', [\App\Http\Controllers\User\PaymentController::class, 'gatewayReturn'])
        ->whereNumber('bookingId')
        ->name('payments.gateway-return');

    // สถานะการจอง (หน้าชำระเงินใช้ตรวจตอนหมดเวลา)
    Route::get('/bookings/{bookingId}/status', [PaymentController::class, 'status'])
        ->whereNumber('bookingId')
        ->name('bookings.status');

    // ยกเลิกการจองที่ยังไม่ชำระเงิน (ปุ่มย้อนกลับหน้าชำระเงิน) ปลดล็อกที่นั่งทันที
    Route::post('/bookings/{bookingId}/cancel', [PaymentController::class, 'cancel'])
        ->whereNumber('bookingId')
        ->name('bookings.cancel');

    // หน้าชำระเงินบอกว่ายังเปิดอยู่ (ทุก 15 วินาที) ต่อล็อกที่นั่งอีก 45 วินาที
    Route::post('/bookings/{bookingId}/heartbeat', [PaymentController::class, 'heartbeat'])
        ->whereNumber('bookingId')
        ->name('bookings.heartbeat');

    // หน้าชำระเงินถูกปิด/ออกจากหน้า (sendBeacon) ลดเวลาล็อกที่นั่งเหลือ 10 วินาที
    Route::post('/bookings/{bookingId}/leave', [PaymentController::class, 'leave'])
        ->whereNumber('bookingId')
        ->name('bookings.leave');

    // จำลองการชำระเงินสำเร็จ (เฉพาะ APP_ENV=local)
    Route::post('/payments/{paymentId}/mock-complete', [PaymentController::class, 'mockComplete'])
        ->whereNumber('paymentId')
        ->name('payments.mock-complete');

});

// ===== Webhook จาก PayMock (ไม่ต้อง login/CSRF ตรวจด้วยลายเซ็น HMAC ใน X-Signature) =====
Route::post('/webhooks/paymock', [PaymockWebhookController::class, 'handle'])
    ->middleware('throttle:paymock-webhook')->name('webhooks.paymock');

// Internal HMAC-authenticated bridge: PayMock uses this to create the next
// Concert payment attempt while keeping the browser on hosted card checkout.
Route::post('/internal/paymock/card-retry', [\App\Http\Controllers\PaymockCardRetryController::class, 'handle'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:30,1,paymock-card-retry')
    ->name('internal.paymock.card-retry');

// ===== Test helper endpoints สำหรับ Concurrent Correctness Test (เฉพาะสภาพแวดล้อมทดสอบ) =====
Route::prefix('test')->name('test.')->group(function () {
    Route::post('/reset', [TestController::class, 'reset'])->name('reset');
    Route::post('/verify', [TestController::class, 'verify'])->name('verify');
});

// ===== เข้าสู่ระบบ / ออกจากระบบ (ใช้ร่วมทุก role: หน้าต่างเข้าสู่ระบบเดียวกัน แล้วพาไปหน้าแรกของ role) =====
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')->name('auth.login');
Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

// ===== ตั้งรหัสผ่านครั้งแรกสำหรับ Organizer/Admin (สิทธิ์ตรวจด้วย token ใช้ครั้งเดียว) =====
Route::get('/account/set-password/{token}', [PasswordSetupController::class, 'show'])
    ->where('token', '[A-Fa-f0-9]{64}')
    ->middleware('throttle:20,1,account-password-setup-show')
    ->name('account.password-setup.show');
Route::post('/account/set-password/{token}', [PasswordSetupController::class, 'store'])
    ->where('token', '[A-Fa-f0-9]{64}')
    ->middleware('throttle:5,1,account-password-setup-store')
    ->name('account.password-setup.store');
Route::get('/account/set-password-complete', [PasswordSetupController::class, 'complete'])
    ->name('account.password-setup.complete');

// เส้นทางเดิมยังใช้ได้สำหรับลิงก์ Organizer ที่ส่งไปก่อนหน้า
Route::get('/organizer/set-password/{token}', [PasswordSetupController::class, 'show'])
    ->where('token', '[A-Fa-f0-9]{64}')
    ->middleware('throttle:20,1,organizer-password-setup-show')
    ->name('organizer.password-setup.show');
Route::post('/organizer/set-password/{token}', [PasswordSetupController::class, 'store'])
    ->where('token', '[A-Fa-f0-9]{64}')
    ->middleware('throttle:5,1,organizer-password-setup-store')
    ->name('organizer.password-setup.store');
Route::get('/organizer/set-password-complete', [PasswordSetupController::class, 'complete'])
    ->name('organizer.password-setup.complete');

// ===== ลืมรหัสผ่าน: ส่งรหัส 6 หลักทางอีเมล → ยืนยันรหัส → ตั้งรหัสผ่านใหม่ (เฉพาะคนที่ยังไม่ได้เข้าสู่ระบบ) =====
// ทุกขั้นเป็นหน้าต่างใน user/partials/auth-modals: GET /forgot, /verify, /reset (ลิงก์เดิม) พาไปหน้าแรกพร้อมเปิดหน้าต่างขั้นนั้น
// throttle:จำนวนครั้ง,นาที,ชื่อ – ใส่ชื่อแยกแต่ละ route ไม่งั้นทุก route ที่ใช้ throttle จะนับรวมกันต่อ IP
Route::middleware('role:GUEST')
    ->prefix('password')
    ->name('password.')
    ->controller(PasswordResetController::class)
    ->group(function () {
        Route::get('/forgot', 'showForgot')->name('forgot');
        Route::post('/forgot', 'sendCode')->middleware('throttle:5,1,pw-send')->name('send');
        Route::get('/verify', 'showVerify')->name('verify');
        Route::post('/verify', 'verifyCode')->middleware('throttle:10,1,pw-check')->name('check');
        Route::post('/resend', 'resend')->middleware('throttle:3,1,pw-resend')->name('resend');
        Route::get('/reset', 'showReset')->name('reset');
        Route::post('/reset', 'reset')->middleware('throttle:5,1,pw-update')->name('update');
    });

// ===== หลังบ้าน =====
require __DIR__.'/organizer.php';
require __DIR__.'/admin.php';
require __DIR__.'/staff.php';
