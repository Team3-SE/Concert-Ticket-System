<?php

/**
 * OrganizerDashboardServiceTest
 * ทดสอบการคำนวณสเกลแกนกราฟ 5 ระดับใน OrganizerDashboardService
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Services\OrganizerDashboardService;
use ReflectionMethod;
use Tests\TestCase;

class OrganizerDashboardServiceTest extends TestCase
{
    /**
     * test_chart_axis_generates_five_nice_levels()
     * UT-REP-003: getChartAxis() สร้างสเกลเริ่มต้นที่ 400000 เมื่อข้อมูลเป็นศูนย์ทั้งหมด
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_chart_axis_generates_five_nice_levels(): void
    {
        $axis = $this->invokeGetChartAxis([0, 0, 0]);

        $this->assertSame(400000, $axis['maximum']);
        $this->assertSame([0, 100000, 200000, 300000, 400000], $axis['levels']);
    }

    /**
     * test_chart_axis_scales_positive_revenues()
     * UT-REP-007: getChartAxis() ปรับสเกลเลขกลมตามยอดรายได้สูงสุด
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_chart_axis_scales_positive_revenues(): void
    {
        $axis = $this->invokeGetChartAxis([1200, 7500]);

        $this->assertSame(8000, $axis['maximum']);
        $this->assertSame([0, 2000, 4000, 6000, 8000], $axis['levels']);
    }

    /**
     * test_chart_axis_at_min_positive_value_one()
     * UT-REP-008: getChartAxis() ที่ค่าบวกต่ำสุด 1 คืน maximum=4 และ levels 0..4
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_chart_axis_at_min_positive_value_one(): void
    {
        $axis = $this->invokeGetChartAxis([0, 1, 0]);

        $this->assertSame(4, $axis['maximum']);
        $this->assertSame([0, 1, 2, 3, 4], $axis['levels']);
    }

    /**
     * invokeGetChartAxis($chartData)
     * เรียกเมธอด private getChartAxis() ผ่าน ReflectionMethod
     *
     * @param array<int, float|int> $chartData ข้อมูลกราฟ
     * @return array{maximum: int, levels: array<int, int>} ค่าสเกลแกนกราฟ
     */
    private function invokeGetChartAxis(array $chartData): array
    {
        $service = new OrganizerDashboardService();
        $method = new ReflectionMethod($service, 'getChartAxis');
        $method->setAccessible(true);

        return $method->invoke($service, $chartData);
    }
}
