<?php

/**
 * StaffAccountService
 * จัดการบัญชี Staff ได้แก่ สร้างบัญชี กำหนดสิทธิ์คอนเสิร์ต รีเซ็ตรหัสผ่าน และระงับบัญชี
 * Author : 67160440 ณิชาภัทร ขุนทอง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160440 ณิชาภัทร ขุนทอง
 */

namespace App\Services;

use App\Models\AppUser;
use App\Models\Staff;
use App\Models\StaffConcert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class StaffAccountService
{
    /**
     * create($organizerId, $organizationId, $username, $password)
     * สร้างบัญชี Staff ใหม่ในองค์กรของ Organizer
     *
     * @param int $organizerId รหัส Organizer ที่ login อยู่ (ผู้สร้าง)
     * @param int $organizationId รหัสองค์กรของ Organizer
     * @param string $username ชื่อผู้ใช้
     * @param string $password รหัสผ่านแบบตรง (จะถูกแฮชก่อนบันทึก)
     * @return Staff บัญชี Staff ที่สร้างแล้ว
     */
    public function create(int $organizerId, int $organizationId, string $username, string $password): Staff
    {
        $staff = new Staff();
        $staff->username = $username;
        $staff->password_hash = Hash::make($password);
        $staff->u_organization_id = $organizationId;
        $staff->u_created_by_app_user_id = $organizerId;
        $staff->account_status = AppUser::STATUS_ACTIVE;
        $staff->save();

        return $staff;
    }

    /**
     * syncConcerts($staff, $concertIds)
     * ปรับสิทธิ์คอนเสิร์ตของ Staff ให้ตรงกับรายการที่เลือก โดยไม่ลบแถวเดิมเพื่อเก็บประวัติ
     *
     * @param Staff $staff Staff ที่ต้องการปรับสิทธิ์
     * @param array $concertIds รหัสคอนเสิร์ตที่ติ๊กเลือก (ว่างได้)
     * @return void
     */
    public function syncConcerts(Staff $staff, array $concertIds): void
    {
        $selectedIds = array_map('intval', $concertIds);

        DB::transaction(function () use ($staff, $selectedIds) {
            $activeIds = StaffConcert::where('sc_staff_id', $staff->getKey())
                ->where('status', StaffConcert::STATUS_ACTIVE)
                ->pluck('sc_concert_id')
                ->map(fn ($concertId) => (int) $concertId)
                ->all();

            $idsToGrant = array_diff($selectedIds, $activeIds);
            $idsToRevoke = array_diff($activeIds, $selectedIds);

            /* --- Start: Grant (สร้างหรือเปิดสิทธิ์เดิมกลับมา) --- */
            $grantData = [];
            foreach ($idsToGrant as $concertId) {
                $grantData[$concertId] = [
                    'status' => StaffConcert::STATUS_ACTIVE,
                    'assigned_at' => now(),
                    'revoked_at' => null,
                ];
            }
            if ($grantData !== []) {
                $staff->concerts()->syncWithoutDetaching($grantData);
            }
            /* --- End: Grant --- */

            /* --- Start: Revoke (ปรับเป็น status = 0 ไม่ลบแถว) --- */
            if ($idsToRevoke !== []) {
                $staff->concerts()->updateExistingPivot($idsToRevoke, [
                    'status' => StaffConcert::STATUS_REVOKED,
                    'revoked_at' => now(),
                ]);
            }
            /* --- End: Revoke --- */
        });
    }

    /**
     * resetPassword($staff, $password)
     * เปลี่ยนรหัสผ่านและล้าง remember_token เพื่อให้เครื่องที่จำการ login ไว้ต้อง login ใหม่
     *
     * @param Staff $staff Staff ที่ต้องการรีเซ็ตรหัสผ่าน
     * @param string $password รหัสผ่านใหม่แบบตรง (จะถูกแฮชก่อนบันทึก)
     * @return void
     */
    public function resetPassword(Staff $staff, string $password): void
    {
        $staff->password_hash = Hash::make($password);
        $staff->remember_token = null;
        $staff->save();
    }

    /**
     * setStatus($staff, $isSuspended)
     * ระงับหรือปลดระงับบัญชี Staff ถ้าระงับจะล้าง remember_token ด้วย
     *
     * @param Staff $staff Staff ที่ต้องการเปลี่ยนสถานะ
     * @param bool $isSuspended true = ระงับบัญชี, false = ปลดระงับบัญชี
     * @return void
     */
    public function setStatus(Staff $staff, bool $isSuspended): void
    {
        $staff->account_status = $isSuspended ? AppUser::STATUS_BANNED : AppUser::STATUS_ACTIVE;

        if ($isSuspended) {
            $staff->remember_token = null;
        }

        $staff->save();
    }
}
