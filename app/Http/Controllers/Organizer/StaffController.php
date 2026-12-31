<?php

/**
 * StaffController
 * จัดการหน้าเจ้าหน้าที่ของ Organizer ได้แก่ ดูรายการ เพิ่มบัญชี กำหนดคอนเสิร์ต รีเซ็ตรหัสผ่าน และระงับบัญชี
 * Author : 67160440 ณิชาภัทร ขุนทอง
 * Created : 09/12/2569
 * Updated : 21/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\AssignStaffConcertsRequest;
use App\Http\Requests\Organizer\ResetStaffPasswordRequest;
use App\Http\Requests\Organizer\StoreStaffRequest;
use App\Models\AppUser;
use App\Models\Concert;
use App\Models\Staff;
use App\Services\StaffAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

class StaffController extends Controller
{
    private const PER_PAGE = 10;

    private const STATUS_FILTER_ALL = 'all';
    private const STATUS_FILTER_ACTIVE = 'active';
    private const STATUS_FILTER_BANNED = 'banned';

    public function __construct(private readonly StaffAccountService $staffAccountService)
    {
    }

    /**
     * index(Request $request)
     * แสดงรายการ Staff ขององค์กร (บัญชีที่สร้างล่าสุดขึ้นก่อน) พร้อมค้นหา กรองสถานะ และแบ่งหน้า
     *
     * @param Request $request คำขอที่อาจมี search (คำค้น) และ status (all|active|banned)
     * @return View หน้า organizer.staff.index (staffs, filters, statusOptions, isFiltering, concertOptions)
     */
    public function index(Request $request): View
    {
        $organizationId = $request->user()->u_organization_id;
        $keyword = trim((string) $request->query('search', ''));
        $statusFilter = $this->normalizeStatusFilter((string) $request->query('status', self::STATUS_FILTER_ALL));

        $staffQuery = Staff::query()
            ->where('u_organization_id', $organizationId)
            ->with('concertAssignments.concert')
            ->orderByDesc('u_id');

        /* --- Start: Search by name, username, email or concert name --- */
        if ($keyword !== '') {
            $likeKeyword = '%' . addcslashes($keyword, '\\%_') . '%';
            $staffQuery->where(function ($query) use ($likeKeyword) {
                $query->where('username', 'like', $likeKeyword)
                    ->orWhere('first_name', 'like', $likeKeyword)
                    ->orWhere('last_name', 'like', $likeKeyword)
                    ->orWhere('email', 'like', $likeKeyword)
                    ->orWhereHas('concertAssignments.concert', function ($concertQuery) use ($likeKeyword) {
                        $concertQuery->where('name', 'like', $likeKeyword);
                    });
            });
        }
        /* --- End: Search by name, username, email or concert name --- */

        if ($statusFilter === self::STATUS_FILTER_ACTIVE) {
            $staffQuery->where('account_status', AppUser::STATUS_ACTIVE);
        } elseif ($statusFilter === self::STATUS_FILTER_BANNED) {
            $staffQuery->where('account_status', AppUser::STATUS_BANNED);
        }

        $staffs = $staffQuery->paginate(self::PER_PAGE)->withQueryString();

        // คอนเสิร์ตทั้งหมดขององค์กรสำหรับ popup เลือกคอนเสิร์ต (Concert ใช้ SoftDeletes จึงไม่รวมที่ถูกลบ)
        $concertOptions = Concert::query()
            ->where('c_organization_id', $organizationId)
            ->orderBy('event_datetime')
            ->get()
            ->map(fn (Concert $concert) => [
                'id' => $concert->c_id,
                'name' => $concert->name ?? 'คอนเสิร์ต',
                'date' => $concert->event_datetime?->format('d/m/Y') ?? '',
            ])
            ->all();

        $selectedStatus = $statusFilter === self::STATUS_FILTER_ALL ? '' : $statusFilter;

        return view('organizer.staff.index', [
            'staffs' => $staffs,
            'filters' => ['search' => $keyword, 'status' => $selectedStatus],
            'statusOptions' => [
                self::STATUS_FILTER_ACTIVE => 'ปกติ',
                self::STATUS_FILTER_BANNED => 'ถูกระงับบัญชี',
            ],
            'isFiltering' => $keyword !== '' || $selectedStatus !== '',
            'concertOptions' => $concertOptions,
        ]);
    }

    /**
     * store(StoreStaffRequest $request)
     * สร้างบัญชี Staff ใหม่ในองค์กรของ Organizer
     *
     * @param StoreStaffRequest $request ข้อมูลที่ผ่านการตรวจสอบแล้ว (username, password)
     * @return RedirectResponse กลับหน้ารายการพร้อมข้อความสำเร็จ
     */
    public function store(StoreStaffRequest $request): RedirectResponse
    {
        $organizer = $request->user();

        $this->staffAccountService->create(
            $organizer->getKey(),
            $organizer->u_organization_id,
            $request->validated('username'),
            $request->validated('password')
        );

        return $this->redirectWithSuccess('เพิ่มบัญชี Staff เรียบร้อยแล้ว');
    }

    /**
     * updateConcerts(AssignStaffConcertsRequest $request, $staffId)
     * กำหนดคอนเสิร์ตที่ Staff ตรวจตั๋วได้
     *
     * @param AssignStaffConcertsRequest $request ข้อมูลที่ผ่านการตรวจสอบแล้ว (concert_ids)
     * @param int $staffId รหัส Staff
     * @return RedirectResponse กลับหน้ารายการพร้อมข้อความสำเร็จ
     */
    public function updateConcerts(AssignStaffConcertsRequest $request, int $staffId): RedirectResponse
    {
        $staff = $this->findOrganizationStaff($request, $staffId);

        $this->staffAccountService->syncConcerts($staff, $request->validated('concert_ids') ?? []);

        return $this->redirectWithSuccess('บันทึกสิทธิ์เข้าถึงคอนเสิร์ตเรียบร้อยแล้ว');
    }

    /**
     * resetPassword(ResetStaffPasswordRequest $request, $staffId)
     * รีเซ็ตรหัสผ่านของ Staff
     *
     * @param ResetStaffPasswordRequest $request ข้อมูลที่ผ่านการตรวจสอบแล้ว (password)
     * @param int $staffId รหัส Staff
     * @return RedirectResponse กลับหน้ารายการพร้อมข้อความสำเร็จ
     */
    public function resetPassword(ResetStaffPasswordRequest $request, int $staffId): RedirectResponse
    {
        $staff = $this->findOrganizationStaff($request, $staffId);

        $this->staffAccountService->resetPassword($staff, $request->validated('password'));

        return $this->redirectWithSuccess('รีเซ็ตรหัสผ่านเรียบร้อยแล้ว');
    }

    /**
     * updateStatus(Request $request, $staffId)
     * สลับสถานะบัญชี Staff ระหว่างปกติและถูกระงับ
     *
     * @param Request $request คำขอ PATCH
     * @param int $staffId รหัส Staff
     * @return RedirectResponse กลับหน้ารายการพร้อมข้อความสำเร็จ
     */
    public function updateStatus(Request $request, int $staffId): RedirectResponse
    {
        $staff = $this->findOrganizationStaff($request, $staffId);
        $willSuspend = $staff->account_status === AppUser::STATUS_ACTIVE;

        $this->staffAccountService->setStatus($staff, $willSuspend);

        return $this->redirectWithSuccess($willSuspend ? 'ระงับบัญชีเรียบร้อยแล้ว' : 'ปลดระงับบัญชีเรียบร้อยแล้ว');
    }

    /**
     * findOrganizationStaff(Request $request, $staffId)
     * ค้นหา Staff เฉพาะในองค์กรของ Organizer ที่ login อยู่ ถ้าไม่พบ (รวมถึงเป็นขององค์กรอื่น) ตอบ 404
     *
     * @param Request $request คำขอที่มีผู้ใช้ที่ login อยู่
     * @param int $staffId รหัส Staff
     * @return Staff Staff ขององค์กรนี้
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException หากไม่พบ Staff ในองค์กร (ถูกแปลงเป็น 404)
     */
    private function findOrganizationStaff(Request $request, int $staffId): Staff
    {
        return Staff::query()
            ->where('u_organization_id', $request->user()->u_organization_id)
            ->findOrFail($staffId);
    }

    /**
     * normalizeStatusFilter($status)
     * แปลงค่าตัวกรองสถานะที่รับมาให้เป็นค่าที่อนุญาต ถ้าไม่ถูกต้องใช้ all
     *
     * @param string $status ค่าตัวกรองจาก query string
     * @return string all, active หรือ banned
     */
    private function normalizeStatusFilter(string $status): string
    {
        $allowedFilters = [self::STATUS_FILTER_ACTIVE, self::STATUS_FILTER_BANNED];

        return in_array($status, $allowedFilters, true) ? $status : self::STATUS_FILTER_ALL;
    }

    /**
     * redirectWithSuccess($message)
     * redirect กลับหน้ารายการ Staff พร้อมข้อความสำเร็จ
     *
     * @param string $message ข้อความสำเร็จที่แสดงใน .bo-alert--ok ของ layouts.backoffice
     * @return RedirectResponse การ redirect ไป organizer.staff.index
     */
    private function redirectWithSuccess(string $message): RedirectResponse
    {
        return redirect()->route('organizer.staff.index')->with('status', $message);
    }
}
