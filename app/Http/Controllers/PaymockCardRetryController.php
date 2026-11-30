<?php

namespace App\Http\Controllers;

use App\Http\Controllers\User\PaymentController;
use App\Services\PaymockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Trusted server-to-server bridge used only by PayMock's hosted card retry. */
class PaymockCardRetryController extends Controller
{
    public function handle(Request $request, PaymockService $paymock): JsonResponse
    {
        if (! $paymock->verifySignature($request->header('X-Signature'), $request->getContent())) {
            return response()->json(['message' => 'Invalid gateway signature.'], 401);
        }

        $data = $request->validate([
            'payment_attempt_id' => ['required', 'integer'],
            'payment_intent_id'  => ['required', 'integer'],
            'provider_id'   => ['required', 'string', 'max:255'],
            'failure_code'  => ['nullable', 'string', 'max:100'],
        ]);

        try {
            return response()->json(
                app(PaymentController::class)->createGatewayCardRetry(
                    (int) $data['payment_attempt_id'],
                    (int) $data['payment_intent_id'],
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
