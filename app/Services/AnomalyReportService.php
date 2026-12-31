<?php

/**
 * AnomalyReportService
 * จัดการการค้นหา กรอง แสดงรายละเอียด และเปลี่ยนสถานะข้อมูลใน system_anomaly
 * Author : 67160434 จิตฏิยากร โสภา
 * Created : 03/12/2569
 * Updated : 09/12/2569 67160282 คมชาญ ปุเรตัง
 */

namespace App\Services;

use App\Models\Admin;
use App\Models\AnomalyAttachment;
use App\Models\AppUser;
use App\Models\SystemAnomaly;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AnomalyReportService
{
    private const AUDIT_TYPE_ANOMALY = 'SystemAnomalyAndFraud';

    /**
     * __construct($accountStatusService)
     * กำหนดบริการจัดการสถานะบัญชีผู้ใช้ที่ใช้ร่วมกัน
     *
     * @param AccountStatusService $accountStatusService บริการกลางสำหรับระงับ/ปลดระงับบัญชี
     */
    public function __construct(
        private readonly AccountStatusService $accountStatusService
    ) {
    }

    private const ISSUE_TYPES = [
        'Seat Hoarding Abuse' => SystemAnomaly::TYPE_SEAT_HOARDING_ABUSE,
        'Payment Fraud / Card Testing' => SystemAnomaly::TYPE_PAYMENT_FRAUD_CARD_TESTING,
        'Payment Amount Mismatch' => SystemAnomaly::TYPE_PAYMENT_AMOUNT_MISMATCH,
        'Late Payment' => SystemAnomaly::TYPE_PAYMENT_LATE,
    ];

    private const STATUSES = [
        'unresolved' => SystemAnomaly::STATUS_UNRESOLVED,
        'investigating' => SystemAnomaly::STATUS_INVESTIGATED,
        'resolved' => SystemAnomaly::STATUS_RESOLVED,
    ];

    /**
     * ประเภทปัญหาที่แสดงในตัวกรอง
     *
     * @return array<string> รายการประเภทปัญหา
     */
    public function issueTypes(): array
    {
        return array_keys(self::ISSUE_TYPES);
    }

    /**
     * ค้นหาและแบ่งหน้ารายงานจากตาราง system_anomaly
     *
     * @param  array<string, mixed>  $filters  เงื่อนไขค้นหาและตัวกรอง
     * @return LengthAwarePaginator รายการรายงานในหน้าปัจจุบัน
     */
    public function getReports(array $filters): LengthAwarePaginator
    {
        $issueType = self::ISSUE_TYPES[$filters['issue_type'] ?? ''] ?? null;
        $status = self::STATUSES[$filters['status'] ?? ''] ?? null;

        return SystemAnomaly::query()
            ->with(['booking', 'managedBy'])
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($nestedQuery) use ($search): void {
                    $nestedQuery->where('anomaly_code', 'like', '%'.$search.'%')
                        ->orWhereHas('booking', function ($bookingQuery) use ($search): void {
                            $bookingQuery->where('booking_code', 'like', '%'.$search.'%')
                                ->orWhere('order_code_reserved', 'like', '%'.$search.'%');
                        });

                    if (ctype_digit($search)) {
                        $nestedQuery->orWhere('sa_booking_id', (int) $search);
                    }
                });
            })
            ->when($issueType, fn ($query, string $type) => $query->where('type', $type))
            ->when($status, fn ($query, string $value) => $query->where('status', $value))
            ->orderByDesc('detected_at')
            ->orderByDesc('sa_id')
            ->paginate(10)
            ->withQueryString();
    }

    /**
     * โหลดรายละเอียดรายงานพร้อมข้อมูลผู้ใช้ หลักฐาน และ Admin ที่เกี่ยวข้อง
     *
     * @param  SystemAnomaly  $report  รายงานที่ต้องการแสดง
     * @return array<string, mixed> ข้อมูลที่หน้า Drawer ใช้แสดง
     */
    public function getDetails(SystemAnomaly $report): array
    {
        $report->load(['booking', 'causedBy', 'managedBy', 'attachments']);

        return [
            'id' => $report->sa_id,
            'error_code' => $report->anomaly_code,
            'booking_code' => $report->booking?->booking_code,
            'issue_type' => $report->issueTypeLabel(),
            'status' => $report->displayStatus(),
            'status_label' => $report->statusLabel(),
            'user_email' => $report->causedBy?->email,
            'assigned_admin_email' => $report->managedBy?->email,
            'occurred_at' => $report->formattedDetectedAt(),
            'alert_message' => $report->message,
            'resolution_note' => $report->resolve_reason,
            'evidence_files' => $report->attachments->map(fn (AnomalyAttachment $attachment) => [
                'filename' => basename($attachment->file_path),
                'url' => Storage::disk('public')->url($attachment->file_path),
            ])->values()->all(),
            'user_name' => $report->causedBy?->displayName(),
            'user_id' => $report->causedBy?->getKey(),
            'can_suspend_user' => $report->causedBy !== null
                && $report->causedBy->isCustomer()
                && ! $report->causedBy->isBanned(),
        ];
    }

    /**
     * รับทราบรายการและกำหนด Admin ปัจจุบันเป็นผู้รับผิดชอบ
     *
     * @param  SystemAnomaly  $report  รายงานที่รับทราบ
     * @param  Admin  $admin  Admin ผู้รับผิดชอบ
     * @return SystemAnomaly รายงานหลังเปลี่ยนสถานะ
     */
    public function acknowledge(SystemAnomaly $report, Admin $admin): SystemAnomaly
    {
        return DB::transaction(function () use ($report, $admin): SystemAnomaly {
            $lockedReport = SystemAnomaly::query()->lockForUpdate()->findOrFail($report->getKey());

            if ($lockedReport->status !== SystemAnomaly::STATUS_UNRESOLVED) {
                throw ValidationException::withMessages([
                    'status' => 'รับทราบได้เฉพาะรายการที่ยังไม่ได้แก้ไข',
                ]);
            }

            $lockedReport->update([
                'status' => SystemAnomaly::STATUS_INVESTIGATED,
                'sa_managed_by_admin_id' => $admin->getKey(),
                'acked_at' => now(),
            ]);

            return $lockedReport->fresh(['booking', 'causedBy', 'managedBy', 'attachments']);
        });
    }

    /**
     * บันทึกสรุปการแก้ไขและเปลี่ยนสถานะเป็นแก้ไขแล้ว
     *
     * @param  SystemAnomaly  $report  รายงานที่แก้ไขแล้ว
     * @param  Admin  $admin  Admin ผู้ดำเนินการ
     * @param  string  $resolutionNote  สรุปการแก้ไข
     * @param  UploadedFile|null  $evidence  ไฟล์หลักฐานที่แนบมากับการแก้ไข
     * @return SystemAnomaly รายงานหลังเปลี่ยนสถานะ
     */
    public function resolve(SystemAnomaly $report, Admin $admin, string $resolutionNote, ?UploadedFile $evidence = null): SystemAnomaly
    {
        $storedPath = null;

        try {
            return DB::transaction(function () use ($report, $admin, $resolutionNote, $evidence, &$storedPath): SystemAnomaly {
                $lockedReport = SystemAnomaly::query()->lockForUpdate()->findOrFail($report->getKey());

                if ($lockedReport->status !== SystemAnomaly::STATUS_INVESTIGATED) {
                    throw ValidationException::withMessages([
                        'status' => 'แก้ไขได้เฉพาะรายการที่กำลังตรวจสอบ',
                    ]);
                }

                if ($evidence !== null) {
                    $storedPath = $evidence->store('anomaly-attachments', 'public');
                    if (! is_string($storedPath)) {
                        throw new RuntimeException('Unable to store the anomaly evidence file.');
                    }
                }

                $lockedReport->update([
                    'status' => SystemAnomaly::STATUS_RESOLVED,
                    'sa_managed_by_admin_id' => $lockedReport->sa_managed_by_admin_id ?? $admin->getKey(),
                    'resolved_at' => now(),
                    'resolve_reason' => $resolutionNote,
                ]);

                if ($storedPath !== null) {
                    AnomalyAttachment::query()->create([
                        'aa_anomaly_id' => $lockedReport->getKey(),
                        'file_path' => $storedPath,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                return $lockedReport->fresh(['booking', 'causedBy', 'managedBy', 'attachments']);
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null && ! Storage::disk('public')->delete($storedPath)) {
                Log::error('Failed to remove anomaly evidence after the database transaction failed.', [
                    'file_path' => $storedPath,
                    'exception' => $exception->getMessage(),
                ]);
            }

            throw $exception;
        }
    }

    /**
     * ระงับบัญชีลูกค้าและบันทึกเหตุผลลง audit_log
     *
     * @param  SystemAnomaly  $report  รายงานที่เกี่ยวข้อง
     * @param  Admin  $admin  Admin ผู้ระงับบัญชี
     * @param  string  $reason  เหตุผลการระงับ
     * @param  string|null  $ipAddress  IP ของผู้ดำเนินการ
     * @return SystemAnomaly รายงานพร้อมข้อมูลผู้ใช้ล่าสุด
     */
    public function suspendUser(SystemAnomaly $report, Admin $admin, string $reason, ?string $ipAddress): SystemAnomaly
    {
        return DB::transaction(function () use ($report, $admin, $reason, $ipAddress): SystemAnomaly {
            $lockedReport = SystemAnomaly::query()->lockForUpdate()->findOrFail($report->getKey());
            $user = AppUser::query()->whereKey($lockedReport->sa_caused_by_user_id)->lockForUpdate()->first();

            if ($user === null || ! $user->isCustomer() || $user->isBanned()) {
                throw ValidationException::withMessages([
                    'user' => 'ไม่พบบัญชีลูกค้าที่สามารถระงับได้ หรือบัญชีถูกระงับแล้ว',
                ]);
            }

            $this->accountStatusService->suspend(
                $user,
                $admin,
                $reason,
                self::AUDIT_TYPE_ANOMALY,
                [
                    'anomaly_id' => $lockedReport->getKey(),
                    'anomaly_code' => $lockedReport->anomaly_code,
                ],
                $ipAddress
            );

            return $lockedReport->fresh(['booking', 'causedBy', 'managedBy', 'attachments']);
        });
    }
}
