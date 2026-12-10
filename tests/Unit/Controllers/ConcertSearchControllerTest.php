<?php

/**
 * ConcertSearchControllerTest
 * ทดสอบการแยกวิเคราะห์คำค้นวันที่รูปแบบไทย/สากล และขอบเขตจำนวนคำค้นของ User\ConcertController
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Controllers;

use App\Http\Controllers\User\ConcertController;
use ReflectionMethod;
use Tests\TestCase;

class ConcertSearchControllerTest extends TestCase
{
    /**
     * test_parse_date_keyword_thai_month_without_year()
     * UT-CON-037: แปลงคำค้นวันที่เดือนภาษาไทยแบบไม่ระบุปี ("16 พ.ย.")
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_keyword_thai_month_without_year(): void
    {
        $this->assertSame(
            ['day' => 16, 'month' => 11, 'year' => null],
            $this->invokeParseDateKeyword('16 พ.ย.')
        );
    }

    /**
     * test_parse_date_keyword_english_month_with_year()
     * UT-CON-038: แปลงคำค้นเดือนภาษาอังกฤษและปี ค.ศ. ("november 2026")
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_keyword_english_month_with_year(): void
    {
        $this->assertSame(
            ['day' => null, 'month' => 11, 'year' => 2026],
            $this->invokeParseDateKeyword('november 2026')
        );
    }

    /**
     * test_parse_date_keyword_leap_day()
     * UT-CON-039: รองรับวันที่ 29 กุมภาพันธ์ ในปีอธิกสุรทิน ("29/02/2024")
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_keyword_leap_day(): void
    {
        $this->assertSame(
            ['day' => 29, 'month' => 2, 'year' => 2024],
            $this->invokeParseDateKeyword('29/02/2024')
        );
    }

    /**
     * test_parse_date_keyword_rejects_invalid_calendar_day()
     * UT-CON-040: ปฏิเสธวันที่ที่ไม่มีอยู่จริงในปฏิทิน ("31/02/2569")
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_keyword_rejects_invalid_calendar_day(): void
    {
        $this->assertNull($this->invokeParseDateKeyword('31/02/2569'));
    }

    /**
     * test_parse_date_keyword_rejects_month_over_12()
     * UT-CON-041: ปฏิเสธเดือนที่เกิน 12 ("15/13/2569")
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_keyword_rejects_month_over_12(): void
    {
        $this->assertNull($this->invokeParseDateKeyword('15/13/2569'));
    }

    /**
     * test_parse_date_keyword_rejects_non_date_string()
     * UT-CON-042: ปฏิเสธข้อความที่ไม่ใช่รูปแบบวันที่ ("not-a-date")
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_keyword_rejects_non_date_string(): void
    {
        $this->assertNull($this->invokeParseDateKeyword('not-a-date'));
    }

    /**
     * test_search_terms_accepts_min_plus_one_two_terms()
     * UT-CON-043: BVA จำนวนคำค้น Min+1 (2 คำ) คืนครบทั้ง 2 คำ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_search_terms_accepts_min_plus_one_two_terms(): void
    {
        $this->assertSame(['t1', 't2'], $this->invokeSearchTerms('t1 t2'));
    }

    /**
     * test_search_terms_accepts_max_minus_one_four_terms()
     * UT-CON-044: BVA จำนวนคำค้น Max-1 (4 คำ) คืนครบทั้ง 4 คำ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_search_terms_accepts_max_minus_one_four_terms(): void
    {
        $this->assertSame(['t1', 't2', 't3', 't4'], $this->invokeSearchTerms('t1 t2 t3 t4'));
    }

    /**
     * invokeParseDateKeyword($keyword)
     * เรียกเมธอด private parseDateKeyword() ผ่าน ReflectionMethod
     *
     * @param string $keyword คำค้นหา
     * @return array{day: ?int, month: ?int, year: ?int}|null ส่วนประกอบวันที่หรือ null
     */
    private function invokeParseDateKeyword(string $keyword): ?array
    {
        $controller = new ConcertController();
        $method = new ReflectionMethod($controller, 'parseDateKeyword');
        $method->setAccessible(true);

        return $method->invoke($controller, $keyword);
    }

    /**
     * invokeSearchTerms($keyword)
     * เรียกเมธอด private searchTerms() ผ่าน ReflectionMethod
     *
     * @param string $keyword คำค้นหาที่จัดรูปแล้ว
     * @return array<int, string> รายการคำค้น
     */
    private function invokeSearchTerms(string $keyword): array
    {
        $controller = new ConcertController();
        $method = new ReflectionMethod($controller, 'searchTerms');
        $method->setAccessible(true);

        return $method->invoke($controller, $keyword);
    }
}
