<?php

/**
 * AccountStatusService
 * บริการกลางสำหรับระงับและปลดระงับบัญชีผู้ใช้ พร้อมตรวจสิทธิ์และบันทึกประวัติลง audit_log
 * Author : 67160282 คมชาญ ปุเรตัง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

namespace App\Services;

use App\Models\AppUser;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountStatusService
{
    public const AUDIT_TYPE_USER_MANAGEMENT = 'UserManagement';
    public const ACTION_SUSPENDED = 'account_suspended';
    public const ACTION_ACTIVATED = 'account_activated';

    /**
     * suspend($target, $actor, $reason, $auditType, $context, $ipAddress)
     * ระงับบัญชีผู้ใช้เป้าหมายและบันทึกประวัติลง audit_log ภายใน transaction
     *
     * @param AppUser $target บัญชีผู้ใช้เป้าหมายที่ต้องการระงับ
     * @param AppUser $actor ผู้ดูแลระบบที่ดำเนินการ
     * @param string $reason เหตุผลการระงับบัญชี
     * @param string $auditType ประเภท audit log
     * @param array<string, mixed> $context ข้อมูลบริบทเพิ่มเติมสำหรับ metadata_details
     * @param string|null $ipAddress IP ของผู้ดำเนินการ (ถ้าไม่ส่งจะดึงจาก request)
     * @return AppUser ข้อมูลผู้ใช้ล่าสุดหลังอัปเดตสถานะ
     * @throws ValidationException หากบัญชีเป้าหมายเป็น Admin บัญชีตัวเอง หรือถูกระงับอยู่แล้ว
     */
    public function suspend(
        AppUser $target,
        AppUser $actor,
        string $reason,
        string $auditType = self::AUDIT_TYPE_USER_MANAGEMENT,
        array $context = [],
        ?string $ipAddress = null
    ): AppUser {
        return $this->updateAccountStatus(
            (int) $target->getKey(),
            AppUser::STATUS_BANNED,
            $actor,
            $reason,
            $auditType,
            $context,
            $ipAddress
        );
    }

    /**
     * activate($target, $actor, $reason, $auditType, $context, $ipAddress)
     * ปลดระงับบัญชีผู้ใช้เป้าหมายและบันทึกประวัติลง audit_log ภายใน transaction
     *
     * @param AppUser $target บัญชีผู้ใช้เป้าหมายที่ต้องการปลดระงับ
     * @param AppUser $actor ผู้ดูแลระบบที่ดำเนินการ
     * @param string $reason เหตุผลการปลดระงับบัญชี
     * @param string $auditType ประเภท audit log
     * @param array<string, mixed> $context ข้อมูลบริบทเพิ่มเติมสำหรับ metadata_details
     * @param string|null $ipAddress IP ของผู้ดำเนินการ (ถ้าไม่ส่งจะดึงจาก request)
     * @return AppUser ข้อมูลผู้ใช้ล่าสุดหลังอัปเดตสถานะ
     * @throws ValidationException หากบัญชีเป้าหมายเป็น Admin บัญชีตัวเอง หรือใช้งานได้อยู่แล้ว
     */
    public function activate(
        AppUser $target,
        AppUser $actor,
        string $reason,
        string $auditType = self::AUDIT_TYPE_USER_MANAGEMENT,
        array $context = [],
        ?string $ipAddress = null
    ): AppUser {
        return $this->updateAccountStatus(
            (int) $target->getKey(),
            AppUser::STATUS_ACTIVE,
            $actor,
            $reason,
            $auditType,
            $context,
            $ipAddress
        );
    }

    /**
     * updateAccountStatus($targetUserId, $targetStatus, $actor, $reason, $auditType, $context, $ipAddress)
     * ล็อกแถวผู้ใช้ ตรวจเงื่อนไขความปลอดภัย อัปเดตสถานะบัญชี และเขียน audit_log
     *
     * @param int $targetUserId รหัสผู้ใช้เป้าหมาย
     * @param int $targetStatus สถานะบัญชีใหม่ (AppUser::STATUS_BANNED หรือ AppUser::STATUS_ACTIVE)
     * @param AppUser $actor ผู้ดำเนินการ
     * @param string $reason เหตุผลการเปลี่ยนสถานะ
     * @param string $auditType ประเภท audit log
     * @param array<string, mixed> $context ข้อมูลบริบทเพิ่มเติม
     * @param string|null $ipAddress IP ของผู้ดำเนินการ
     * @return AppUser ข้อมูลผู้ใช้ล่าสุดหลังอัปเดต
     * @throws ValidationException หากไม่ผ่านเงื่อนไขการเปลี่ยนสถานะ
     */
    private function updateAccountStatus(
        int $targetUserId,
        int $targetStatus,
        AppUser $actor,
        string $reason,
        string $auditType,
        array $context,
        ?string $ipAddress
    ): AppUser {
        $trimmedReason = trim($reason);

        return DB::transaction(function () use (
            $targetUserId,
            $targetStatus,
            $actor,
            $trimmedReason,
            $auditType,
            $context,
            $ipAddress
        ): AppUser {
            /* --- Start: Lock target user and validate business rules --- */
            $lockedTarget = AppUser::query()->lockForUpdate()->findOrFail($targetUserId);

            if ($lockedTarget->isAdmin() || (int) $lockedTarget->getKey() === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'status' => 'ไม่สามารถเปลี่ยนสถานะบัญชีผู้ดูแลระบบได้',
                ]);
            }

            if ($targetStatus === AppUser::STATUS_BANNED && $lockedTarget->isBanned()) {
                throw ValidationException::withMessages([
                    'status' => 'บัญชีนี้ถูกระงับอยู่แล้ว',
                ]);
            }

            if ($targetStatus === AppUser::STATUS_ACTIVE && $lockedTarget->isActive()) {
                throw ValidationException::withMessages([
                    'status' => 'บัญชีนี้ใช้งานได้อยู่แล้ว',
                ]);
            }
            /* --- End: Lock target user and validate business rules --- */

            $lockedTarget->update([
                'account_status' => $targetStatus,
                'updated_at'     => now(),
            ]);

            $action = $targetStatus === AppUser::STATUS_BANNED
                ? self::ACTION_SUSPENDED
                : self::ACTION_ACTIVATED;

            $metadata = array_merge(
                [
                    'action'         => $action,
                    'target_user_id' => $lockedTarget->getKey(),
                    'target_role'    => $lockedTarget->role,
                ],
                $context,
                [
                    'reason' => $trimmedReason,
                ]
            );

            AuditLog::record($auditType, $metadata, $actor, $ipAddress);

            return $lockedTarget->fresh();
        });
    }
}
