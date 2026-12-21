<?php

/**
 * AccountRules
 * กฎตรวจสอบชื่อผู้ใช้และรหัสผ่านที่ใช้ร่วมกันทุกหน้า พร้อมข้อความภาษาไทย
 * Author : 67160440 ณิชาภัทร ขุนทอง
 * Created : 13/12/2569 
 * Updated : 13/12/2569 67160440 ณิชาภัทร ขุนทอง
 */

namespace App\Support;

use Illuminate\Validation\Rule;

class AccountRules
{
    public const USERNAME_MIN_LENGTH = 3;

    /* ความยาวสูงสุดตามคอลัมน์ app_user.username VARCHAR(45) */
    public const USERNAME_MAX_LENGTH = 45;

    public const USERNAME_PATTERN = '/^[A-Za-z0-9._-]+$/';

    public const PASSWORD_PATTERN = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)\S{8,32}$/';

    /**
     * usernameRules()
     * กฎตรวจสอบชื่อผู้ใช้ (อักษรอังกฤษ ตัวเลข . _ - และต้องไม่ซ้ำทั้งระบบ)
     *
     * @return array กฎสำหรับฟิลด์ username
     */
    public static function usernameRules(): array
    {
        return [
            'required',
            'string',
            'min:' . self::USERNAME_MIN_LENGTH,
            'max:' . self::USERNAME_MAX_LENGTH,
            'regex:' . self::USERNAME_PATTERN,
            Rule::unique('app_user', 'username'),
        ];
    }

    /**
     * passwordRules()
     * กฎตรวจสอบรหัสผ่านพร้อมช่องยืนยันรหัสผ่าน (password_confirmation)
     *
     * @return array กฎสำหรับฟิลด์ password
     */
    public static function passwordRules(): array
    {
        return [
            'required',
            'string',
            'regex:' . self::PASSWORD_PATTERN,
            'confirmed',
        ];
    }

    /**
     * messages()
     * ข้อความแจ้งข้อผิดพลาดภาษาไทยของกฎชื่อผู้ใช้และรหัสผ่าน
     *
     * @return array ข้อความแจ้งเตือน key เป็นรูปแบบ field.rule
     */
    public static function messages(): array
    {
        return [
            'username.required' => 'กรุณากรอกชื่อผู้ใช้',
            'username.min' => 'ชื่อผู้ใช้ต้องมีอย่างน้อย ' . self::USERNAME_MIN_LENGTH . ' ตัวอักษร',
            'username.max' => 'ชื่อผู้ใช้ต้องไม่เกิน ' . self::USERNAME_MAX_LENGTH . ' ตัวอักษร',
            'username.regex' => 'ชื่อผู้ใช้ใช้ได้เฉพาะตัวอักษรภาษาอังกฤษ ตัวเลข จุด ขีดล่าง และขีดกลาง',
            'username.unique' => 'ชื่อผู้ใช้นี้ถูกใช้งานแล้ว',
            'password.required' => 'กรุณากรอกรหัสผ่าน',
            'password.regex' => 'รหัสผ่านต้องมี 8-32 ตัวอักษร และมีตัวพิมพ์เล็ก พิมพ์ใหญ่ และตัวเลข',
            'password.confirmed' => 'รหัสผ่านและการยืนยันรหัสผ่านไม่ตรงกัน',
        ];
    }
}
