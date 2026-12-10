<?php

/**
 * ConcertTest
 * ทดสอบการจัดรูปแบบรหัสคอนเสิร์ต (Public Code) และช่องทางติดต่อของโมเดล Concert
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\Concert;
use RuntimeException;
use Tests\TestCase;

class ConcertTest extends TestCase
{
    /**
     * test_normalize_public_code_pads_and_uppercases()
     * UT-CODE-001: แปลงรหัสคอนเสิร์ตตัวพิมพ์เล็ก ตัดช่องว่าง และเติมศูนย์ให้ครบ 6 หลัก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_pads_and_uppercases(): void
    {
        $this->assertSame('C000024', Concert::normalizePublicCode(' c24 '));
    }

    /**
     * test_normalize_public_code_rejects_non_alphanumeric_format()
     * UT-CODE-002: ปฏิเสธรหัสที่ไม่ตรงรูปแบบ [A-Z][0-9]{1,6}
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_rejects_non_alphanumeric_format(): void
    {
        $this->expectException(RuntimeException::class);

        Concert::normalizePublicCode('invalid');
    }

    /**
     * test_normalize_public_code_rejects_seven_digits()
     * UT-CODE-010: ปฏิเสธรหัสที่มีตัวเลข 7 หลัก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_rejects_seven_digits(): void
    {
        $this->expectException(RuntimeException::class);

        Concert::normalizePublicCode('A1234567');
    }

    /**
     * test_normalize_public_code_rejects_single_zero()
     * UT-CODE-003: ปฏิเสธรหัสที่มีตัวเลขเป็นศูนย์เดียว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_rejects_single_zero(): void
    {
        $this->expectException(RuntimeException::class);

        Concert::normalizePublicCode('A0');
    }

    /**
     * test_normalize_public_code_rejects_six_zeros()
     * UT-CODE-009: ปฏิเสธรหัสที่มีตัวเลขเป็นศูนย์ทั้งหมด 6 หลัก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_rejects_six_zeros(): void
    {
        $this->expectException(RuntimeException::class);

        Concert::normalizePublicCode('A000000');
    }

    /**
     * test_normalize_public_code_accepts_min_boundaries()
     * UT-CODE-004: ยอมรับค่าขอบเขตต่ำสุด A1 -> A000001
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_accepts_min_boundaries(): void
    {
        $this->assertSame('A000001', Concert::normalizePublicCode('A1'));
    }

    /**
     * test_normalize_public_code_accepts_max_boundaries()
     * UT-CODE-005: ยอมรับค่าขอบเขต Max-1 (A999998)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_accepts_max_boundaries(): void
    {
        $this->assertSame('A999998', Concert::normalizePublicCode('A999998'));
    }

    /**
     * test_normalize_public_code_rejects_seven_digit_overflow()
     * UT-CODE-006: ปฏิเสธค่าขอบเขต Max+1 (A1000000)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_rejects_seven_digit_overflow(): void
    {
        $this->expectException(RuntimeException::class);

        Concert::normalizePublicCode('A1000000');
    }

    /**
     * test_normalize_public_code_accepts_min_plus_one()
     * UT-CODE-007: ยอมรับค่าขอบเขต Min+1 (A2 -> A000002)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_accepts_min_plus_one(): void
    {
        $this->assertSame('A000002', Concert::normalizePublicCode('A2'));
    }

    /**
     * test_normalize_public_code_accepts_max_six_digits()
     * UT-CODE-008: ยอมรับค่าขอบเขตสูงสุด 6 หลัก (A999999)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_normalize_public_code_accepts_max_six_digits(): void
    {
        $this->assertSame('A999999', Concert::normalizePublicCode('A999999'));
    }

    /**
     * test_contacts_omits_empty_channels()
     * UT-CON-005: contacts() ตัดช่องทางติดต่อที่ว่างหรือเป็น null ออก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_contacts_omits_empty_channels(): void
    {
        $concert = new Concert([
            'phone'    => '02-123-4567',
            'email'    => 'info@concert.test',
            'facebook' => '',
            'line'     => null,
        ]);

        $this->assertSame([
            'phone' => '02-123-4567',
            'email' => 'info@concert.test',
        ], $concert->contacts());
    }

    /**
     * test_contacts_returns_empty_array_when_all_channels_blank()
     * UT-CON-011: contacts() คืน array ว่างเมื่อทุกช่องทางไม่มีข้อมูล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_contacts_returns_empty_array_when_all_channels_blank(): void
    {
        $concert = new Concert([
            'phone'    => null,
            'email'    => '',
            'facebook' => '   ',
            'line'     => null,
        ]);

        $this->assertSame([], $concert->contacts());
    }

    /**
     * test_instance_public_code_formats_concert_code()
     * UT-CON-047: เมธอด publicCode() แปลง concert_code ของ instance เป็น Public Code
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_instance_public_code_formats_concert_code(): void
    {
        $concert = new Concert(['concert_code' => 'c24']);

        $this->assertSame('C000024', $concert->publicCode());
    }

    /**
     * test_instance_public_code_throws_when_invalid()
     * UT-CON-048: เมธอด publicCode() โยน RuntimeException เมื่อ concert_code ไม่ถูกต้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_instance_public_code_throws_when_invalid(): void
    {
        $concert = new Concert(['concert_code' => '']);

        $this->expectException(RuntimeException::class);

        $concert->publicCode();
    }
}
