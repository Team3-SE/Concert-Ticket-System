<?php

/**
 * BookingPaymentStatusTest
 * ทดสอบสถานะการชำระเงินและการออกรหัสคำสั่งซื้อของ Booking
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\Booking;
use App\Models\Concert;
use App\Models\CustomerOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class BookingPaymentStatusTest extends TestCase
{
    use CreatesTestingSchema;

    /**
     * test_payment_status($status, $expiresInSeconds, $expected)
     * UT-BOOK-043 ถึง UT-BOOK-047: สรุปสถานะการชำระเงินจากสถานะการจองและเวลาหมดอายุ
     *
     * @param string $status สถานะ
     * @param int $expiresInSeconds เวลาหมดอายุเทียบกับตอนนี้ (วินาที)
     * @param string $expected ผลที่คาดหวัง
     * @return void ไม่มีค่าส่งกลับ
     */
    #[DataProvider('statuses')]
    public function test_payment_status(string $status, int $expiresInSeconds, string $expected): void
    {
        $this->freezeTime();
        $booking = new Booking(['status' => $status, 'expiry_time' => now()->addSeconds($expiresInSeconds)]);
        $this->assertSame($expected, $booking->paymentStatus());
    }

    /**
     * statuses()
     * ชุดข้อมูลทดสอบ (ชื่อชุดขึ้นต้นด้วยรหัสเทสเคส)
     *
     * @return array ชุดข้อมูล
     */
    public static function statuses(): array
    {
        return [
            'UT-BOOK-043 confirmed'             => [Booking::STATUS_CONFIRMED, -60, 'paid'],
            'UT-BOOK-044 pending'               => [Booking::STATUS_PENDING_PAYMENT, 60, 'pending'],
            'UT-BOOK-045 pending expired'       => [Booking::STATUS_PENDING_PAYMENT, -60, 'expired'],
            'UT-BOOK-046 cancelled before time' => [Booking::STATUS_CANCELLED, 60, 'failed'],
            'UT-BOOK-047 cancelled expired'     => [Booking::STATUS_CANCELLED, -60, 'expired'],
        ];
    }

    /**
     * test_generate_order_code_uses_higher_of_reserved_and_issued()
     * UT-BOOK-048: รหัสคำสั่งซื้อใหม่ต่อจากเลขที่สูงกว่าระหว่างเลขที่จองไว้กับเลขที่ออกไปแล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_generate_order_code_uses_higher_of_reserved_and_issued(): void
    {
        $this->setUpTestingSchema();
        $concert = new Concert(['concert_code' => 'C0024']);
        Booking::create(['b_user_id' => 1, 'b_zone_id' => 1, 'booking_code' => 'BK-1', 'order_code_reserved' => 'ORD-C000024-000007']);
        CustomerOrder::create(['uo_booking_id' => 1, 'uo_payment_attempt_id' => 1, 'order_code' => 'ORD-C000024-000005']);
        $this->assertSame('ORD-C000024-000008', Booking::generateOrderCode($concert));
        CustomerOrder::create(['uo_booking_id' => 2, 'uo_payment_attempt_id' => 2, 'order_code' => 'ORD-C000024-000012']);
        $this->assertSame('ORD-C000024-000013', Booking::generateOrderCode($concert));
    }
}
