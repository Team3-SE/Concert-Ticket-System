<?php

/**
 * AnomalyReportServiceTest
 * ทดสอบรายการประเภทปัญหาและเงื่อนไขการระงับบัญชีใน AnomalyReportService
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\AppUser;
use App\Models\Booking;
use App\Models\SystemAnomaly;
use App\Services\AnomalyReportService;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class AnomalyReportServiceTest extends TestCase
{
    use CreatesTestingSchema;

    /**
     * setUp()
     * เตรียมฐานข้อมูลจำลองใน RAM ก่อนทดสอบ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();
    }

    /**
     * test_can_suspend_user_true_for_active_customer()
     * UT-ANOM-002: getDetails() คืน can_suspend_user=true เมื่อ causedBy เป็น Customer ที่ active
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_can_suspend_user_true_for_active_customer(): void
    {
        $customer = AppUser::create([
            'email'          => 'cust@example.test',
            'role'           => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_ACTIVE,
        ]);
        $report = $this->seedAnomaly($customer->u_id, 'ANM-001');

        $details = (app(AnomalyReportService::class))->getDetails($report);

        $this->assertTrue($details['can_suspend_user']);
    }

    /**
     * test_can_suspend_user_false_for_banned_customer()
     * UT-ANOM-004: getDetails() คืน can_suspend_user=false เมื่อ Customer ถูกแบนอยู่แล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_can_suspend_user_false_for_banned_customer(): void
    {
        $customer = AppUser::create([
            'email'          => 'banned@example.test',
            'role'           => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_BANNED,
        ]);
        $report = $this->seedAnomaly($customer->u_id, 'ANM-002');

        $details = (app(AnomalyReportService::class))->getDetails($report);

        $this->assertFalse($details['can_suspend_user']);
    }

    /**
     * test_can_suspend_user_false_for_non_customer_role()
     * UT-ANOM-005: getDetails() คืน can_suspend_user=false เมื่อ causedBy ไม่ใช่ role USER
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_can_suspend_user_false_for_non_customer_role(): void
    {
        $organizer = AppUser::create([
            'email'          => 'org@example.test',
            'role'           => AppUser::ROLE_ORGANIZER,
            'account_status' => AppUser::STATUS_ACTIVE,
        ]);
        $report = $this->seedAnomaly($organizer->u_id, 'ANM-003');

        $details = (app(AnomalyReportService::class))->getDetails($report);

        $this->assertFalse($details['can_suspend_user']);
    }

    /**
     * test_can_suspend_user_false_when_caused_by_is_null()
     * UT-ANOM-006: getDetails() คืน can_suspend_user=false และ user_id=null เมื่อไม่มี causedBy
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_can_suspend_user_false_when_caused_by_is_null(): void
    {
        $report = $this->seedAnomaly(null, 'ANM-004');

        $details = (app(AnomalyReportService::class))->getDetails($report);

        $this->assertFalse($details['can_suspend_user']);
        $this->assertNull($details['user_id']);
    }

    /**
     * test_issue_types_returns_expected_keys()
     * UT-ANOM-007: issueTypes() คืนรายการประเภทปัญหาครบถ้วนตรงตามลำดับ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_issue_types_returns_expected_keys(): void
    {
        $expected = [
            'Seat Hoarding Abuse',
            'Payment Fraud / Card Testing',
            'Payment Amount Mismatch',
            'Late Payment',
        ];

        $this->assertSame($expected, (app(AnomalyReportService::class))->issueTypes());
    }

    /**
     * seedAnomaly($causedByUserId, $code)
     * สร้าง Booking และ SystemAnomaly สำหรับทดสอบ getDetails()
     *
     * @param int|null $causedByUserId รหัสผู้ใช้ที่ก่อเหตุ
     * @param string $code รหัส anomaly_code
     * @return SystemAnomaly รายงานที่บันทึกแล้ว
     */
    private function seedAnomaly(?int $causedByUserId, string $code): SystemAnomaly
    {
        $booking = Booking::create([
            'b_user_id'           => $causedByUserId ?? 1,
            'b_zone_id'           => 1,
            'booking_code'        => 'BK-' . $code,
            'order_code_reserved' => 'ORD-' . $code,
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot'  => 'Zone A',
            'total_amount'        => 1000,
            'status'              => Booking::STATUS_PENDING_PAYMENT,
        ]);

        return SystemAnomaly::create([
            'sa_booking_id'        => $booking->b_id,
            'sa_caused_by_user_id' => $causedByUserId,
            'type'                 => SystemAnomaly::TYPE_PAYMENT_AMOUNT_MISMATCH,
            'status'               => SystemAnomaly::STATUS_UNRESOLVED,
            'anomaly_code'         => $code,
            'detected_at'          => now(),
        ]);
    }
}
