<?php

/**
 * ConcertClosedStatusTest
 * ทดสอบสถานะและข้อความของคอนเสิร์ตที่ผู้จัดปิดแล้ว
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\Concert;
use Tests\TestCase;

class ConcertClosedStatusTest extends TestCase
{
    /**
     * test_concert_closed_by_organizer_before_event_is_completed()
     * UT-CON-049: คอนเสิร์ตที่ผู้จัดปิดก่อนวันแสดงแสดงเป็นเสร็จสิ้นและจองไม่ได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_concert_closed_by_organizer_before_event_is_completed(): void
    {
        $concert = $this->concert(Concert::STATUS_COMPLETED);
        $this->assertTrue($concert->isClosedByOrganizer());
        $this->assertSame(Concert::DISPLAY_COMPLETED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
        $this->assertSame('การแสดงจบแล้ว', $concert->bookingBlockedMessage());
    }

    /**
     * test_blocked_message_when_organizer_closed_sale()
     * UT-CON-050: เมื่อผู้จัดปิดการขาย (STATUS_SALE_CLOSED) ลูกค้าเห็นข้อความ "ปิดการขายบัตรแล้ว"
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_blocked_message_when_organizer_closed_sale(): void
    {
        $concert = $this->concert(Concert::STATUS_SALE_CLOSED);
        $this->assertFalse($concert->canBook());
        $this->assertSame('ปิดการขายบัตรแล้ว', $concert->bookingBlockedMessage());
    }

    /**
     * concert($status)
     * สร้างคอนเสิร์ตที่อยู่ในช่วงขายตามสถานะที่ระบุ
     *
     * @param string $status สถานะ
     * @return Concert ผลลัพธ์ที่ใช้ตรวจ
     */
    private function concert(string $status): Concert
    {
        return new Concert(['status' => $status, 'sale_start_datetime' => now()->subDay(), 'sale_end_datetime' => now()->addDay(), 'event_datetime' => now()->addDays(5)]);
    }
}
