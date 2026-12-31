<?php

/**
 * ConcertCreationServiceTest
 * ทดสอบโหมดการเปิดขายและการกรอง HTML ในรายละเอียดคอนเสิร์ต
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\Concert;
use App\Services\ConcertCreationService;
use Illuminate\Support\Carbon;
use ReflectionMethod;
use Tests\TestCase;

class ConcertCreationServiceTest extends TestCase
{
    private const DATES = ['sale_start_date' => '2026-12-01', 'sale_start_time' => '10:30', 'sale_end_date' => '2026-12-20', 'sale_end_time' => '18:00'];

    /**
     * test_sale_now_starts_immediately()
     * UT-CON-051: โหมดเปิดขายทันทีตั้งสถานะ ON_SALE และเริ่มขายตั้งแต่เวลาที่สร้าง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_sale_now_starts_immediately(): void
    {
        $this->travelTo(Carbon::create(2026, 11, 1, 12));
        $result = $this->invokePrivate('resolveSaleSchedule', ['sale_mode' => Concert::SALE_MODE_NOW] + self::DATES);
        $this->assertSame(Concert::STATUS_ON_SALE, $result['status']);
        $this->assertSame('2026-11-01 12:00:00', (string) $result['saleStartDatetime']);
        $this->assertSame('2026-12-20 18:00:00', $result['saleEndDatetime']);
    }

    /**
     * test_scheduled_sale_uses_given_start()
     * UT-CON-052: โหมดตั้งเวลาเปิดขายใช้วันเวลาที่ผู้จัดกรอก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_scheduled_sale_uses_given_start(): void
    {
        $result = $this->invokePrivate('resolveSaleSchedule', ['sale_mode' => Concert::SALE_MODE_SCHEDULED] + self::DATES);
        $this->assertSame(Concert::STATUS_ON_SALE, $result['status']);
        $this->assertSame('2026-12-01 10:30:00', $result['saleStartDatetime']);
    }

    /**
     * test_unpublished_sale_has_no_start()
     * UT-CON-053: โหมดยังไม่เผยแพร่ตั้งสถานะ UNPUBLISHED และไม่มีเวลาเปิดขาย
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_unpublished_sale_has_no_start(): void
    {
        $result = $this->invokePrivate('resolveSaleSchedule', ['sale_mode' => Concert::SALE_MODE_UNPUBLISHED] + self::DATES);
        $this->assertSame(Concert::STATUS_UNPUBLISHED, $result['status']);
        $this->assertNull($result['saleStartDatetime']);
    }

    /**
     * test_description_keeps_only_allowed_tags()
     * UT-CON-054: แท็กที่ไม่อนุญาตถูกตัดออก และแท็กจัดรูปแบบข้อความยังอยู่
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_description_keeps_only_allowed_tags(): void
    {
        $this->assertSame('<p><strong>A</strong></p>linkx()', $this->invokePrivate('sanitizeDescription', ' <p><strong>A</strong></p><a href="/x">link</a><script>x()</script> '));
    }

    /**
     * test_description_removes_quoted_event_attribute()
     * UT-CON-055: attribute คำสั่งแบบมีเครื่องหมายคำพูด (เช่น onclick="...") ถูกตัดออก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_description_removes_quoted_event_attribute(): void
    {
        $this->assertSame('<p>A</p><b>B</b>', $this->invokePrivate('sanitizeDescription', '<p onclick="x()">A</p><b onmouseover=\'y()\'>B</b>'));
    }

    /**
     * test_description_removes_unquoted_event_attribute()
     * UT-CON-056: attribute คำสั่งแบบไม่มีเครื่องหมายคำพูด (onclick=x()) ถูกตัดออก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_description_removes_unquoted_event_attribute(): void
    {
        $this->assertSame('<p>A</p>', $this->invokePrivate('sanitizeDescription', '<p onclick=x()>A</p>'));
    }

    /**
     * invokePrivate($method, $argument)
     * เรียกเมธอด private ของ ConcertCreationService
     *
     * @param string $method ชื่อเมธอด
     * @param mixed $argument ค่าที่ส่งให้เมธอด
     * @return mixed ผลลัพธ์ที่ใช้ตรวจ
     */
    private function invokePrivate(string $method, mixed $argument): mixed
    {
        $service = app(ConcertCreationService::class);

        return (new ReflectionMethod($service, $method))->invoke($service, $argument);
    }
}
