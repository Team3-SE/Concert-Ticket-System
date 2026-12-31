<?php

/**
 * DashboardController (Organizer)
 * แผงควบคุมของ Organizer: รายงานภาพรวมการขาย (หน้าแรกหลัง login)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 31/12/2569 67160300 มนพัทธ์ สุธัญไพศาล
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Services\OrganizerDashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    /**
     * index()
     * แสดงหน้าแผงควบคุมและส่งข้อมูลสรุปไปยัง View
     *
     * @param  Request  $request ค่าตัวกรองมุมมอง เดือน และปี
     * @param  OrganizerDashboardService  $dashboardService บริการสรุปข้อมูล Dashboard
     * @return \Illuminate\Contracts\View\View หน้าจอแผงควบคุม
     */
    public function index(Request $request, OrganizerDashboardService $dashboardService)
    {
        $organizationId = (int) Auth::user()->u_organization_id;
        $viewMode = $request->string('view')->toString() === 'year' ? 'year' : 'month';
        $currentBuddhistYear = (int) now()->format('Y') + 543;
        $selectedYear = (int) $request->input('year', $currentBuddhistYear);
        $selectedYear = max(2564, min($currentBuddhistYear, $selectedYear));
        $selectedMonth = (int) $request->input('month', (int) now()->format('n'));
        $selectedMonth = max(1, min(12, $selectedMonth));

        $monthNames = [
            1 => 'มกราคม',
            2 => 'กุมภาพันธ์',
            3 => 'มีนาคม',
            4 => 'เมษายน',
            5 => 'พฤษภาคม',
            6 => 'มิถุนายน',
            7 => 'กรกฎาคม',
            8 => 'สิงหาคม',
            9 => 'กันยายน',
            10 => 'ตุลาคม',
            11 => 'พฤศจิกายน',
            12 => 'ธันวาคม',
        ];

        $dashboardData = $dashboardService->getDashboardData(
            $organizationId,
            $viewMode,
            $selectedMonth,
            $selectedYear
        );

        return view('organizer.dashboard', [
            'viewMode' => $viewMode,
            'selectedMonth' => $selectedMonth,
            'selectedYear' => $selectedYear,
            'monthNames' => $monthNames,
            'availableYears' => range($currentBuddhistYear, 2564),
            ...$dashboardData,
        ]);
    }
}
