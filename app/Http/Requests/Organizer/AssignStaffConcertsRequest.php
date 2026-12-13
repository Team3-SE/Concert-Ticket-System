<?php

/**
 * AssignStaffConcertsRequest
 * ตรวจสอบรายการคอนเสิร์ตที่กำหนดสิทธิ์ให้ Staff ต้องเป็นคอนเสิร์ตขององค์กรที่ยังไม่ถูกลบ
 * Author : 67160440 ณิชาภัทร ขุนทอง
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160440 ณิชาภัทร ขุนทอง
 */

namespace App\Http\Requests\Organizer;

use App\Models\Concert;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignStaffConcertsRequest extends FormRequest
{
    /* error bag แยกของ popup เลือกคอนเสิร์ต */
    protected $errorBag = 'staffConcerts';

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
     * prepareForValidation()
     * ถ้าไม่ติ๊กคอนเสิร์ตเลย เบราว์เซอร์จะไม่ส่ง concert_ids จึงกำหนดเป็น array ว่างให้
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if (!$this->has('concert_ids')) {
            $this->merge(['concert_ids' => []]);
        }
    }

    /**
     * rules()
     * concert_ids เป็น array ว่างได้ และทุก id ต้องเป็นคอนเสิร์ตขององค์กรนี้ที่ยังไม่ถูกลบ
     *
     * @return array กฎของฟิลด์ concert_ids
     */
    public function rules(): array
    {
        $organizationId = $this->user()->u_organization_id;

        return [
            'concert_ids' => ['array'],
            'concert_ids.*' => [
                'integer',
                'distinct',
                Rule::exists(Concert::class, 'c_id')
                    ->where('c_organization_id', $organizationId)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * messages()
     * ข้อความแจ้งเตือนภาษาไทย
     *
     * @return array ข้อความแจ้งเตือน
     */
    public function messages(): array
    {
        return [
            'concert_ids.array' => 'รูปแบบรายการคอนเสิร์ตไม่ถูกต้อง',
            'concert_ids.*.integer' => 'รหัสคอนเสิร์ตไม่ถูกต้อง',
            'concert_ids.*.distinct' => 'เลือกคอนเสิร์ตซ้ำกัน',
            'concert_ids.*.exists' => 'พบคอนเสิร์ตที่ไม่อยู่ในองค์กรของคุณ หรือถูกลบแล้ว',
        ];
    }
}
