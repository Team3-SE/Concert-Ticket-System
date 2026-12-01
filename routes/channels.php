<?php

/**
 * routes/channels.php
 * กำหนดสิทธิ์การรับ event ผ่าน private broadcast channel
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

use App\Models\AppUser;
use App\Models\Booking;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('booking.{bookingId}', function (AppUser $user, int $bookingId): bool {
    return Booking::query()
        ->whereKey($bookingId)
        ->where('b_user_id', $user->u_id)
        ->exists();
});