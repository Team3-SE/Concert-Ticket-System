<?php

/**
 * PasswordSetupController
 * ตั้งชื่อผู้ใช้และรหัสผ่านครั้งแรกของบัญชี Organizer หรือ Admin
 * Author : 67160279 กนกพล แซ่ตั๊น
 * Created : 27/11/2569
 * Updated : 27/11/2569 67160279 กนกพล แซ่ตั๊น
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\Organization;
use App\Services\PendingAccountInvitation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PasswordSetupController extends Controller
{
    public const PASSWORD_SETUP_TTL_MINUTES = PendingAccountInvitation::TTL_MINUTES;

    /**
     * show(token)
     * แสดงหน้าตั้งรหัสผ่านเมื่อ token ยังไม่หมดอายุและบัญชียังไม่พร้อมใช้งาน
     *
     * @param  string  $token  token จากลิงก์เชิญ
     * @return View หน้าตั้งรหัสผ่านหรือแจ้งลิงก์ใช้ไม่ได้
     */
    public function show(string $token): View
    {
        $invitation = PendingAccountInvitation::find($token);

        return view('organizer.password-setup', [
            'isValid' => $invitation !== null,
            'message' => $invitation ? null : 'ลิงก์นี้หมดอายุหรือถูกใช้ไปแล้ว กรุณาติดต่อผู้ดูแลระบบเพื่อขอลิงก์ใหม่',
            'roleLabel' => ($invitation['role'] ?? null) === AppUser::ROLE_ADMIN ? 'Admin' : 'Organizer',
        ]);
    }

    /**
     * store(request, token)
     * สร้างบัญชีพร้อมชื่อผู้ใช้และรหัสผ่าน แล้วใช้คำเชิญให้หมดสิทธิ์
     *
     * @param  Request  $request  ข้อมูลชื่อผู้ใช้และรหัสผ่าน
     * @param  string  $token  token จากลิงก์เชิญ
     * @return RedirectResponse กลับหน้าแจ้งผลหลังตั้งรหัสผ่าน
     */
    public function store(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'max:45',
                'regex:/^[A-Za-z0-9._-]{3,45}$/',
                Rule::unique('app_user', 'username'),
            ],
            'password' => [
                'required',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)\S{8,32}$/',
            ],
        ], [
            'username.required' => 'กรุณากรอกชื่อผู้ใช้',
            'username.regex' => 'ชื่อผู้ใช้ต้องมี 3–45 ตัว และใช้ได้เฉพาะตัวอักษรอังกฤษ ตัวเลข และ . _ -',
            'username.unique' => 'ชื่อผู้ใช้นี้ถูกใช้งานแล้ว',
            'password.required' => 'กรุณากรอกรหัสผ่าน',
            'password.confirmed' => 'รหัสผ่านยืนยันไม่ตรงกัน',
            'password.regex' => 'รหัสผ่านต้องมี 8–32 ตัวอักษร มีตัวพิมพ์เล็ก พิมพ์ใหญ่ และตัวเลข',
        ]);

        $invitation = PendingAccountInvitation::find($token);

        if (! $invitation) {
            return redirect()->route('account.password-setup.complete')->with('setup_expired', true);
        }

        try {
            $result = $this->completePendingInvitation($token, $validated);
        } catch (UniqueConstraintViolationException) {
            return back()
                ->withErrors(['username' => 'ชื่อผู้ใช้นี้ถูกใช้งานแล้ว กรุณาเลือกชื่ออื่น'])
                ->withInput($request->except('password', 'password_confirmation'));
        }

        if ($result !== 'completed') {
            PendingAccountInvitation::forget($token, $invitation['email']);

            return redirect()
                ->route('account.password-setup.complete')
                ->with('setup_expired', true)
                ->with('setup_error', $this->invitationFailureMessage($result));
        }

        PendingAccountInvitation::forget($token, $invitation['email']);

        return redirect()->route('account.password-setup.complete')->with('setup_completed', true);
    }

    /**
     * complete()
     * แสดงผลหลังส่งแบบฟอร์มตั้งรหัสผ่าน
     *
     * @return View หน้าแจ้งผลการตั้งรหัสผ่าน
     */
    public function complete(): View
    {
        return view('organizer.password-setup-complete', [
            'completed' => session('setup_completed', false),
            'expired' => session('setup_expired', false),
        ]);
    }

    /**
     * Create the account only after the invitee has chosen a username and password.
     *
     * @return string completed, expired, email_exists, organization_missing, or organization_name_taken
     */
    private function completePendingInvitation(string $token, array $validated): string
    {
        return DB::transaction(function () use ($token, $validated): string {
            $currentInvitation = PendingAccountInvitation::find($token);

            if (! $currentInvitation) {
                return 'expired';
            }

            $role = $currentInvitation['role'] ?? null;
            if (! in_array($role, [AppUser::ROLE_ORGANIZER, AppUser::ROLE_ADMIN], true)) {
                return 'expired';
            }

            $email = $currentInvitation['email'];
            $account = null;
            if (! empty($currentInvitation['existing_user_id'])) {
                $account = AppUser::query()
                    ->where('u_id', $currentInvitation['existing_user_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $account
                    || $account->email !== $email
                    || $account->role !== $role
                    || filled($account->password_hash)) {
                    return 'email_exists';
                }
            } elseif (AppUser::query()->where('email', $email)->lockForUpdate()->exists()) {
                return 'email_exists';
            }

            $organizationId = null;
            if ($role === AppUser::ROLE_ORGANIZER) {
                if (! empty($currentInvitation['organization_id'])) {
                    $organization = Organization::query()
                        ->where('org_id', $currentInvitation['organization_id'])
                        ->lockForUpdate()
                        ->first();

                    if (! $organization) {
                        return 'organization_missing';
                    }

                    $organizationId = $organization->org_id;
                } elseif (filled($currentInvitation['new_organization_name'] ?? null)) {
                    $organizationExists = Organization::query()
                        ->where('name', $currentInvitation['new_organization_name'])
                        ->lockForUpdate()
                        ->exists();

                    if ($organizationExists) {
                        return 'organization_name_taken';
                    }

                    $organization = Organization::create([
                        'name' => $currentInvitation['new_organization_name'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $organizationId = $organization->org_id;
                } else {
                    return 'organization_missing';
                }
            }

            if ($account) {
                $account->username = $validated['username'];
                $account->password_hash = Hash::make($validated['password']);
                $account->u_organization_id = $organizationId;
                $account->updated_at = now();
                $account->save();
            } else {
                AppUser::create([
                    'email' => $email,
                    'username' => $validated['username'],
                    'password_hash' => Hash::make($validated['password']),
                    'role' => $role,
                    'account_status' => AppUser::STATUS_ACTIVE,
                    'u_organization_id' => $organizationId,
                    'u_created_by_app_user_id' => $currentInvitation['created_by_app_user_id'] ?? null,
                    'updated_at' => now(),
                ]);
            }

            return 'completed';
        });
    }

    private function invitationFailureMessage(string $result): string
    {
        return match ($result) {
            'email_exists' => 'อีเมลนี้ถูกใช้สร้างบัญชีแล้ว กรุณาติดต่อผู้ดูแลระบบ',
            'organization_missing' => 'ไม่พบองค์กรที่ผูกกับคำเชิญ กรุณาติดต่อผู้ดูแลระบบ',
            'organization_name_taken' => 'ชื่อองค์กรนี้ถูกสร้างไปแล้ว กรุณาติดต่อผู้ดูแลระบบเพื่อขอลิงก์ใหม่',
            default => 'ลิงก์หมดอายุหรือถูกใช้ไปแล้ว กรุณาติดต่อผู้ดูแลระบบเพื่อขอลิงก์ใหม่',
        };
    }
}
