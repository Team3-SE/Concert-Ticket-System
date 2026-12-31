<?php

/**
 * UserController (Admin)
 * แสดงหน้าจัดการผู้ใช้ เปลี่ยนสถานะบัญชี และหน้า mock แยกสำหรับทดสอบการเชิญบัญชี
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Models\AppUser;
use App\Models\Organization;
use App\Services\AccountStatusService;
use App\Services\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * index($request, $userManagementService)
     * แสดงหน้าจัดการผู้ใช้พร้อมข้อมูลตาราง ตัวกรองบทบาท และการค้นหา
     *
     * @param Request $request คำขอ HTTP ที่มี query string q และ role
     * @param UserManagementService $userManagementService บริการค้นหาและแบ่งหน้ารายชื่อผู้ใช้
     * @return View หน้า admin.users.index พร้อมรายชื่อผู้ใช้และตัวกรอง
     */
    public function index(Request $request, UserManagementService $userManagementService): View
    {
        $searchQuery = $userManagementService->normalizeSearchQuery($request->query('q'));
        $roleFilter = $userManagementService->normalizeRoleFilter($request->query('role'));

        $users = $userManagementService->paginate([
            'q'    => $searchQuery,
            'role' => $roleFilter,
        ]);

        return view('admin.users.index', [
            'users'       => $users,
            'roleOptions' => $userManagementService->roleOptions(),
            'filters'     => [
                'q'    => $searchQuery,
                'role' => $roleFilter,
            ],
        ]);
    }

    /**
     * updateStatus($request, $userId, $accountStatusService)
     * ระงับหรือปลดระงับบัญชีผู้ใช้ตามคำขอของ Admin และคืนข้อมูลสรุปในรูปแบบ JSON
     *
     * @param UpdateUserStatusRequest $request คำขอที่ผ่านการตรวจสอบ status และ reason แล้ว
     * @param int $userId รหัสผู้ใช้เป้าหมาย
     * @param AccountStatusService $accountStatusService บริการกลางสำหรับเปลี่ยนสถานะบัญชี
     * @return JsonResponse ผลลัพธ์การเปลี่ยนสถานะบัญชี
     */
    public function updateStatus(
        UpdateUserStatusRequest $request,
        int $userId,
        AccountStatusService $accountStatusService
    ): JsonResponse {
        $targetUser = AppUser::query()->findOrFail($userId);

        /** @var AppUser $actor */
        $actor = $request->user();
        $targetStatus = (string) $request->validated('status');
        $reason = (string) $request->validated('reason');

        if ($targetStatus === UpdateUserStatusRequest::STATUS_BANNED) {
            $updatedUser = $accountStatusService->suspend(
                $targetUser,
                $actor,
                $reason,
                AccountStatusService::AUDIT_TYPE_USER_MANAGEMENT,
                [],
                $request->ip()
            );
        } else {
            $updatedUser = $accountStatusService->activate(
                $targetUser,
                $actor,
                $reason,
                AccountStatusService::AUDIT_TYPE_USER_MANAGEMENT,
                [],
                $request->ip()
            );
        }

        $isBanned = $updatedUser->isBanned();

        return response()->json([
            'ok'          => true,
            'name'        => $updatedUser->displayName(),
            'status'      => $isBanned ? UpdateUserStatusRequest::STATUS_BANNED : UpdateUserStatusRequest::STATUS_ACTIVE,
            'statusLabel' => $isBanned ? 'ถูกระงับ' : 'ปกติ',
            'reason'      => $reason,
        ]);
    }

    /**
     * mock()
     * แสดงหน้าทดสอบเชิญบัญชีและรายชื่อองค์กร โดยไม่รวมกับหน้าจัดการผู้ใช้
     * param : -
     * return : View admin.mock.users.index พร้อมรายชื่อองค์กร
     */
    public function mock(): View
    {
        return view('admin.mock.users.index', [
            'organizations' => Organization::query()
                ->orderBy('name')
                ->get(['org_id', 'name']),
        ]);
    }
}
