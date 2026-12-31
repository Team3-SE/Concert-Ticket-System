<?php

/**
 * AuditLog
 * ประวัติการใช้งานระบบ (ตาราง audit_log)
 * Author :
 * Created :
 * Updated : 23/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class AuditLog extends Model
{
    /* ประเภท log ตามเอกสารออกแบบ (คอลัมน์ type) */
    public const TYPE_TICKET_VALIDATION_AND_REISSUE = 'TicketValidationAndReissue';
    public const TYPE_SYSTEM_ANOMALY_AND_FRAUD      = 'SystemAnomalyAndFraud';

    protected $table = 'audit_log';
    protected $primaryKey = 'al_id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    // schema 3.4.2: คอลัมน์ action (int) เปลี่ยนเป็น type (varchar)
    protected $fillable = [
        'al_user_id',
        'type',
        'created_at',
        'ip_address',
        'metadata_details',
    ];

    protected $casts = [
        'created_at'       => 'datetime',
        'metadata_details' => 'array',
    ];

    // ==========================================
    // Methods from Specification
    // ==========================================

    /**
     * record($type, $details, $actor, $ipAddress)
     * บันทึกประวัติการใช้งาน 1 แถว: ผู้ทำรายการ (ค่าเริ่มต้น = ผู้ใช้ที่เข้าสู่ระบบ), IP ของคำขอ และรายละเอียดเป็น JSON
     * ตัวอย่าง: AuditLog::record(AuditLog::TYPE_TICKET_VALIDATION_AND_REISSUE, ['action' => 'ticket_reissued', ...])
     *
     * @param string $type ประเภท log (ต้องตรงกับ CHECK constraint ของตาราง audit_log)
     * @param array $details รายละเอียดที่เก็บใน metadata_details
     * @param AppUser|int|null $actor ผู้ทำรายการ เป็น AppUser หรือ u_id ก็ได้ (ไม่ส่ง = ผู้ใช้ที่เข้าสู่ระบบ)
     * @param string|null $ipAddress IP ผู้ทำรายการ (ไม่ส่ง = IP ของคำขอปัจจุบัน)
     * @return static แถว log ที่บันทึกแล้ว
     */
    public static function record(string $type, array $details = [], AppUser|int|null $actor = null, ?string $ipAddress = null): static
    {
        $userId = $actor instanceof AppUser ? (int) $actor->getKey() : ($actor ?? Auth::id());

        return static::query()->create([
            'al_user_id'       => $userId,
            'type'             => $type,
            'created_at'       => now(),
            'ip_address'       => $ipAddress ?? (app()->runningInConsole() ? null : request()->ip()),
            'metadata_details' => $details,
        ]);
    }

    /**
     * getDetails()
     * สรุปรายละเอียดของ log (ประเภท เวลา IP และ metadata)
     *
     * @return string ข้อความตามที่อธิบายข้างต้น
     */
    public function getDetails(): string
    {
        return trim("type: {$this->type} | at: {$this->created_at} | ip: {$this->ip_address} | metadata: " . json_encode($this->metadata_details));
    }

    // ==========================================
    // Relationships
    // ==========================================

    /**
     * user()
     * ความสัมพันธ์กับผู้ใช้ที่ทำรายการ
     *
     * @return BelongsTo AppUser
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'al_user_id', 'u_id');
    }
}
