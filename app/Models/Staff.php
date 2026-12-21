<?php

/**
 * Staff
 * พนักงานตรวจบัตร (AppUser ที่ role = STAFF)
 * Author :
 * Created :
 * Updated : 27/11/2569 67160292 ธีรเมธ พลสาย
 * Updated : 13/12/2569 67160440 ณิชาภัทร ขุนทอง
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Staff extends AppUser
{
    public function concertAssignments(): HasMany
    {
        return $this->hasMany(StaffConcert::class, 'sc_staff_id', 'u_id');
    }

    /**
     * คอนเสิร์ตทั้งหมดที่เคยได้รับมอบหมาย
     */
    public function concerts(): BelongsToMany
    {
        return $this->belongsToMany(
            Concert::class,
            'staff_concert',
            'sc_staff_id',
            'sc_concert_id',
            'u_id',
            'c_id'
        )->withPivot([
            'status',
            'assigned_at',
            'revoked_at',
        ]);
    }

    /**
     * คอนเสิร์ตที่เจ้าหน้าที่ได้รับสิทธิ์อยู่ในปัจจุบัน
     */
    public function activeConcerts(): BelongsToMany
    {
        return $this->concerts()
            ->wherePivot('status', StaffConcert::STATUS_ACTIVE)
            ->whereNull('concert.deleted_at');
    }


    /**
     * boot()
     * กำหนดให้ query เฉพาะผู้ใช้ role STAFF และตั้ง role ให้อัตโนมัติเมื่อสร้าง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope('role', function (Builder $builder) {
            $builder->where('role', self::ROLE_STAFF);
        });

        static::creating(function ($model) {
            $model->role = self::ROLE_STAFF;
        });
    }

    // ==========================================
    // Methods from Specification
    // ==========================================
    // TODO: Create method scanTicketQR
}
