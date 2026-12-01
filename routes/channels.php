<?php

/**
 * channels.php
 * สิทธิ์เข้าฟังช่อง Real-time: ช่องของผู้จัด (private) ต้องเป็น ORGANIZER ขององค์กรเจ้าของคอนเสิร์ต
 * ช่องผังที่นั่งของผู้ใช้ (concert.{id}.seats) เป็นช่องสาธารณะ ไม่ต้องตรวจสิทธิ์
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

use App\Models\Concert;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('organizer.concert.{concertId}', function ($user, int $concertId): bool {
    if (! method_exists($user, 'isOrganizer') || ! $user->isOrganizer() || ! $user->u_organization_id) {
        return false;
    }

    return Concert::query()
        ->whereKey($concertId)
        ->where('c_organization_id', $user->u_organization_id)
        ->exists();
});
