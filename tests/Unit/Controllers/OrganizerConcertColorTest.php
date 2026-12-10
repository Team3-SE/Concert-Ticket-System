<?php

/**
 * OrganizerConcertColorTest
 * ทดสอบการเลือกสีข้อความตัดกับพื้นหลังและขอบเขต luminance 150 ใน Organizer\ConcertController
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Controllers;

use App\Http\Controllers\Organizer\ConcertController;
use ReflectionMethod;
use Tests\TestCase;

class OrganizerConcertColorTest extends TestCase
{
    /**
     * test_contrasting_text_color_supports_three_digit_hex()
     * UT-REP-015: รองรับสีพื้นหลังสว่างแบบ hex ย่อ 3 หลัก (#fff -> #0f172a)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_contrasting_text_color_supports_three_digit_hex(): void
    {
        $this->assertSame('#0f172a', $this->invokeGetContrastingTextColor('#fff'));
    }

    /**
     * test_contrasting_text_color_returns_white_for_dark_bg()
     * UT-REP-016: พื้นหลังสีเข้ม (#000000) คืนสีข้อความขาว (#ffffff)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_contrasting_text_color_returns_white_for_dark_bg(): void
    {
        $this->assertSame('#ffffff', $this->invokeGetContrastingTextColor('#000000'));
    }

    /**
     * test_contrasting_text_color_returns_fallback_for_invalid_length_hex()
     * UT-REP-017: ค่าสีความยาวไม่ครบ 6 หลัก (#12345) คืนค่า fallback #ffffff
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_contrasting_text_color_returns_fallback_for_invalid_length_hex(): void
    {
        $this->assertSame('#ffffff', $this->invokeGetContrastingTextColor('#12345'));
    }

    /**
     * test_contrasting_text_color_for_luminance_151()
     * UT-REP-018: BVA luminance = 151 (#979797 > 150) คืนสีข้อความเข้ม #0f172a
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_contrasting_text_color_for_luminance_151(): void
    {
        $this->assertSame('#0f172a', $this->invokeGetContrastingTextColor('#979797'));
    }

    /**
     * invokeGetContrastingTextColor($hexColor)
     * เรียกเมธอด private getContrastingTextColor() ผ่าน ReflectionMethod
     *
     * @param string $hexColor รหัสสีพื้นหลัง
     * @return string สีข้อความ (#0f172a หรือ #ffffff)
     */
    private function invokeGetContrastingTextColor(string $hexColor): string
    {
        $controller = new ConcertController();
        $method = new ReflectionMethod($controller, 'getContrastingTextColor');
        $method->setAccessible(true);

        return $method->invoke($controller, $hexColor);
    }
}
