<?php

/**
 * SystemAnomalyTest
 * ทดสอบการแปลงสถานะ ชื่อประเภทปัญหา และวันเวลา พ.ศ. ของโมเดล SystemAnomaly
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Models\SystemAnomaly;
use Tests\TestCase;

class SystemAnomalyTest extends TestCase
{
    /**
     * test_formats_status_type_and_buddhist_era_timestamp()
     * UT-ANOM-001: แปลง displayStatus(), statusLabel(), issueTypeLabel() และ formattedDetectedAt() เป็นปี พ.ศ.
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_formats_status_type_and_buddhist_era_timestamp(): void
    {
        $anomaly = new SystemAnomaly([
            'status'      => SystemAnomaly::STATUS_INVESTIGATED,
            'type'        => SystemAnomaly::TYPE_PAYMENT_AMOUNT_MISMATCH,
            'detected_at' => '2026-07-30 10:05:12',
        ]);

        $this->assertSame('investigating', $anomaly->displayStatus());
        $this->assertSame('กำลังตรวจสอบ', $anomaly->statusLabel());
        $this->assertSame('Payment Amount Mismatch', $anomaly->issueTypeLabel());
        $this->assertSame('30/07/2569 10:05:12', $anomaly->formattedDetectedAt());
    }

    /**
     * test_unknown_status_and_type_fallbacks()
     * UT-ANOM-003: คืนค่า fallback เมื่อสถานะหรือประเภทปัญหาไม่อยู่ในรายการที่กำหนด
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_unknown_status_and_type_fallbacks(): void
    {
        $anomaly = new SystemAnomaly([
            'status' => 'CUSTOM_STATE',
            'type'   => 'CUSTOM_TYPE',
        ]);

        $this->assertSame('custom_state', $anomaly->displayStatus());
        $this->assertSame('ไม่ทราบสถานะ', $anomaly->statusLabel());
        $this->assertSame('CUSTOM_TYPE', $anomaly->issueTypeLabel());
    }
}
