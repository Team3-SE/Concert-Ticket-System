<?php

/**
 * ConcertSearchHelperTest
 * ทดสอบ BVA ช่วงปี พ.ศ./ค.ศ. การจัดรูปคำค้น และขอบเขตจำนวนคำค้นสูงสุดของ User\ConcertController
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Controllers;

use App\Http\Controllers\User\ConcertController;
use ReflectionMethod;
use Tests\TestCase;

class ConcertSearchHelperTest extends TestCase
{
    /**
     * test_parse_date_keyword_handles_thai_be_and_invalid_dates()
     * UT-CON-009: แปลงวันที่ พ.ศ. ("16/11/2569") เป็น ค.ศ. year=2026
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_keyword_handles_thai_be_and_invalid_dates(): void
    {
        $this->assertSame(
            ['day' => 16, 'month' => 11, 'year' => 2026],
            $this->invokeParseDateKeyword('16/11/2569')
        );
    }

    /**
     * test_parse_date_keyword_rejects_out_of_range_dates()
     * UT-CON-013: ปฏิเสธวันที่ที่เลขวันเป็น 0 ("00/11/2569")
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_keyword_rejects_out_of_range_dates(): void
    {
        $this->assertNull($this->invokeParseDateKeyword('00/11/2569'));
    }

    /**
     * test_parse_date_rejects_year_below_min()
     * UT-CON-015: BVA ปี Min-1 (1899 < 1900) คืนค่า null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_rejects_year_below_min(): void
    {
        $this->assertNull($this->invokeParseDateKeyword('01/01/1899'));
    }

    /**
     * test_parse_date_accepts_min_year_1900()
     * UT-CON-016: BVA ปี Min (1900) ยอมรับได้ถูกต้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_accepts_min_year_1900(): void
    {
        $this->assertSame(
            ['day' => 1, 'month' => 1, 'year' => 1900],
            $this->invokeParseDateKeyword('01/01/1900')
        );
    }

    /**
     * test_parse_date_accepts_year_1901()
     * UT-CON-017: BVA ปี Min+1 (1901) ยอมรับได้ถูกต้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_accepts_year_1901(): void
    {
        $this->assertSame(
            ['day' => 1, 'month' => 1, 'year' => 1901],
            $this->invokeParseDateKeyword('01/01/1901')
        );
    }

    /**
     * test_parse_date_accepts_year_2199()
     * UT-CON-018: BVA ปี Max-1 (2199) ยอมรับได้ถูกต้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_accepts_year_2199(): void
    {
        $this->assertSame(
            ['day' => 1, 'month' => 1, 'year' => 2199],
            $this->invokeParseDateKeyword('01/01/2199')
        );
    }

    /**
     * test_parse_date_accepts_max_year_2200()
     * UT-CON-019: BVA ปี Max (2200) ยอมรับได้ถูกต้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_accepts_max_year_2200(): void
    {
        $this->assertSame(
            ['day' => 1, 'month' => 1, 'year' => 2200],
            $this->invokeParseDateKeyword('01/01/2200')
        );
    }

    /**
     * test_parse_date_rejects_year_above_max()
     * UT-CON-020: BVA ปี Max+1 (2201 > 2200) คืนค่า null
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_parse_date_rejects_year_above_max(): void
    {
        $this->assertNull($this->invokeParseDateKeyword('01/01/2201'));
    }

    /**
     * test_search_terms_deduplicate_and_cap_at_five()
     * UT-CON-010: จัดรูปช่องว่างและตัดคำค้นซ้ำออก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_search_terms_deduplicate_and_cap_at_five(): void
    {
        $normalized = $this->invokeNormalizeKeyword('  rock   pop rock  live ');

        $this->assertSame('rock pop rock live', $normalized);
        $this->assertSame(['rock', 'pop', 'live'], $this->invokeSearchTerms($normalized));
    }

    /**
     * test_search_terms_boundaries_zero_one_five_six()
     * UT-CON-014: BVA คำค้นว่างหลัง trim คืนสตริงว่างและ searchConcert คืนผลลัพธ์ว่าง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_search_terms_boundaries_zero_one_five_six(): void
    {
        $controller = new ConcertController();

        $this->assertSame('', $this->invokeNormalizeKeyword('   '));
        $this->assertSame([], $controller->searchConcert('   ')->all());
    }

    /**
     * test_search_terms_accepts_min_one_term()
     * UT-CON-021: BVA จำนวนคำค้น Min (1 คำ) คืน 1 คำ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_search_terms_accepts_min_one_term(): void
    {
        $this->assertSame(['rock'], $this->invokeSearchTerms('rock'));
    }

    /**
     * test_search_terms_accepts_max_five_terms()
     * UT-CON-022: BVA จำนวนคำค้น Max (5 คำ) คืนครบทั้ง 5 คำ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_search_terms_accepts_max_five_terms(): void
    {
        $this->assertSame(['t1', 't2', 't3', 't4', 't5'], $this->invokeSearchTerms('t1 t2 t3 t4 t5'));
    }

    /**
     * test_search_terms_truncates_sixth_term()
     * UT-CON-023: BVA จำนวนคำค้น Max+1 (6 คำ) ถูกตัดเหลือ 5 คำ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_search_terms_truncates_sixth_term(): void
    {
        $this->assertSame(['t1', 't2', 't3', 't4', 't5'], $this->invokeSearchTerms('t1 t2 t3 t4 t5 t6'));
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
     * invokeNormalizeKeyword($keyword)
     * เรียกเมธอด private normalizeKeyword() ผ่าน ReflectionMethod
     *
     * @param string $keyword คำค้นหาดิบ
     * @return string คำค้นหาที่จัดรูปแล้ว
     */
    private function invokeNormalizeKeyword(string $keyword): string
    {
        $controller = new ConcertController();
        $method = new ReflectionMethod($controller, 'normalizeKeyword');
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
