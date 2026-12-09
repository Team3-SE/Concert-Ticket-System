<?php

/**
 * routes/buyers.php
 * หน้ารายการผู้ซื้อตั๋วของ Organizer: ทุก route ขึ้นต้น /organizer/buyers ชื่อขึ้นต้น organizer.buyers. ต้อง login และ role = ORGANIZER
 * โหลดจาก routes/web.php (ชื่อ organizer.buyers.index ผูกกับเมนูใน sidebar ไว้แล้ว เมนูจะกดได้เอง)
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา
 */

use App\Http\Controllers\Organizer\BuyerController;
use Illuminate\Support\Facades\Route;

Route::prefix('organizer/buyers')
    ->name('organizer.buyers.')
    ->middleware(['auth', 'role:ORGANIZER'])
    ->group(function () {
        // ตารางผู้ซื้อตั๋ว: เลือกคอนเสิร์ต ค้นหา กรองโซน/สถานะ แบ่งหน้า
        Route::get('/', [BuyerController::class, 'index'])->name('index');
    });
