<?php

/**
 * ResetStaffPasswordRequest
 * ตรวจสอบข้อมูลการรีเซ็ตรหัสผ่าน Staff (รหัสผ่านใหม่ และยืนยัน)
 * Author : 67160440 ณิชาภัทร ขุนทอง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160440 ณิชาภัทร ขุนทอง
 */

namespace App\Http\Requests\Organizer;

use App\Support\AccountRules;
use Illuminate\Foundation\Http\FormRequest;

class ResetStaffPasswordRequest extends FormRequest
{
    /* error bag แยกของ popup รีเซ็ตรหัสผ่าน */
    protected $errorBag = 'staffPassword';

    /**
     * authorize()
     * อนุญาตทุกคำขอ เพราะสิทธิ์ Organizer ตรวจโดย middleware role แล้ว
     *
     * @return bool true เสมอ
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * rules()
     * กฎตรวจสอบรหัสผ่านใหม่จาก AccountRules
     *
     * @return array กฎของฟิลด์ password
     */
    public function rules(): array
    {
        return [
            'password' => AccountRules::passwordRules(),
        ];
    }

    /**
     * messages()
     * ข้อความแจ้งเตือนภาษาไทยจาก AccountRules
     *
     * @return array ข้อความแจ้งเตือน
     */
    public function messages(): array
    {
        return AccountRules::messages();
    }
}
