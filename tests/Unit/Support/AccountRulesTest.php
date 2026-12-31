<?php

/**
 * AccountRulesTest
 * ทดสอบความยาวและรูปแบบของชื่อผู้ใช้กับรหัสผ่าน Staff ใน AccountRules
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Support;

use App\Support\AccountRules;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class AccountRulesTest extends TestCase
{
    use CreatesTestingSchema;

    /**
     * setUp()
     * เตรียมข้อมูลก่อนทดสอบแต่ละเคส
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();
    }

    /**
     * test_username_length_boundaries($length, $message)
     * UT-ACCT-011 ถึง UT-ACCT-016: ความยาวชื่อผู้ใช้ 3-45 ตัวอักษร
     *
     * @param int $length ความยาวตัวอักษร
     * @param string|null $message ข้อความผิดพลาดที่คาดหวัง (null = ผ่าน)
     * @return void ไม่มีค่าส่งกลับ
     */
    #[DataProvider('usernameLengths')]
    public function test_username_length_boundaries(int $length, ?string $message): void
    {
        $this->assertSame($message, $this->firstError('username', ['username' => str_repeat('a', $length)]));
    }

    /**
     * usernameLengths()
     * ชุดข้อมูลทดสอบ (ชื่อชุดขึ้นต้นด้วยรหัสเทสเคส)
     *
     * @return array ชุดข้อมูล
     */
    public static function usernameLengths(): array
    {
        return [
            'UT-ACCT-011 2'  => [2, 'ชื่อผู้ใช้ต้องมีอย่างน้อย 3 ตัวอักษร'],
            'UT-ACCT-012 3'  => [3, null],
            'UT-ACCT-013 4'  => [4, null],
            'UT-ACCT-014 44' => [44, null],
            'UT-ACCT-015 45' => [45, null],
            'UT-ACCT-016 46' => [46, 'ชื่อผู้ใช้ต้องไม่เกิน 45 ตัวอักษร'],
        ];
    }

    /**
     * test_username_rejects_unsupported_characters()
     * UT-ACCT-017: ชื่อผู้ใช้รับเฉพาะตัวอักษรอังกฤษ ตัวเลข จุด ขีดล่าง และขีดกลาง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_username_rejects_unsupported_characters(): void
    {
        $this->assertNull($this->firstError('username', ['username' => 'Staff.01_a-b']));
        foreach (['staff 01', 'staff@01', 'พนักงาน01'] as $username) {
            $this->assertSame(
                'ชื่อผู้ใช้ใช้ได้เฉพาะตัวอักษรภาษาอังกฤษ ตัวเลข จุด ขีดล่าง และขีดกลาง',
                $this->firstError('username', ['username' => $username])
            );
        }
    }

    /**
     * test_password_length_boundaries($length, $valid)
     * UT-ACCT-018 ถึง UT-ACCT-023: ความยาวรหัสผ่าน 8-32 ตัวอักษร
     *
     * @param int $length ความยาวตัวอักษร
     * @param bool $valid ผ่านการตรวจหรือไม่
     * @return void ไม่มีค่าส่งกลับ
     */
    #[DataProvider('passwordLengths')]
    public function test_password_length_boundaries(int $length, bool $valid): void
    {
        $password = 'Aa1' . str_repeat('x', $length - 3);
        $this->assertSame(
            $valid ? null : 'รหัสผ่านต้องมี 8-32 ตัวอักษร และมีตัวพิมพ์เล็ก พิมพ์ใหญ่ และตัวเลข',
            $this->firstError('password', ['password' => $password, 'password_confirmation' => $password])
        );
    }

    /**
     * passwordLengths()
     * ชุดข้อมูลทดสอบ (ชื่อชุดขึ้นต้นด้วยรหัสเทสเคส)
     *
     * @return array ชุดข้อมูล
     */
    public static function passwordLengths(): array
    {
        return [
            'UT-ACCT-018 7'  => [7, false],
            'UT-ACCT-019 8'  => [8, true],
            'UT-ACCT-020 9'  => [9, true],
            'UT-ACCT-021 31' => [31, true],
            'UT-ACCT-022 32' => [32, true],
            'UT-ACCT-023 33' => [33, false],
        ];
    }

    /**
     * firstError($field, $data)
     * ตรวจข้อมูลด้วยกฎของฟิลด์แล้วคืนข้อความผิดพลาดแรก
     *
     * @param string $field ชื่อฟิลด์
     * @param array $data ข้อมูลที่ส่งตรวจ
     * @return string|null ผลลัพธ์ที่ใช้ตรวจ
     */
    private function firstError(string $field, array $data): ?string
    {
        $rules = $field === 'username' ? AccountRules::usernameRules() : AccountRules::passwordRules();

        return Validator::make($data, [$field => $rules], AccountRules::messages())->errors()->first($field) ?: null;
    }
}
