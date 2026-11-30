<?php

/**
 * AccountInvitationController
 * เก็บคำเชิญ Organizer/Admin ชั่วคราวและส่งลิงก์ตั้งรหัสผ่าน
 * Author : 67160279 กนกพล แซ่ตั๊น
 * Created : 27/11/2569
 * Updated : 27/11/2569 67160279 กนกพล แซ่ตั๊น
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\Organization;
use App\Services\PendingAccountInvitation;
use App\Services\PendingRegistration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountInvitationController extends Controller
{
    /**
     * store(request)
     * เก็บข้อมูลคำเชิญใน Cache และสร้างบัญชีหลังผู้รับตั้งรหัสผ่านสำเร็จ
     *
     * @param  Request  $request  ข้อมูลอีเมล บทบาท และองค์กร (ถ้าเป็น Organizer)
     * @return JsonResponse|RedirectResponse ผลการส่งคำเชิญหรือกลับหน้าจัดการผู้ใช้
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $role = $request->input('role');
        $organizationChoice = $request->input('organization_id');
        $pendingToken = null;
        $rules = [
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in([AppUser::ROLE_ORGANIZER, AppUser::ROLE_ADMIN])],
        ];

        if ($role === AppUser::ROLE_ORGANIZER && $organizationChoice === 'new') {
            $rules['new_organization_name'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('organization', 'name'),
            ];
        } elseif ($role === AppUser::ROLE_ORGANIZER) {
            $rules['organization_id'] = ['required', 'integer', 'exists:organization,org_id'];
        }

        $validated = $request->validate($rules, [
            'email.required' => 'กรุณากรอกอีเมล',
            'email.email' => 'รูปแบบอีเมลไม่ถูกต้อง',
            'role.required' => 'กรุณาเลือกบทบาท',
            'role.in' => 'บทบาทที่เลือกไม่ถูกต้อง',
            'organization_id.required' => 'กรุณาเลือกองค์กร',
            'organization_id.exists' => 'ไม่พบองค์กรที่เลือก',
            'new_organization_name.required' => 'กรุณากรอกชื่อองค์กร',
            'new_organization_name.unique' => 'มีองค์กรชื่อนี้ในระบบแล้ว',
        ]);

        try {
            $existingAccount = DB::transaction(function () use ($role, $organizationChoice, $validated): ?array {
                $account = AppUser::query()
                    ->where('email', $validated['email'])
                    ->lockForUpdate()
                    ->first();

                if (! $account) {
                    return null;
                }

                if ($account->role !== $role) {
                    throw ValidationException::withMessages([
                        'email' => 'อีเมลนี้ถูกใช้กับบัญชีที่มีบทบาทอื่นแล้ว',
                    ]);
                }

                if (filled($account->password_hash)) {
                    if ($role === AppUser::ROLE_ORGANIZER && $account->u_organization_id === null) {
                        $organizationId = $this->resolveOrganization($organizationChoice, $validated);
                        $account->u_organization_id = $organizationId;
                        $account->save();

                        return ['organization_assigned' => true];
                    }

                    if ($role === AppUser::ROLE_ORGANIZER) {
                        throw ValidationException::withMessages([
                            'email' => 'บัญชี Organizer นี้ตั้งรหัสผ่านและผูกองค์กรแล้ว',
                        ]);
                    }

                    throw ValidationException::withMessages([
                        'email' => 'บัญชี Admin นี้ตั้งรหัสผ่านแล้ว',
                    ]);
                }

                return ['existing_user_id' => $account->u_id];
            });

            if ($existingAccount === null || isset($existingAccount['existing_user_id'])) {
                if (PendingRegistration::hasEmail($validated['email'])) {
                    throw ValidationException::withMessages([
                        'email' => 'อีเมลนี้กำลังรอยืนยันสมัครสมาชิกเป็น User อยู่แล้ว',
                    ]);
                }

                $pendingData = [
                    'email' => $validated['email'],
                    'role' => $role,
                    'organization_id' => $role === AppUser::ROLE_ORGANIZER && $organizationChoice !== 'new'
                        ? (int) $validated['organization_id']
                        : null,
                    'new_organization_name' => $organizationChoice === 'new'
                        ? $validated['new_organization_name']
                        : null,
                    'created_by_app_user_id' => auth()->id(),
                    'existing_user_id' => $existingAccount['existing_user_id'] ?? null,
                ];
                $pendingToken = PendingAccountInvitation::store($pendingData);
                PendingAccountInvitation::send($pendingToken, $pendingData);
                PendingAccountInvitation::activate($pendingToken, $pendingData['email']);

                $invitationSent = true;
            } else {
                $invitationSent = false;
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (UniqueConstraintViolationException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'อีเมลนี้ถูกใช้สร้างบัญชีแล้ว',
                    'errors' => ['email' => ['อีเมลนี้ถูกใช้สร้างบัญชีแล้ว']],
                ], 409);
            }

            return back()
                ->withErrors(['email' => 'อีเมลนี้ถูกใช้สร้างบัญชีแล้ว'])
                ->withInput();
        } catch (\Throwable $exception) {
            if ($pendingToken !== null) {
                try {
                    PendingAccountInvitation::forget($pendingToken, $validated['email']);
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            report($exception);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'ส่งอีเมลเชิญไม่สำเร็จ กรุณาตรวจการตั้งค่าอีเมลและลองอีกครั้ง',
                ], 500);
            }

            return back()
                ->with('error', 'ส่งอีเมลเชิญไม่สำเร็จ กรุณาตรวจการตั้งค่าอีเมลและลองอีกครั้ง')
                ->withInput();
        }

        $roleLabel = $role === AppUser::ROLE_ADMIN ? 'Admin' : 'Organizer';
        $successMessage = $invitationSent
            ? "ส่งอีเมลเชิญตั้งรหัสผ่านบัญชี {$roleLabel} สำเร็จแล้ว"
            : 'กำหนดองค์กรให้บัญชี Organizer สำเร็จแล้ว โดยไม่ได้ส่งอีเมลซ้ำ';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $successMessage,
            ]);
        }

        return redirect()
            ->route('admin.mock.users.index')
            ->with('status', $successMessage);
    }

    private function resolveOrganization(string $organizationChoice, array $validated): int
    {
        if ($organizationChoice === 'new') {
            return (int) Organization::query()->create([
                'name' => $validated['new_organization_name'],
                'created_at' => now(),
                'updated_at' => now(),
            ])->org_id;
        }

        $organization = Organization::query()
            ->where('org_id', $validated['organization_id'])
            ->first();

        if (! $organization) {
            throw ValidationException::withMessages([
                'organization_id' => 'ไม่พบองค์กรที่เลือก',
            ]);
        }

        return (int) $organization->org_id;
    }
}
