<?php

namespace App\Http\Controllers;

use App\Http\Controllers\User\PaymentController;
use App\Services\PaymockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Trusted server-to-server bridge used only by PayMock's hosted card retry.
 * p_id = รหัส payment_attempt ที่ล้มเหลว (metadata.p_id ที่ส่งตอนสร้างรายการ), b_id = รหัสการจอง
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย
 */
class PaymockCardRetryController extends Controller
{
    public function handle(Request $request, PaymockService $paymock): JsonResponse
    {
        if (! $paymock->verifySignature($request->header('X-Signature'), $request->getContent())) {
            return response()->json(['message' => 'Invalid gateway signature.'], 401);
        }

        $data = $request->validate([
            'p_id'          => ['required', 'integer'],
            'b_id'          => ['required', 'integer'],
            'provider_id'   => ['required', 'string', 'max:255'],
            'failure_code'  => ['nullable', 'string', 'max:100'],
        ]);

        try {
            return response()->json(
                app(PaymentController::class)->createGatewayCardRetry(
                    (int) $data['p_id'],
                    (int) $data['b_id'],
                    (string) $data['provider_id'],
                    $data['failure_code'] ?? null,
                )
            );
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Unable to create a card retry.'], 409);
        }
    }
}
