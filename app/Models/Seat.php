<?php

/**
 * Seat
 * ที่นั่ง (ตาราง seat)
 * Author :
 * Created :
 * Updated : 11/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Models;

use App\Services\SeatRealtime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Seat extends Model
{
    protected $table = 'seat';
    protected $primaryKey = 's_id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    // Booking Status Enumerations (seat.seat_booking_status ตาม schema 3.5.1)
    public const STATUS_AVAILABLE = 'AVAILABLE';
    public const STATUS_LOCKED    = 'LOCKED';
    public const STATUS_SOLD      = 'SOLD';
    public const STATUS_CHECKED_IN = 'CheckedIn';
    public const STATUS_SUSPENDED = 'SUSPENDED';

    // Seat Status Enumerations (seat.seat_status สถานะตัวที่นั่งเอง ไม่เกี่ยวกับการจอง ตาม schema 3.5.1)
    public const SEAT_AVAILABLE   = 'AVAILABLE';
    public const SEAT_UNAVAILABLE = 'UNAVAILABLE';
    public const SEAT_DAMAGED     = 'DAMAGED';

    // สถานะที่นั่งสำหรับแสดงผลบนผังที่นั่ง (ไม่ได้เก็บใน DB ได้จาก displayStatus())
    public const DISPLAY_AVAILABLE = 'AVAILABLE';
    public const DISPLAY_LOCKED    = 'LOCKED';
    public const DISPLAY_SOLD      = 'SOLD';
    public const DISPLAY_DISABLED  = 'DISABLED';

    protected $fillable = [
        's_zone_id',
        'row',
        'number',
        'seat_booking_status',
        'seat_status',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'number'     => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // ==========================================
    // Methods from Specification
    // ==========================================

    /**
     * label()
     * ชื่อที่นั่งสำหรับแสดงผล (แถว + เลขที่นั่ง เช่น A1)
     *
     * @return string ข้อความตามที่อธิบายข้างต้น
     */
    public function label(): string
    {
        return $this->row . $this->number;
    }

    /**
     * displayStatus($isHeld)
     * สถานะที่นั่งสำหรับแสดงผลบนผังที่นั่ง คำนวณจาก seat_status + seat_booking_status + ล็อกใน Redis
     * ที่นั่งที่ใช้ไม่ได้ (seat_status ไม่ใช่ AVAILABLE) = DISABLED, SOLD และ CheckedIn = SOLD,
     * AVAILABLE ที่ถูกล็อกรอชำระเงินใน Redis หรือ LOCKED (ข้อมูลเก่า) = LOCKED, AVAILABLE = AVAILABLE ส่วนที่เหลือ (เช่น SUSPENDED) = DISABLED
     *
     * @param bool $isHeld ที่นั่งนี้ถูกล็อกรอชำระเงินใน Redis หรือไม่ (ได้จาก SeatLockService::heldSeatIds)
     * @return string ค่า Seat::DISPLAY_* ตามที่อธิบายข้างต้น
     */
    public function displayStatus(bool $isHeld = false): string
    {
        if (strtoupper((string) $this->seat_status) !== self::SEAT_AVAILABLE) {
            return self::DISPLAY_DISABLED;
        }

        return match (strtoupper((string) $this->seat_booking_status)) {
            self::STATUS_SOLD, strtoupper(self::STATUS_CHECKED_IN) => self::DISPLAY_SOLD,
            self::STATUS_LOCKED => self::DISPLAY_LOCKED,
            self::STATUS_AVAILABLE => $isHeld ? self::DISPLAY_LOCKED : self::DISPLAY_AVAILABLE,
            default => self::DISPLAY_DISABLED,
        };
    }

    /**
     * lockSeat()
     * ล็อกที่นั่งชั่วคราวระหว่างการจอง (locked) — ระบบจองไม่ได้เรียกแล้ว ล็อกรอชำระเงินเก็บใน Redis (SeatLockService)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function lockSeat(): void
    {
        $this->update(['seat_booking_status' => self::STATUS_LOCKED]);
        SeatRealtime::seatChanged($this);
    }

    /**
     * unlockSeat()
     * ปลดล็อกที่นั่งกลับเป็น available เมื่อยกเลิกหรือหมดเวลา
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function unlockSeat(): void
    {
        $this->update(['seat_booking_status' => self::STATUS_AVAILABLE]);
        SeatRealtime::seatChanged($this);
    }

    /**
     * confirmSeat()
     * ยืนยันที่นั่งหลังชำระเงินสำเร็จ (sold)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function confirmSeat(): void
    {
        $this->update(['seat_booking_status' => self::STATUS_SOLD]);
        SeatRealtime::seatChanged($this);
    }

    // ==========================================
    // Relationships
    // ==========================================

    /**
     * zone()
     * ความสัมพันธ์กับโซนของที่นั่ง
     *
     * @return BelongsTo Zone
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 's_zone_id', 'z_id');
    }

    /**
     * bookingSeats()
     * ความสัมพันธ์กับรายการจองของที่นั่ง
     *
     * @return HasMany BookingSeat
     */
    public function bookingSeats(): HasMany
    {
        return $this->hasMany(BookingSeat::class, 'bs_seat_id', 's_id');
    }

    /**
     * ticket()
     * ความสัมพันธ์กับบัตรที่ยังใช้ได้ (status = valid) ของที่นั่ง ที่นั่งหนึ่งมีบัตร valid ได้ใบเดียว
     *
     * @return HasOne Ticket
     */
    public function ticket(): HasOne
    {
        return $this->hasOne(Ticket::class, 't_seat_id', 's_id')->where('status', Ticket::STATUS_VALID);
    }

    /**
     * tickets()
     * ความสัมพันธ์กับบัตรทั้งหมดของที่นั่ง รวมบัตรที่ถูกยกเลิก/ออกใหม่แทน
     *
     * @return HasMany Ticket
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 't_seat_id', 's_id');
    }

    /**
     * seatLockLogs()
     * ความสัมพันธ์กับประวัติการล็อกที่นั่ง
     *
     * @return HasMany SeatLockLog
     */
    public function seatLockLogs(): HasMany
    {
        return $this->hasMany(SeatLockLog::class, 'sll_seat_id', 's_id');
    }
}
