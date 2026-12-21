<?php

/**
 * Staff
 * พนักงานตรวจบัตร (AppUser ที่ role = STAFF)
 * Author :
 * Created :
 * Updated : 21/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Staff extends AppUser
{
    /* จำนวนป้ายชื่อคอนเสิร์ตที่แสดงในตารางหน้าจัดการเจ้าหน้าที่ ที่เหลือแสดงเป็น +N */
    public const VISIBLE_CONCERT_TAGS = 4;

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
     * activeConcertIds()
     * รหัสคอนเสิร์ตที่ Staff ได้รับสิทธิ์อยู่ (อ่านจาก concertAssignments ที่โหลดมาแล้ว) ใช้ติ๊กใน popup เลือกคอนเสิร์ต
     *
     * @return array รหัสคอนเสิร์ต
     */
    public function activeConcertIds(): array
    {
        return $this->concertAssignments
            ->where('status', StaffConcert::STATUS_ACTIVE)
            ->pluck('sc_concert_id')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * activeConcertNames()
     * ชื่อคอนเสิร์ตที่ Staff ได้รับสิทธิ์อยู่ ไม่ซ้ำกัน (คอนเสิร์ตที่ถูกลบแสดงเป็น "คอนเสิร์ต #id")
     *
     * @return Collection ชื่อคอนเสิร์ต
     */
    public function activeConcertNames(): Collection
    {
        return $this->concertAssignments
            ->where('status', StaffConcert::STATUS_ACTIVE)
            ->map(fn (StaffConcert $assignment) => $assignment->concert?->name ?? 'คอนเสิร์ต #' . $assignment->sc_concert_id)
            ->unique()
            ->values();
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
