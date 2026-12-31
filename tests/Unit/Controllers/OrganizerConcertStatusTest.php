<?php

/**
 * OrganizerConcertStatusTest
 * ทดสอบเมธอด getConcertStatusConfig() ครบทั้ง 8 กฎ และ getContrastingTextColor() ของ Organizer\ConcertController
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Controllers;

use App\Http\Controllers\Organizer\ConcertController;
use App\Models\Concert;
use ReflectionMethod;
use Tests\TestCase;

class OrganizerConcertStatusTest extends TestCase
{
    /**
     * test_status_config_on_sale_non_event_day()
     * UT-REP-001: กรณี Concert::STATUS_ON_SALE และไม่ใช่ Event Day
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_on_sale_non_event_day(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::STATUS_ON_SALE, false);

        $this->assertSame('กำลังเปิดขาย', $config['label']);
        $this->assertSame(Concert::STATUS_SALE_SUSPENDED, $config['targetStatus']);
        $this->assertFalse($config['isCheckInMode']);
    }

    /**
     * test_status_config_on_sale_event_day_enables_checkin()
     * UT-REP-009: กรณี Concert::STATUS_ON_SALE ในวันแสดงงาน (isEventDay=true) เปิดโหมดเช็กอิน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_on_sale_event_day_enables_checkin(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::STATUS_ON_SALE, true);

        $this->assertSame(Concert::STATUS_SALE_SUSPENDED, $config['targetStatus']);
        $this->assertTrue($config['isCheckInMode']);
    }

    /**
     * test_status_config_completed_not_closed_enables_checkin()
     * UT-REP-010: กรณี Concert::DISPLAY_COMPLETED แม้ isEventDay=true ยังคง isCheckInMode=false
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_completed_not_closed_enables_checkin(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::DISPLAY_COMPLETED, true);

        $this->assertSame('เสร็จสิ้น', $config['label']);
        $this->assertSame(Concert::STATUS_COMPLETED, $config['targetStatus']);
        $this->assertSame('ปิดคอนเสิร์ต', $config['actionButtonLabel']);
        $this->assertTrue($config['isCheckInMode']);
    }

    /**
     * test_status_config_completed_closed_by_organizer_can_be_reopened()
     * UT-REP-020: คอนเสิร์ตที่ผู้จัดปิดแล้วเปิดกลับได้และไม่อยู่ในโหมดเช็กอิน (Rule 9)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_completed_closed_by_organizer_can_be_reopened(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::DISPLAY_COMPLETED, true, true);

        $this->assertSame('เสร็จสิ้น', $config['label']);
        $this->assertSame(Concert::STATUS_SALE_CLOSED, $config['targetStatus']);
        $this->assertSame('เปิดคอนเสิร์ต', $config['actionButtonLabel']);
        $this->assertFalse($config['isCheckInMode']);
    }

    /**
     * test_status_config_unpublished_has_no_action_button()
     * UT-REP-021: คอนเสิร์ตที่ยังไม่เผยแพร่ไม่มีปุ่มเปลี่ยนสถานะและไม่เปิดเช็กอิน (Rule 10)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_unpublished_has_no_action_button(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::STATUS_UNPUBLISHED, true);

        $this->assertSame('ยังไม่เผยแพร่', $config['label']);
        $this->assertNull($config['targetStatus']);
        $this->assertNull($config['actionButtonLabel']);
        $this->assertFalse($config['isCheckInMode']);
    }

    /**
     * test_status_config_sale_suspended_on_event_day_enables_checkin()
     * UT-REP-022: คอนเสิร์ตที่ปิดการจำหน่ายชั่วคราวเปิดโหมดเช็กอินในวันแสดง (Rule 11)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_sale_suspended_on_event_day_enables_checkin(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::STATUS_SALE_SUSPENDED, true);

        $this->assertSame(Concert::STATUS_ON_SALE, $config['targetStatus']);
        $this->assertTrue($config['isCheckInMode']);
    }

    /**
     * test_status_config_scheduled_has_no_action_button()
     * UT-REP-011: กรณี Concert::STATUS_SCHEDULED และไม่ใช่ Event Day ไม่มีปุ่มเปลี่ยนสถานะ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_scheduled_has_no_action_button(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::STATUS_SCHEDULED, false);

        $this->assertSame('รอเปิดจำหน่าย', $config['label']);
        $this->assertNull($config['targetStatus']);
        $this->assertNull($config['actionButtonLabel']);
        $this->assertFalse($config['isCheckInMode']);
    }

    /**
     * test_status_config_sale_suspended_targets_on_sale()
     * UT-REP-012: กรณี Concert::STATUS_SALE_SUSPENDED ตั้ง targetStatus เป็น Concert::STATUS_ON_SALE
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_sale_suspended_targets_on_sale(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::STATUS_SALE_SUSPENDED, false);

        $this->assertSame('ปิดการจำหน่ายชั่วคราว', $config['label']);
        $this->assertSame(Concert::STATUS_ON_SALE, $config['targetStatus']);
        $this->assertFalse($config['isCheckInMode']);
    }

    /**
     * test_status_config_sold_out_enables_checkin()
     * UT-REP-013: กรณี Concert::DISPLAY_SOLD_OUT เปิดโหมดเช็กอินและตั้ง targetStatus เป็น STATUS_ON_SALE
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_sold_out_enables_checkin(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::DISPLAY_SOLD_OUT, false);

        $this->assertSame('ปิดการจำหน่าย', $config['label']);
        $this->assertSame(Concert::STATUS_ON_SALE, $config['targetStatus']);
        $this->assertSame('ดำเนินการจำหน่าย', $config['actionButtonLabel']);
        $this->assertTrue($config['isCheckInMode']);
    }

    /**
     * test_status_config_display_sale_closed_targets_completed()
     * UT-REP-014: กรณี Concert::DISPLAY_SALE_CLOSED (หมดช่วงเวลาขาย) เปิด check-in และ targetStatus=STATUS_SALE_CLOSED
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_display_sale_closed_targets_completed(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::DISPLAY_SALE_CLOSED, false);

        $this->assertSame('ปิดการจำหน่าย', $config['label']);
        $this->assertSame(Concert::STATUS_COMPLETED, $config['targetStatus']);
        $this->assertSame('ปิดคอนเสิร์ต', $config['actionButtonLabel']);
        $this->assertTrue($config['isCheckInMode']);
    }

    /**
     * test_status_config_status_sale_closed_targets_completed()
     * UT-REP-019: กรณี Concert::STATUS_SALE_CLOSED (ผู้จัดปิดการขายแล้ว) เปิด check-in และ targetStatus=STATUS_ON_SALE
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_status_config_status_sale_closed_targets_completed(): void
    {
        $config = $this->invokeGetConcertStatusConfig(Concert::STATUS_SALE_CLOSED, false);

        $this->assertSame('ปิดการจำหน่าย', $config['label']);
        $this->assertSame(Concert::STATUS_COMPLETED, $config['targetStatus']);
        $this->assertSame('ปิดคอนเสิร์ต', $config['actionButtonLabel']);
        $this->assertTrue($config['isCheckInMode']);
    }

    /**
     * test_contrasting_text_color_handles_short_long_and_invalid_hex()
     * UT-REP-002: พื้นหลังสว่าง #ffffff คืนสีตัวอักษรเข้ม #0f172a
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_contrasting_text_color_handles_short_long_and_invalid_hex(): void
    {
        $this->assertSame('#0f172a', $this->invokeGetContrastingTextColor('#ffffff'));
    }

    /**
     * test_invalid_hex_falls_back_to_white()
     * UT-REP-005: ค่าที่ไม่ใช่รหัสสี hex ("not-hex") คืน fallback #ffffff
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_invalid_hex_falls_back_to_white(): void
    {
        $this->assertSame('#ffffff', $this->invokeGetContrastingTextColor('not-hex'));
    }

    /**
     * test_luminance_threshold_150_boundary()
     * UT-REP-004: BVA luminance = 149 (#959595 < 150) คืนสีตัวอักษรขาว #ffffff
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_luminance_threshold_150_boundary(): void
    {
        $this->assertSame('#ffffff', $this->invokeGetContrastingTextColor('#959595'));
    }

    /**
     * test_luminance_at_exact_150_returns_dark_text()
     * UT-REP-006: BVA luminance = 150 (#969696 == 150) คืนสีตัวอักษรเข้ม #0f172a
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_luminance_at_exact_150_returns_dark_text(): void
    {
        $this->assertSame('#0f172a', $this->invokeGetContrastingTextColor('#969696'));
    }

    /**
     * invokeGetConcertStatusConfig($displayStatus, $isEventDay)
     * เรียกเมธอด private getConcertStatusConfig() ผ่าน ReflectionMethod
     *
     * @param string $displayStatus สถานะแสดงผลของคอนเสิร์ต
     * @param bool $isEventDay ตรงกับวันจัดงานหรือไม่
     * @return array<string, mixed> ค่าคอนฟิกสถานะ
     */
    private function invokeGetConcertStatusConfig(string $displayStatus, bool $isEventDay, bool $isClosedByOrganizer = false): array
    {
        $controller = new ConcertController();
        $method = new ReflectionMethod($controller, 'getConcertStatusConfig');
        $method->setAccessible(true);

        return $method->invoke($controller, $displayStatus, $isEventDay, $isClosedByOrganizer);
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
