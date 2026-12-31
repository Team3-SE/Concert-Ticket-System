<?php

/**
 * CheckBookingServiceTest
 * ทดสอบข้อความวิธีชำระเงินในหน้าตรวจสอบการจองของ Admin
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\PaymentAttempt;
use App\Services\CheckBookingService;
use ReflectionMethod;
use Tests\TestCase;

class CheckBookingServiceTest extends TestCase
{
    /**
     * test_label_without_attempt()
     * UT-REP-023: การจองที่ยังไม่เคยเริ่มชำระเงินแสดงขีดแทนวิธีชำระเงิน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_label_without_attempt(): void
    {
        $this->assertSame('—', $this->label(null));
    }

    /**
     * test_label_for_promptpay()
     * UT-REP-024: การชำระผ่าน PromptPay แสดง "พร้อมเพย์"
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_label_for_promptpay(): void
    {
        $this->assertSame('พร้อมเพย์', $this->label(new PaymentAttempt(['method' => 'PROMPTPAY'])));
    }

    /**
     * test_label_for_card_shows_brand_and_last_four()
     * UT-REP-025: การชำระด้วยบัตรแสดงยี่ห้อและเลข 4 ตัวท้าย
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_label_for_card_shows_brand_and_last_four(): void
    {
        $this->assertSame('บัตรเครดิต (VISA 4242)', $this->label(new PaymentAttempt(['method' => 'CREDIT_CARD', 'gateway_snapshot' => ['card' => ['brand' => 'VISA', 'last4' => '4242']]])));
    }

    /**
     * test_label_for_card_never_shows_incomplete_or_full_number()
     * UT-REP-026: เมื่อเลขท้ายบัตรไม่ใช่ 4 หลัก ระบบไม่แสดงตัวเลขบัตร
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_label_for_card_never_shows_incomplete_or_full_number(): void
    {
        foreach ([[], ['card' => ['brand' => 'VISA', 'last4' => '42']], ['card' => ['brand' => 'VISA', 'last4' => '4242424242424242']]] as $snapshot) {
            $this->assertSame('บัตรเครดิต', $this->label(new PaymentAttempt(['method' => 'CREDIT_CARD', 'gateway_snapshot' => $snapshot])));
        }
    }

    /**
     * label($attempt)
     * เรียก paymentMethodLabel() ผ่าน ReflectionMethod
     *
     * @param PaymentAttempt|null $attempt รายการชำระเงิน
     * @return string ผลลัพธ์ที่ใช้ตรวจ
     */
    private function label(?PaymentAttempt $attempt): string
    {
        $service = app(CheckBookingService::class);

        return (new ReflectionMethod($service, 'paymentMethodLabel'))->invoke($service, $attempt);
    }
}
