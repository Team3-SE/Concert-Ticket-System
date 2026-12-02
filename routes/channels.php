<?php

/**
 * channels.php
 * สิทธิ์เข้าฟังช่อง Real-time:
 * - concert.{id}.sales (private) ต้องเป็น ORGANIZER ขององค์กรเจ้าของคอนเสิร์ต
 * - concert.{id}.bookings.{bookingId} (private) ต้องเป็นเจ้าของการจองนั้น และการจองอยู่ในคอนเสิร์ตนั้น
 * - concert.{id}.zones.{zoneId} เป็นช่องสาธารณะ (ไม่มีข้อมูลส่วนตัว) ไม่ต้องตรวจสิทธิ์
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย (ช่องแบบ concert.{id}.<ชื่อ>: sales ของผู้จัด, bookings ของเจ้าของการจอง)
 */

use App\Models\Booking;
use App\Models\Concert;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('concert.{concertId}.sales', function ($user, int $concertId): bool {
    if (! method_exists($user, 'isOrganizer') || ! $user->isOrganizer() || ! $user->u_organization_id) {
        return false;
    }

    return Concert::query()
        ->whereKey($concertId)
        ->where('c_organization_id', $user->u_organization_id)
        ->exists();
});

Broadcast::channel('concert.{concertId}.bookings.{bookingId}', function ($user, int $concertId, int $bookingId): bool {
    return Booking::query()
        ->whereKey($bookingId)
        ->where('b_user_id', $user->u_id)
        ->whereHas('zone', fn ($zone) => $zone->where('z_concert_id', $concertId))
        ->exists();
});
