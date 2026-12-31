<?php

/**
 * ReissueTicketRequest
 * ตรวจข้อมูลที่ส่งมาตอนออกตั๋วใหม่: seat_id ต้องเป็นตัวเลขและมีอยู่ในตาราง seat (ข้อความ error เป็นภาษาไทย)
 * Author : 67160304 ลลนา ด่านประสิทธิ์
 * Created : 11/12/2569
 * Updated : 11/12/2569 67160304 ลลนา ด่านประสิทธิ์
 */

namespace App\Http\Requests\Organizer;

use Illuminate\Foundation\Http\FormRequest;

class ReissueTicketRequest extends FormRequest
{
    /**
     * authorize()
     * อนุญาตทุกคำขอที่ผ่าน middleware role:ORGANIZER มาแล้ว (ตรวจความเป็นเจ้าของตั๋วใน Controller)
     *
     * @return bool true เสมอ
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * rules()
     * กฎตรวจ seat_id
     *
     * @return array<string, array<int, string>> กฎตรวจข้อมูล
     */
    public function rules(): array
    {
        return [
            'seat_id' => ['required', 'integer', 'exists:seat,s_id'],
        ];
    }

    /**
     * messages()
     * ข้อความ error ภาษาไทย
     *
     * @return array<string, string> ข้อความตามกฎ
     */
    public function messages(): array
    {
        return [
            'seat_id.required' => 'กรุณาเลือกที่นั่งใหม่',
            'seat_id.integer' => 'รหัสที่นั่งไม่ถูกต้อง กรุณาเลือกที่นั่งใหม่',
            'seat_id.exists' => 'ไม่พบที่นั่งนี้ กรุณาโหลดผังใหม่',
        ];
    }
}
