<?php

/**
 * TicketReissueServiceTest
 * ทดสอบเงื่อนไขการออกตั๋วใหม่
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\Booking;
use App\Models\Concert;
use App\Models\Ticket;
use App\Services\TicketReissueService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TicketReissueServiceTest extends TestCase
{
    /**
     * test_unpaid_booking_cannot_be_reissued()
     * UT-TKT-018: ตั๋วของการจองที่ยังไม่ชำระเงินหรือถูกยกเลิกออกใหม่ไม่ได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_unpaid_booking_cannot_be_reissued(): void
    {
        $service = app(TicketReissueService::class);
        $ticket = new Ticket(['status' => Ticket::STATUS_VALID, 'is_used' => false]);
        $concert = new Concert(['status' => Concert::STATUS_SALE_CLOSED, 'event_datetime' => now()->addDay()]);
        $service->assertReissuable($ticket, new Booking(['status' => Booking::STATUS_CONFIRMED]), $concert);

        foreach ([Booking::STATUS_PENDING_PAYMENT, Booking::STATUS_CANCELLED] as $status) {
            try {
                $service->assertReissuable($ticket, new Booking(['status' => $status, 'expiry_time' => now()->addMinute()]), $concert);
                $this->fail("{$status} must be rejected");
            } catch (ValidationException $exception) {
                $this->assertSame(['ticket' => ['การจองนี้ยังไม่ชำระเงินหรือถูกยกเลิกแล้ว ออกตั๋วใหม่ไม่ได้']], $exception->errors());
            }
        }
    }
}
