<?php

/**
 * StaffManagementController
 * จัดการเจ้าหน้าที่ของ Organizer: ค้นหา กรองสถานะ เพิ่มบัญชี เปลี่ยนสถานะ และรีเซ็ตรหัสผ่าน
 * Author : 67160438 ณัฐชา ยวญเจริญ
 * Created : 5/12/2569
 * Updated : 11/12/2569 67160438 ณัฐชา ยวญเจริญ
 * Updated : 13/12/2569 67160440 ณิชาภัทร ขุนทอง
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use App\Models\Concert;

class StaffManagementController extends Controller
{
    /**
     * แสดงรายการ Staff ของ Organizer
     */
    public function index(Request $request)
    {
        $organizer = Auth::user();

        $query = Staff::query()
            ->where('u_organization_id', $organizer->u_organization_id)
            ->with('concertAssignments.concert');

        // ค้นหาชื่อ Username หรือ Email
        if ($request->filled('search')) {
            $search = trim($request->search);

            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // กรองสถานะบัญชี
        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('account_status', Staff::STATUS_ACTIVE);
            } elseif ($request->status === 'banned') {
                $query->where('account_status', Staff::STATUS_BANNED);
            }
        }

        $staffs = $query
            ->orderByDesc('u_id')
            ->paginate(10)
            ->withQueryString();

        // ดึงคอนเสิร์ตทั้งหมดของ Organizer สำหรับ Popup กำหนดสิทธิ์ Staff
        $concerts = Concert::query()
            ->where('c_organization_id', $organizer->u_organization_id)
            ->orderBy('event_datetime')
            ->get();

        return view('organizer.staff.index', compact('staffs', 'concerts'));
    }

    /**
     * เพิ่มบัญชี Staff
     */
    public function store(Request $request)
    {
        $organizer = Auth::user();

        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'max:100',
                'unique:app_user,username',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:app_user,email',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

        Staff::create([
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password_hash' => Hash::make($validated['password']),
            'role' => Staff::ROLE_STAFF,
            'account_status' => Staff::STATUS_ACTIVE,
            'u_created_by_app_user_id' => $organizer->u_id,
            'u_organization_id' => $organizer->u_organization_id,
        ]);

        return redirect()
            ->route('organizer.staff.index')
            ->with('status', 'เพิ่มบัญชี Staff สำเร็จ');
    }

    /**
     * ระงับ / ปลดระงับบัญชี Staff
     */
    public function updateStatus(Staff $staff)
    {
        $this->authorizeStaff($staff);

        $staff->account_status =
            $staff->isActive()
                ? Staff::STATUS_BANNED
                : Staff::STATUS_ACTIVE;

        $staff->save();

        return redirect()
            ->route('organizer.staff.index')
            ->with('status', 'เปลี่ยนสถานะบัญชีสำเร็จ');
    }

    /**
     * รีเซ็ตรหัสผ่าน Staff
     */
    public function resetPassword(Request $request, Staff $staff)
    {
        $this->authorizeStaff($staff);

        $validated = $request->validate([
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

        $staff->password_hash = Hash::make($validated['password']);
        $staff->save();

        return redirect()
            ->route('organizer.staff.index')
            ->with('status', 'รีเซ็ตรหัสผ่านสำเร็จ');
    }

    /**
     * ตรวจสอบว่า Staff อยู่ในองค์กรของ Organizer หรือไม่
     */
    private function authorizeStaff(Staff $staff): void
    {
        $organizer = Auth::user();

        abort_unless(
            $organizer->u_organization_id !== null
            && (string) $staff->u_organization_id
                === (string) $organizer->u_organization_id,
            403,
            'ไม่มีสิทธิ์จัดการบัญชี Staff นี้'
        );
    }
}
