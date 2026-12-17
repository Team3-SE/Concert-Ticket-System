<?php

/**
 * PaymockWebhookController
 * รับ webhook จาก PayMock (POST /webhooks/paymock): ตรวจลายเซ็น แล้วปรับสถานะการชำระเงินของระบบหลัก
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 20/11/2569
 * Updated : 20/11/2569 67160292 ธีรเมธ พลสาย
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย (บันทึก payment_webhook_receipt กัน event ซ้ำ ใน transaction เดียวกับการประมวลผล)
 */

namespace App\Http\Controllers;

use App\Services\PaymockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymockWebhookController extends Controller
{
    /**
     * handle(request, paymock)
     * ลายเซ็นไม่ถูกต้อง → 401, payload ผิดรูป → 400, event ซ้ำที่ประมวลผลแล้ว → 200 (duplicate),
     * ไม่พบรายการ → 200 (กัน retry ไม่รู้จบ), ประมวลผลผิดพลาด → 500 (rollback receipt ด้วย) เพื่อให้ gateway ส่งซ้ำด้วย event id เดิม
     * param : request, paymock
     * return : JsonResponse
     */
    public function handle(Request $request, PaymockService $paymock): JsonResponse
    {
        $raw = $request->getContent();

        if (! $paymock->verifySignature($request->header('X-Signature'), $raw)) {
            Log::warning('PayMock webhook: invalid signature', ['ip' => $request->ip()]);

            return response()->json(['message' => 'invalid signature'], 401);
        }

        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return response()->json(['message' => 'invalid payload'], 400);
        }

        // X-Event-Id คงเดิมเมื่อ gateway ส่งซ้ำ; ถ้าไม่มี header ใช้ hash ของ body แทน (body เดิม = event เดิม)
        $eventId = (string) ($request->header('X-Event-Id') ?: 'raw-' . hash('sha256', $raw));
        $eventType = (string) ($data['event'] ?? $data['type'] ?? 'payment.' . strtolower((string) ($data['status'] ?? 'unknown')));

        try {
            $result = $paymock->handleWebhook($data, substr($eventId, 0, 255), substr($eventType, 0, 100));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'processing error'], 500);
        }

        return response()->json(['ok' => true, 'result' => $result]);
    }
}
