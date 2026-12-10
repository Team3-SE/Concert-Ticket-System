<?php

/**
 * PaymentCalculationTest
 * ทดสอบขอบเขตและการปัดเศษค่าประกัน 5% กับยอดชำระรวมใน PaymentController
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Controllers;

use App\Http\Controllers\User\PaymentController;
use App\Models\Booking;
use ReflectionMethod;
use Tests\TestCase;

class PaymentCalculationTest extends TestCase
{
    /**
     * test_zero_subtotal_and_decimal_protection_rounding()
     * UT-PAY-019: BVA ยอดบัตร 0.00 บาทพร้อมประกัน 1 ตัวเลือก คืนค่าประกัน 0.00 และยอดรวม 30.00
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_zero_subtotal_and_decimal_protection_rounding(): void
    {
        $booking = new Booking(['total_amount' => 0.00]);

        $this->assertSame(0.00, $this->invokeFee($booking, ['show']));
        $this->assertSame(30.00, $this->invokeAmount($booking, ['show']));
    }

    /**
     * test_decimal_subtotal_protection_rounding()
     * UT-PAY-020: ยอดบัตรทศนิยม 99.99 บาทพร้อมประกัน 1 ตัวเลือก ปัดเศษค่าประกันเป็น 5.00 และยอดรวม 134.99
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_decimal_subtotal_protection_rounding(): void
    {
        $booking = new Booking(['total_amount' => 99.99]);

        $this->assertSame(5.00, $this->invokeFee($booking, ['show']));
        $this->assertSame(134.99, $this->invokeAmount($booking, ['show']));
    }

    /**
     * invokeFee($booking, $protection)
     * เรียกเมธอด private calculateProtectionFee() ผ่าน ReflectionMethod
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param array<int, string> $protection ตัวเลือกประกัน
     * @return float ค่าประกันรวม
     */
    private function invokeFee(Booking $booking, array $protection): float
    {
        $controller = new PaymentController();
        $method = new ReflectionMethod($controller, 'calculateProtectionFee');
        $method->setAccessible(true);

        return $method->invoke($controller, $booking, $protection);
    }

    /**
     * invokeAmount($booking, $protection)
     * เรียกเมธอด private calculateAmount() ผ่าน ReflectionMethod
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param array<int, string> $protection ตัวเลือกประกัน
     * @return float ยอดชำระรวม
     */
    private function invokeAmount(Booking $booking, array $protection): float
    {
        $controller = new PaymentController();
        $method = new ReflectionMethod($controller, 'calculateAmount');
        $method->setAccessible(true);

        return $method->invoke($controller, $booking, $protection);
    }
}
