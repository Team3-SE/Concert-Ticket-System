<?php

/**
 * StoreStaffRequest
 * ตรวจสอบข้อมูลการเพิ่มบัญชี Staff (ชื่อผู้ใช้ รหัสผ่าน ยืนยันรหัสผ่าน)
 * Author : 67160440 ณิชาภัทร ขุนทอง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160440 ณิชาภัทร ขุนทอง
 */

namespace App\Http\Requests\Organizer;

use App\Support\AccountRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreStaffRequest extends FormRequest
{
    /* error bag แยกของ popup เพิ่มบัญชี ไม่ให้ปนกับ popup อื่น */
    protected $errorBag = 'staffCreate';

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
     * กฎตรวจสอบจาก AccountRules
     *
     * @return array กฎของฟิลด์ username และ password
     */
    public function rules(): array
    {
        return [
            'username' => AccountRules::usernameRules(),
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
