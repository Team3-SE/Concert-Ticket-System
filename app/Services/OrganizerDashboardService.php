<?php

/**
 * OrganizerDashboardService
 * รวมและคำนวณข้อมูลรายงานการขายสำหรับแผงควบคุมผู้จัด
 * Author : 67160434 จิตฏิยากร โสภา
 * Created : 30/11/2569
 * Updated : 02/12/2569 67160434 จิตฏิยากร โสภา
 */

namespace App\Services;

use App\Models\Concert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OrganizerDashboardService
{
    /**
     * getDashboardData($organizationId, $viewMode, $selectedMonth, $selectedYear)
     * สร้างข้อมูล KPI กราฟ และสัดส่วนการชำระเงินตามช่วงเวลาที่เลือก
     *
     * @param  int  $organizationId รหัสองค์กรผู้จัด
     * @param  string  $viewMode รูปแบบรายเดือนหรือรายปี
     * @param  int  $selectedMonth เดือนที่เลือก
     * @param  int  $selectedYear ปี พ.ศ. ที่เลือก
     * @return array ข้อมูลทั้งหมดสำหรับแสดงหน้า Dashboard
     */
    public function getDashboardData(int $organizationId, string $viewMode, int $selectedMonth, int $selectedYear): array
    {
        $year = $selectedYear - 543;
        $range = $viewMode === 'month'
            ? $this->getMonthRange($year, $selectedMonth)
            : $this->getYearRange($year);

        $periodRevenue = $this->getCompletedRevenue($organizationId, $range['start'], $range['end']);
        $previousRange = $viewMode === 'month'
            ? $this->getPreviousMonthRange($year, $selectedMonth)
            : $this->getPreviousYearRange($year);
        $previousRevenue = $this->getCompletedRevenue($organizationId, $previousRange['start'], $previousRange['end']);
        $growthPercent = $previousRevenue > 0
            ? (($periodRevenue - $previousRevenue) / $previousRevenue) * 100
            : 0;

        $ticketSoldCount = DB::table('ticket')
            ->join('zone', 'ticket.t_zone_id', '=', 'zone.z_id')
            ->join('concert', 'zone.z_concert_id', '=', 'concert.c_id')
            ->where('concert.c_organization_id', $organizationId)
            ->whereNull('concert.deleted_at')
            ->where('ticket.status', 'valid')
            ->whereBetween('concert.event_datetime', [$range['start'], $range['end']])
            ->count();

        $ticketCapacity = (int) DB::table('zone')
            ->join('concert', 'zone.z_concert_id', '=', 'concert.c_id')
            ->where('concert.c_organization_id', $organizationId)
            ->whereNull('concert.deleted_at')
            ->whereBetween('concert.event_datetime', [$range['start'], $range['end']])
            ->sum('zone.capacity');

        $bookingQuery = DB::table('booking')
            ->join('zone', 'booking.b_zone_id', '=', 'zone.z_id')
            ->join('concert', 'zone.z_concert_id', '=', 'concert.c_id')
            ->where('concert.c_organization_id', $organizationId)
            ->whereNull('concert.deleted_at')
            ->whereBetween('concert.event_datetime', [$range['start'], $range['end']]);

        $totalBookingCount = (clone $bookingQuery)->count();
        $expiredBookingCount = (clone $bookingQuery)
            ->where(function ($query) {
                $query->where('booking.status', 'EXPIRED')
                    ->orWhere(function ($expiredQuery) {
                        $expiredQuery->where('booking.status', 'PENDING_PAYMENT')
                            ->whereNotNull('booking.expiry_time')
                            ->where('booking.expiry_time', '<', now());
                    });
            })
            ->count();

        $chartData = $viewMode === 'month'
            ? $this->getDailyRevenue($organizationId, $year, $selectedMonth)
            : $this->getMonthlyRevenue($organizationId, $year);
        $axisData = $this->getChartAxis($chartData);

        return [
            'periodRevenue' => $periodRevenue,
            'growthPercent' => $growthPercent,
            'ticketSoldCount' => $ticketSoldCount,
            'ticketCapacity' => $ticketCapacity,
            'salesPercent' => $ticketCapacity > 0 ? ($ticketSoldCount / $ticketCapacity) * 100 : 0,
            'expiredBookingCount' => $expiredBookingCount,
            'expiredPercent' => $totalBookingCount > 0 ? ($expiredBookingCount / $totalBookingCount) * 100 : 0,
            'concertCount' => Concert::query()
                ->where('c_organization_id', $organizationId)
                ->whereBetween('event_datetime', [$range['start'], $range['end']])
                ->count(),
            'activeConcertCount' => Concert::query()
                ->where('c_organization_id', $organizationId)
                ->whereBetween('event_datetime', [$range['start'], $range['end']])
                ->whereDisplayStatus(Concert::STATUS_ON_SALE)
                ->count(),
            'chartData' => $chartData,
            'chartAxisMaximum' => $axisData['maximum'],
            'chartAxisLevels' => $axisData['levels'],
            'paymentData' => $this->getPaymentMethodPercentages($organizationId, $range['start'], $range['end']),
        ];
    }

    /**
     * getMonthRange($year, $month)
     * สร้างช่วงเวลาของหนึ่งเดือน
     *
     * @param  int  $year ปี ค.ศ.
     * @param  int  $month เดือน 1-12
     * @return array{start: Carbon, end: Carbon} ช่วงเวลาเดือน
     */
    private function getMonthRange(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1, 0, 0, 0, config('app.timezone'));
        return ['start' => $start, 'end' => $start->copy()->endOfMonth()];
    }

    /**
     * getYearRange($year)
     * สร้างช่วงเวลาของหนึ่งปี
     *
     * @param  int  $year ปี ค.ศ.
     * @return array{start: Carbon, end: Carbon} ช่วงเวลาปี
     */
    private function getYearRange(int $year): array
    {
        $start = Carbon::create($year, 1, 1, 0, 0, 0, config('app.timezone'));
        return ['start' => $start, 'end' => $start->copy()->endOfYear()];
    }

    /**
     * getPreviousMonthRange($year, $month)
     * สร้างช่วงเวลาเดือนก่อนหน้า
     *
     * @param  int  $year ปี ค.ศ.
     * @param  int  $month เดือน 1-12
     * @return array{start: Carbon, end: Carbon} ช่วงเวลาเดือนก่อนหน้า
     */
    private function getPreviousMonthRange(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1, 0, 0, 0, config('app.timezone'))->subMonth();
        return ['start' => $start, 'end' => $start->copy()->endOfMonth()];
    }

    /**
     * getPreviousYearRange($year)
     * สร้างช่วงเวลาปีก่อนหน้า
     *
     * @param  int  $year ปี ค.ศ.
     * @return array{start: Carbon, end: Carbon} ช่วงเวลาปีก่อนหน้า
     */
    private function getPreviousYearRange(int $year): array
    {
        $start = Carbon::create($year - 1, 1, 1, 0, 0, 0, config('app.timezone'));
        return ['start' => $start, 'end' => $start->copy()->endOfYear()];
    }

    /**
     * getCompletedRevenue($organizationId, $start, $end)
     * รวมรายได้จากรายการชำระเงินที่สำเร็จ
     *
     * @param  int  $organizationId รหัสองค์กร
     * @param  Carbon  $start วันเริ่มช่วงเวลา
     * @param  Carbon  $end วันสิ้นสุดช่วงเวลา
     * @return float ยอดรายได้รวม
     */
    private function getCompletedRevenue(int $organizationId, Carbon $start, Carbon $end): float
    {
        return (float) DB::table('payment_attempt')
            ->join('payment_intent', 'payment_attempt.pa_payment_intent_id', '=', 'payment_intent.pi_id')
            ->join('booking', 'payment_intent.pi_booking_id', '=', 'booking.b_id')
            ->join('zone', 'booking.b_zone_id', '=', 'zone.z_id')
            ->join('concert', 'zone.z_concert_id', '=', 'concert.c_id')
            ->where('concert.c_organization_id', $organizationId)
            ->whereNull('concert.deleted_at')
            ->where('payment_attempt.status', 'COMPLETED')
            ->whereBetween('concert.event_datetime', [$start, $end])
            ->sum('payment_attempt.amount');
    }

    /**
     * getDailyRevenue($organizationId, $year, $month)
     * รวมรายได้รายวันในเดือนที่เลือก
     *
     * @param  int  $organizationId รหัสองค์กร
     * @param  int  $year ปี ค.ศ.
     * @param  int  $month เดือน 1-12
     * @return array<int, float> รายได้รายวัน
     */
    private function getDailyRevenue(int $organizationId, int $year, int $month): array
    {
        $range = $this->getMonthRange($year, $month);
        $rows = $this->getRevenueRows($organizationId, $range['start'], $range['end'])
            ->selectRaw('DAY(COALESCE(payment_attempt.paid_at, payment_attempt.updated_at)) AS day_number, SUM(payment_attempt.amount) AS revenue')
            ->groupBy(DB::raw('DAY(COALESCE(payment_attempt.paid_at, payment_attempt.updated_at))'))
            ->pluck('revenue', 'day_number');

        $dailyRevenue = [];
        $dayCount = (int) $range['start']->copy()->daysInMonth;
        for ($day = 1; $day <= $dayCount; $day++) {
            $dailyRevenue[$day] = (float) ($rows[$day] ?? 0);
        }
        return $dailyRevenue;
    }

    /**
     * getMonthlyRevenue($organizationId, $year)
     * รวมรายได้รายเดือนในปีที่เลือก
     *
     * @param  int  $organizationId รหัสองค์กร
     * @param  int  $year ปี ค.ศ.
     * @return array<int, float> รายได้รายเดือน
     */
    private function getMonthlyRevenue(int $organizationId, int $year): array
    {
        $range = $this->getYearRange($year);
        $rows = $this->getRevenueRows($organizationId, $range['start'], $range['end'])
            ->selectRaw('MONTH(COALESCE(payment_attempt.paid_at, payment_attempt.updated_at)) AS month_number, SUM(payment_attempt.amount) AS revenue')
            ->groupBy(DB::raw('MONTH(COALESCE(payment_attempt.paid_at, payment_attempt.updated_at))'))
            ->pluck('revenue', 'month_number');

        $monthlyRevenue = [];
        for ($month = 1; $month <= 12; $month++) {
            $monthlyRevenue[$month] = (float) ($rows[$month] ?? 0);
        }
        return $monthlyRevenue;
    }

    /**
     * getRevenueRows($organizationId, $start, $end)
     * สร้าง Query รายได้สำเร็จที่กรองตามองค์กร
     *
     * @param  int  $organizationId รหัสองค์กร
     * @param  Carbon  $start วันเริ่มช่วงเวลา
     * @param  Carbon  $end วันสิ้นสุดช่วงเวลา
     * @return \Illuminate\Database\Query\Builder รายการชำระเงินสำเร็จ
     */
    private function getRevenueRows(int $organizationId, Carbon $start, Carbon $end)
    {
        return DB::table('payment_attempt')
            ->join('payment_intent', 'payment_attempt.pa_payment_intent_id', '=', 'payment_intent.pi_id')
            ->join('booking', 'payment_intent.pi_booking_id', '=', 'booking.b_id')
            ->join('zone', 'booking.b_zone_id', '=', 'zone.z_id')
            ->join('concert', 'zone.z_concert_id', '=', 'concert.c_id')
            ->where('concert.c_organization_id', $organizationId)
            ->whereNull('concert.deleted_at')
            ->where('payment_attempt.status', 'COMPLETED')
            // เวลาที่ชำระสำเร็จคือ paid_at (สำรองด้วย updated_at ถ้าไม่มี)
            ->whereRaw('COALESCE(payment_attempt.paid_at, payment_attempt.updated_at) BETWEEN ? AND ?', [$start, $end]);
    }

    /**
     * getChartAxis($chartData)
     * คำนวณแกนกราฟเป็นสเกลกลมพร้อม 5 ระดับ
     *
     * @param  array<int, float>  $chartData ข้อมูลกราฟ
     * @return array{maximum: int, levels: array<int, int>} สเกลแกนกราฟ
     */
    private function getChartAxis(array $chartData): array
    {
        $highestValue = (float) max([0, ...array_values($chartData)]);
        $roughStep = $highestValue > 0 ? $highestValue / 4 : 100000;
        $magnitude = 10 ** (int) floor(log10(max($roughStep, 1)));
        $normalizedStep = $roughStep / $magnitude;
        $niceNormalizedStep = $normalizedStep <= 1 ? 1 : ($normalizedStep <= 2 ? 2 : ($normalizedStep <= 5 ? 5 : 10));
        $step = $niceNormalizedStep * $magnitude;
        $maximum = max((int) (4 * $step), (int) $step);
        $levels = [];
        for ($level = 0; $level <= 4; $level++) {
            $levels[] = (int) ($maximum / 4 * $level);
        }
        return ['maximum' => $maximum, 'levels' => $levels];
    }

    /**
     * getPaymentMethodPercentages($organizationId, $start, $end)
     * คำนวณสัดส่วนช่องทางชำระเงิน
     *
     * @param  int  $organizationId รหัสองค์กร
     * @param  Carbon  $start วันเริ่มช่วงเวลา
     * @param  Carbon  $end วันสิ้นสุดช่วงเวลา
     * @return array{promptpay: float, creditCard: float} สัดส่วนเปอร์เซ็นต์
     */
    private function getPaymentMethodPercentages(int $organizationId, Carbon $start, Carbon $end): array
    {
        $rows = DB::table('payment_attempt')
            ->join('payment_intent', 'payment_attempt.pa_payment_intent_id', '=', 'payment_intent.pi_id')
            ->join('booking', 'payment_intent.pi_booking_id', '=', 'booking.b_id')
            ->join('zone', 'booking.b_zone_id', '=', 'zone.z_id')
            ->join('concert', 'zone.z_concert_id', '=', 'concert.c_id')
            ->where('concert.c_organization_id', $organizationId)
            ->whereNull('concert.deleted_at')
            ->where('payment_attempt.status', 'COMPLETED')
            ->whereBetween('concert.event_datetime', [$start, $end])
            ->selectRaw('payment_attempt.method, COUNT(*) AS payment_count')
            ->groupBy('payment_attempt.method')
            ->pluck('payment_count', 'method');

        $totalCount = (int) $rows->sum();
        $promptPayCount = (int) ($rows['PROMPTPAY'] ?? 0);
        $creditCardCount = (int) ($rows['CREDIT_CARD'] ?? 0);
        return [
            'promptpay' => $totalCount > 0 ? round(($promptPayCount / $totalCount) * 100, 1) : 0,
            'creditCard' => $totalCount > 0 ? round(($creditCardCount / $totalCount) * 100, 1) : 0,
        ];
    }
}
