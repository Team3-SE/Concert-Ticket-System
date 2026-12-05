<?php

/**
 * SystemAnomaly
 * ความผิดปกติของระบบที่ตรวจพบ (ตาราง system_anomaly)
 * Author :
 * Created :
 * Updated : 30/11/2569 67160292 ธีรเมธ พลสาย
 * Updated : 03/12/2569 67160434 จิตฏิยากร โสภา
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SystemAnomaly extends Model
{
    // system_anomaly.type (schema 3.6.0)
    public const TYPE_PAYMENT_FRAUD_CARD_TESTING = 'PAYMENT_FRAUD_CARD_TESTING';
    public const TYPE_PAYMENT_AMOUNT_MISMATCH    = 'PAYMENT_AMOUNT_MISMATCH';   // ยอดที่ gateway แจ้งไม่ตรงกับ attempt
    public const TYPE_PAYMENT_LATE               = 'PAYMENT_LATE';              // เงินเข้าหลัง booking/attempt หมดอายุ
    public const TYPE_SEAT_HOARDING_ABUSE        = 'SEAT_HOARDING_ABUSE';

    // system_anomaly.status (schema 3.5.1)
    public const STATUS_UNRESOLVED   = 'UNRESOLVED';
    public const STATUS_INVESTIGATED = 'INVESTIGATED';
    public const STATUS_RESOLVED     = 'RESOLVED';

    protected $table = 'system_anomaly';
    protected $primaryKey = 'sa_id';   // schema 3.4.2: INT AUTO_INCREMENT (เดิมเป็น ULID)
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'sa_booking_id',
        'sa_managed_by_admin_id',
        'sa_caused_by_user_id',
        'type',
        'message',
        'status',
        'resolved_at',
        'acked_at',
        'resolve_reason',
        'anomaly_code',
        'detected_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
        'acked_at'    => 'datetime',
        'detected_at' => 'datetime',
    ];

    /**
     * booking()
     * ความสัมพันธ์กับการจองที่เกิดความผิดปกติ
     *
     * @return BelongsTo Booking
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'sa_booking_id', 'b_id');
    }

    /**
     * managedBy()
     * ความสัมพันธ์กับผู้ดูแลระบบที่จัดการรายการนี้
     *
     * @return BelongsTo AppUser
     */
    public function managedBy(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'sa_managed_by_admin_id', 'u_id');
    }

    /**
     * causedBy()
     * ความสัมพันธ์กับผู้ใช้ที่ทำให้เกิดความผิดปกติ
     *
     * @return BelongsTo AppUser
     */
    public function causedBy(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'sa_caused_by_user_id', 'u_id');
    }

    /**
     * attachments()
     * ความสัมพันธ์กับไฟล์แนบของรายการนี้
     *
     * @return HasMany AnomalyAttachment
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(AnomalyAttachment::class, 'aa_anomaly_id', 'sa_id');
    }

    /**
     * แปลงสถานะในฐานข้อมูลเป็น key ที่หน้า Admin ใช้
     *
     * @return string สถานะ unresolved, investigating หรือ resolved
     */
    public function displayStatus(): string
    {
        return match ($this->status) {
            self::STATUS_UNRESOLVED => 'unresolved',
            self::STATUS_INVESTIGATED => 'investigating',
            self::STATUS_RESOLVED => 'resolved',
            default => strtolower((string) $this->status),
        };
    }

    /**
     * คืนชื่อสถานะภาษาไทยสำหรับแสดงในหน้า Admin
     *
     * @return string ข้อความสถานะภาษาไทย
     */
    public function statusLabel(): string
    {
        return match ($this->displayStatus()) {
            'unresolved' => 'ยังไม่ได้แก้ไข',
            'investigating' => 'กำลังตรวจสอบ',
            'resolved' => 'แก้ไขแล้ว',
            default => 'ไม่ทราบสถานะ',
        };
    }

    /**
     * คืนชื่อประเภทปัญหาสำหรับแสดงในหน้า Admin
     *
     * @return string ชื่อประเภทปัญหา
     */
    public function issueTypeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_SEAT_HOARDING_ABUSE => 'Seat Hoarding Abuse',
            self::TYPE_PAYMENT_FRAUD_CARD_TESTING => 'Payment Fraud / Card Testing',
            self::TYPE_PAYMENT_AMOUNT_MISMATCH => 'Payment Amount Mismatch',
            self::TYPE_PAYMENT_LATE => 'Late Payment',
            default => $this->type,
        };
    }

    /**
     * จัดรูปแบบเวลาที่ตรวจพบเป็นปีพุทธศักราชสำหรับหน้า Admin
     *
     * @return string วันเวลา DD/MM/YYYY HH:mm:ss
     */
    public function formattedDetectedAt(): string
    {
        return $this->detected_at->copy()->addYears(543)->format('d/m/Y H:i:s');
    }
}
