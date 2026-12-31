<?php

/**
 * UserManagementService
 * จัดการการดึงรายชื่อผู้ใช้ ค้นหา กรองตามบทบาท และแบ่งหน้าสำหรับหน้าจัดการผู้ใช้ของ Admin
 * Author : 67160282 คมชาญ ปุเรตัง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

namespace App\Services;

use App\Models\AppUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class UserManagementService
{
    public const PER_PAGE = 10;
    public const MAX_SEARCH_LENGTH = 120;

    private const ROLE_FILTER_MAP = [
        'customer'  => AppUser::ROLE_CUSTOMER,
        'organizer' => AppUser::ROLE_ORGANIZER,
        'admin'     => AppUser::ROLE_ADMIN,
        'staff'     => AppUser::ROLE_STAFF,
    ];

    /**
     * roleOptions()
     * คืนรายการตัวเลือกบทบาทสำหรับ dropdown กรองผู้ใช้
     *
     * @return array<string, string> คู่ค่า filter key และชื่อที่แสดงบนหน้าจอ
     */
    public function roleOptions(): array
    {
        return [
            ''          => 'ทุกบทบาท',
            'customer'  => 'Customer',
            'organizer' => 'Organizer',
            'admin'     => 'Admin',
            'staff'     => 'Staff',
        ];
    }

    /**
     * normalizeSearchQuery($query)
     * ตัดช่องว่างหัวท้ายและจำกัดความยาวคำค้นหาไม่เกิน 120 ตัวอักษร
     *
     * @param string|null $query คำค้นหาจาก query string
     * @return string คำค้นหาที่ผ่านการจัดรูปแบบแล้ว
     */
    public function normalizeSearchQuery(?string $query): string
    {
        $trimmed = trim((string) $query);

        return mb_substr($trimmed, 0, self::MAX_SEARCH_LENGTH);
    }

    /**
     * normalizeRoleFilter($role)
     * ตรวจสอบค่าตัวกรองบทบาทให้ตรงกับรายการที่รองรับ
     *
     * @param string|null $role ค่าบทบาทจาก query string
     * @return string ค่าตัวกรองที่ถูกต้อง หรือสตริงว่างหากหมายถึงทุกบทบาท
     */
    public function normalizeRoleFilter(?string $role): string
    {
        $normalized = strtolower(trim((string) $role));

        return array_key_exists($normalized, self::ROLE_FILTER_MAP) ? $normalized : '';
    }

    /**
     * paginate($filters)
     * ดึงรายชื่อผู้ใช้พร้อมข้อมูลองค์กร รองรับการค้นหา กรองบทบาท และแบ่งหน้าละ 10 รายการ
     *
     * @param array<string, mixed> $filters เงื่อนไขค้นหาและกรอง (q, role)
     * @return LengthAwarePaginator รายการผู้ใช้ในหน้าปัจจุบันพร้อม query string
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $searchQuery = $this->normalizeSearchQuery(isset($filters['q']) ? (string) $filters['q'] : null);
        $roleFilter = $this->normalizeRoleFilter(isset($filters['role']) ? (string) $filters['role'] : null);
        $mappedRole = self::ROLE_FILTER_MAP[$roleFilter] ?? null;

        return AppUser::query()
            ->with('organization')
            ->when($searchQuery !== '', function (Builder $query) use ($searchQuery): void {
                $this->applySearchFilter($query, $searchQuery);
            })
            ->when($mappedRole !== null, function (Builder $query) use ($mappedRole): void {
                $query->where('role', $mappedRole);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('u_id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * applySearchFilter($query, $searchQuery)
     * เพิ่มเงื่อนไขค้นหาด้วย LIKE ในชื่อ นามสกุล ชื่อเต็ม อีเมล เบอร์โทร username และชื่อองค์กร
     *
     * @param Builder $query ตัวสร้างคำสั่ง query ของ AppUser
     * @param string $searchQuery คำค้นหาที่ผ่านการ trim และจำกัดความยาวแล้ว
     * @return void ไม่มีค่าส่งกลับ
     */
    private function applySearchFilter(Builder $query, string $searchQuery): void
    {
        $likePattern = '%' . $searchQuery . '%';
        $fullNameExpression = DB::getDriverName() === 'sqlite'
            ? "COALESCE(first_name, '') || ' ' || COALESCE(last_name, '')"
            : "CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))";

        $query->where(function (Builder $nestedQuery) use ($likePattern, $fullNameExpression): void {
            $nestedQuery->where('first_name', 'like', $likePattern)
                ->orWhere('last_name', 'like', $likePattern)
                ->orWhereRaw($fullNameExpression . ' LIKE ?', [$likePattern])
                ->orWhere('email', 'like', $likePattern)
                ->orWhere('phone', 'like', $likePattern)
                ->orWhere('username', 'like', $likePattern)
                ->orWhereHas('organization', function (Builder $organizationQuery) use ($likePattern): void {
                    $organizationQuery->where('name', 'like', $likePattern);
                });
        });
    }
}
