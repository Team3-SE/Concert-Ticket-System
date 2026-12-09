<?php

/**
 * AuditLog
 * ประวัติการใช้งานระบบ (ตาราง audit_log)
 * Author :
 * Created :
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class AuditLog extends Model
{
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
     * บันทึกประวัติการใช้งานลงตาราง audit_log พร้อมระบุผู้ดำเนินการ เวลา และ IP อัตโนมัติ
     *
     * @param string $type ประเภทเหตุการณ์ (ต้องตรงกับ CHECK constraint ของตาราง audit_log)
     * @param array<string, mixed> $details รายละเอียดเพิ่มเติมในรูปแบบ array
     * @param AppUser|null $actor ผู้ดำเนินการ (ถ้าไม่ส่งจะใช้ผู้ใช้ที่เข้าสู่ระบบอยู่)
     * @param string|null $ipAddress หมายเลข IP ของผู้ดำเนินการ (ถ้าไม่ส่งจะดึงจาก request)
     * @return self รายการ AuditLog ที่ถูกบันทึก
     */
    public static function record(
        string $type,
        array $details,
        ?AppUser $actor = null,
        ?string $ipAddress = null
    ): self {
        $resolvedActor = $actor;
        if ($resolvedActor === null) {
            $authenticatedUser = Auth::user();
            if ($authenticatedUser instanceof AppUser) {
                $resolvedActor = $authenticatedUser;
            }
        }

        return self::query()->create([
            'al_user_id'       => $resolvedActor?->getKey(),
            'type'             => $type,
            'created_at'       => now(),
            'ip_address'       => $ipAddress ?? request()?->ip(),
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
