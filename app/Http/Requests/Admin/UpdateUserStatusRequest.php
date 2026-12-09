<?php

/**
 * UpdateUserStatusRequest
 * ตรวจสอบความถูกต้องของข้อมูลคำขอเปลี่ยนสถานะบัญชีผู้ใช้ (active / banned) และเหตุผล
 * Author : 67160282 คมชาญ ปุเรตัง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

namespace App\Http\Requests\Admin;

use App\Models\AppUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserStatusRequest extends FormRequest
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_BANNED = 'banned';
    public const MAX_REASON_LENGTH = 500;

    /**
     * authorize()
     * ตรวจว่าผู้ส่งคำขอเป็นผู้ดูแลระบบ (ADMIN)
     *
     * @return bool true หากเป็นผู้ดูแลระบบ
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof AppUser && $user->isAdmin();
    }

    /**
     * prepareForValidation()
     * ตัดช่องว่างหัวท้ายของ status และ reason ก่อนตรวจสอบความถูกต้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'status' => strtolower(trim((string) $this->input('status', ''))),
            'reason' => trim((string) $this->input('reason', '')),
        ]);
    }

    /**
     * rules()
     * กำหนดกฎการตรวจสอบข้อมูลคำขอเปลี่ยนสถานะบัญชี
     *
     * @return array<string, mixed> กฎ validation
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in([self::STATUS_ACTIVE, self::STATUS_BANNED])],
            'reason' => ['required', 'string', 'max:' . self::MAX_REASON_LENGTH],
        ];
    }

    /**
     * messages()
     * กำหนดข้อความแจ้งเตือนข้อผิดพลาดภาษาไทยเมื่อข้อมูลไม่ผ่านการตรวจสอบ
     *
     * @return array<string, string> ข้อความ error ตามกฎแต่ละข้อ
     */
    public function messages(): array
    {
        return [
            'status.required' => 'กรุณาระบุสถานะบัญชีที่ต้องการ',
            'status.in'       => 'สถานะบัญชีที่ระบุไม่ถูกต้อง',
            'reason.required' => 'กรุณาระบุเหตุผล',
            'reason.max'      => 'เหตุผลต้องมีความยาวไม่เกิน 500 ตัวอักษร',
        ];
    }
}
