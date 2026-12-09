<?php

/**
 * OwnsConcerts
 * trait กลางสำหรับ controller ฝั่ง Organizer: จำกัดการค้นหาคอนเสิร์ตให้อยู่ในองค์กรของผู้ใช้ที่เข้าสู่ระบบ
 * ใช้แทน buildOwnedConcertQuery() ที่เคยเขียนซ้ำใน ConcertController และ ConcertManagementController
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา (ย้ายจาก Controllers/Organizer/Concerns มา app/Traits)
 */

namespace App\Traits;

use App\Models\Concert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

trait OwnsConcerts
{
    /**
     * organizationId()
     * รหัสองค์กรของผู้จัดที่เข้าสู่ระบบ (บัญชีที่ยังไม่ผูกองค์กรได้ 403)
     *
     * @return int รหัสองค์กร
     */
    protected function organizationId(): int
    {
        $organizationId = Auth::user()?->u_organization_id;

        abort_if(! $organizationId, 403, 'บัญชีผู้จัดยังไม่ได้ผูกกับองค์กร');

        return (int) $organizationId;
    }

    /**
     * ownedConcertQuery()
     * query คอนเสิร์ตที่เป็นขององค์กรผู้ใช้ปัจจุบัน
     *
     * @return Builder query ของคอนเสิร์ตในองค์กรผู้ใช้
     */
    protected function ownedConcertQuery(): Builder
    {
        return Concert::query()->where('c_organization_id', $this->organizationId());
    }

    /**
     * findOwnedConcert($concertId, $with)
     * หาคอนเสิร์ตขององค์กรผู้ใช้ ถ้าไม่พบหรือเป็นขององค์กรอื่นจะได้ 404
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param array $with ความสัมพันธ์ที่ต้องโหลดมาด้วย เช่น ['zones']
     * @return Concert คอนเสิร์ตที่พบ
     */
    protected function findOwnedConcert(int $concertId, array $with = []): Concert
    {
        return $this->ownedConcertQuery()->with($with)->findOrFail($concertId);
    }
}
