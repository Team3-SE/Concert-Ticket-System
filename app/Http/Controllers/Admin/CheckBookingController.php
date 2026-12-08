<?php

/**
 * CheckBookingController
 * รับคำขอหน้าตรวจสอบการจองของ Admin และส่งต่อข้อมูลให้ Service
 * Author: 67160434 จิตฏิยากร โสภา
 * Created: 08/12/2569
 * Updated: 08/12/2569 67160434 จิตฏิยากร โสภา
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CheckBookingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CheckBookingController extends Controller
{
    private const SEARCH_MAX_LENGTH = 100;

    /**
     * แสดงรายการจองพร้อมเงื่อนไขค้นหาและกรองสถานะ
     *
     * @param Request $request คำขอและเงื่อนไขการค้นหา
     * @param CheckBookingService $service บริการข้อมูลการจอง
     * @return View หน้าตรวจสอบการจอง
     */
    public function index(Request $request, CheckBookingService $service): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:' . self::SEARCH_MAX_LENGTH],
            'status' => ['nullable', 'string', Rule::in(array_keys($service->statuses()))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return view('admin.check-booking', [
            'bookings' => $service->getBookings($filters),
            'filters' => $filters,
            'statuses' => $service->statuses(),
        ]);
    }
}
