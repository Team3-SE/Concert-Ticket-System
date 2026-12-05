<?php

/**
 * AnomalyReportController
 * รับคำขอหน้ารายงานความผิดปกติของ Admin และส่งต่อให้ Service
 * Author : 67160434 จิตฏิยากร โสภา
 * Created : 03/12/2569
 * Updated : 04/12/2569 67160434 จิตฏิยากร โสภา
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AnomalyAttachment;
use App\Models\SystemAnomaly;
use App\Services\AnomalyReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AnomalyReportController extends Controller
{
    /**
     * แสดงตารางรายงานความผิดปกติพร้อมตัวกรองและ pagination
     *
     * @param  Request  $request  คำขอและเงื่อนไขตัวกรอง
     * @param  AnomalyReportService  $service  บริการข้อมูลรายงาน
     * @return View หน้า Anomaly Report
     */
    public function index(Request $request, AnomalyReportService $service): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'issue_type' => ['nullable', 'string', Rule::in($service->issueTypes())],
            'status' => ['nullable', 'in:unresolved,investigating,resolved'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return view('admin.anomaly-report', [
            'reports' => $service->getReports($filters),
            'issueTypes' => $service->issueTypes(),
            'filters' => $filters,
        ]);
    }

    /**
     * ส่งรายละเอียดรายงานสำหรับ Drawer ในรูปแบบ JSON
     *
     * @param  SystemAnomaly  $report  รายงานที่ต้องการอ่าน
     * @param  AnomalyReportService  $service  บริการข้อมูลรายงาน
     * @return JsonResponse รายละเอียดรายงาน
     */
    public function show(SystemAnomaly $report, AnomalyReportService $service): JsonResponse
    {
        return response()->json($this->getReportDetails($report, $service));
    }

    /**
     * รับทราบรายการและกำหนด Admin ปัจจุบันเป็นผู้รับผิดชอบ
     *
     * @param  SystemAnomaly  $report  รายงานที่รับทราบ
     * @param  AnomalyReportService  $service  บริการจัดการรายงาน
     * @return JsonResponse ผลการรับทราบ
     */
    public function acknowledge(SystemAnomaly $report, AnomalyReportService $service): JsonResponse
    {
        $admin = Admin::query()->findOrFail(auth()->id());
        $updatedReport = $service->acknowledge($report, $admin);

        return response()->json([
            'message' => 'รับทราบปัญหาแล้ว',
            'report' => $this->getReportDetails($updatedReport, $service),
        ]);
    }

    /**
     * บันทึกสรุปการแก้ไขและปิดรายการ
     *
     * @param  Request  $request  คำขอที่มีสรุปการแก้ไข
     * @param  SystemAnomaly  $report  รายงานที่แก้ไข
     * @param  AnomalyReportService  $service  บริการจัดการรายงาน
     * @return JsonResponse ผลการแก้ไข
     */
    public function resolve(Request $request, SystemAnomaly $report, AnomalyReportService $service): JsonResponse
    {
        $validated = $request->validate([
            'resolution_note' => ['required', 'string', 'max:5000'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);
        $admin = Admin::query()->findOrFail(auth()->id());
        $updatedReport = $service->resolve(
            $report,
            $admin,
            trim($validated['resolution_note']),
            $request->file('evidence')
        );

        return response()->json([
            'message' => 'บันทึกการแก้ไขแล้ว',
            'report' => $this->getReportDetails($updatedReport, $service),
        ]);
    }

    /**
     * ระงับบัญชีลูกค้าและส่งเหตุผลให้ Service บันทึก audit log
     *
     * @param  Request  $request  คำขอที่มีเหตุผลและ IP ผู้ดำเนินการ
     * @param  SystemAnomaly  $report  รายงานที่มีบัญชีผู้ใช้เกี่ยวข้อง
     * @param  AnomalyReportService  $service  บริการจัดการรายงาน
     * @return JsonResponse ผลการระงับบัญชี
     */
    public function suspendUser(Request $request, SystemAnomaly $report, AnomalyReportService $service): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $admin = Admin::query()->findOrFail(auth()->id());
        $updatedReport = $service->suspendUser(
            $report,
            $admin,
            trim($validated['reason']),
            $request->ip()
        );

        return response()->json([
            'message' => 'ระงับบัญชีผู้ใช้แล้ว',
            'report' => $this->getReportDetails($updatedReport, $service),
        ]);
    }

    /**
     * สร้าง URL ไฟล์หลักฐานจาก path ต้นฉบับให้รองรับทั้งข้อมูลเก่าและใหม่
     *
     * @param  SystemAnomaly  $report  รายงานที่ต้องการแสดง
     * @param  AnomalyReportService  $service  บริการข้อมูลรายงาน
     * @return array<string, mixed> รายละเอียดรายงานพร้อม URL ไฟล์หลักฐาน
     */
    private function getReportDetails(SystemAnomaly $report, AnomalyReportService $service): array
    {
        $details = $service->getDetails($report);
        $details['evidence_files'] = $report->attachments
            ->map(static fn (AnomalyAttachment $attachment): array => [
                'filename' => basename($attachment->file_path),
                'url' => asset('storage/' . preg_replace(
                    '#^/?storage/#',
                    '',
                    ltrim($attachment->file_path, '/')
                )),
            ])
            ->values()
            ->all();

        return $details;
    }
}
