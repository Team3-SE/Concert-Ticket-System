<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Http;

class CheckoutController extends Controller
{
    public function __construct(private readonly PaymentService $service) {}

    /**
     * GET /checkout/{publicId}
     * หน้าจ่ายเงินจำลอง
     */
    public function show(string $publicId): View|RedirectResponse
    {
        $payment = Payment::where('public_id', $publicId)->firstOrFail();

        // A rejected card remains on the hosted-card screen so the customer
        // sees the reason in the same context instead of being sent to a
        // separate failure receipt. Other final states retain the receipt.
        if ($payment->method === 'card' && $payment->status === 'FAILED') {
            return view('checkout.card', compact('payment'));
        }

        if (! $payment->isPending()) {
            return view('checkout.done', compact('payment'));
        }

        if ($payment->expires_at && $payment->expires_at->isPast()) {
            $this->service->transition($payment, 'EXPIRED');
            return view('checkout.done', compact('payment'));
        }

        // Generate PromptPay QR payload (simplified)
        $qrPayload = null;
        if ($payment->method === 'promptpay') {
            // PromptPay payload format: phone/tax ID based
            $qrPayload = $this->generatePromptPayPayload((float) $payment->amount);
        }

        // Card payments use the dedicated hosted-card design. PromptPay keeps
        // the QR-focused checkout view below.
        if ($payment->method === 'card') {
            return view('checkout.card', compact('payment'));
        }

        return view('checkout.show', compact('payment', 'qrPayload'));
    }

    /**
     * POST /payments/{publicId}
     * รับเลขบัตรจาก Hosted Checkout เพื่อชำระ payment ที่สร้างไว้แล้ว
     */
    public function processCard(string $publicId, Request $request): RedirectResponse
    {
        $payment = Payment::where('public_id', $publicId)->firstOrFail();

        if (! $payment->isPending()) {
            if ($payment->method === 'card' && $payment->status === 'FAILED') {
                return $this->retryCard($publicId, $request);
            }

            return redirect()->route('checkout.show', $publicId)
                ->with('error', 'Payment is no longer pending.');
        }

        $cardNumber = preg_replace('/\D/', '', $request->input('card_number', ''));
        $rules      = config('paymock.card_rules', []);
        $rule       = $rules[$cardNumber] ?? ['FAILED', 'card_declined'];

        [$status, $failureCode] = $rule;

        // 3-D Secure card: stay PENDING, show OTP page
        if ($failureCode === '3ds_required') {
            return redirect()->route('checkout.show', $publicId)
                ->with('info', '3D Secure verification required. Use OTP: 123456');
        }

        $this->service->transition($payment, $status, $failureCode);

        // Always show the gateway receipt first. The receipt performs the
        // delayed redirect to the merchant only after the result is visible.
        // This keeps card checkout consistent with the PromptPay result flow.
        return redirect()->route('checkout.show', $publicId);
    }

    /**
     * Failed payments are terminal in PayMock. A retry therefore asks the
     * merchant to create a new payment attempt, then returns the browser to
     * the new hosted checkout without taking the customer through its own UI.
     */
    public function retryCard(string $publicId, Request $request): RedirectResponse
    {
        $payment = Payment::where('public_id', $publicId)->firstOrFail();

        if ($payment->method !== 'card' || $payment->status !== 'FAILED' || ! $payment->return_url) {
            return redirect()->route('checkout.show', $publicId);
        }

        $meta = $payment->metadata ?? [];
        $attemptId = (int) ($meta['payment_attempt_id'] ?? 0);
        $intentId = (int) ($meta['payment_intent_id'] ?? 0);
        $callbackUrl = (string) $payment->callback_url;
        $endpoint = preg_replace('#/webhooks/paymock$#', '/internal/paymock/card-retry', $callbackUrl);

        if ($attemptId < 1 || $intentId < 1 || ! $endpoint || $endpoint === $callbackUrl) {
            return redirect()->route('checkout.show', $publicId)
                ->with('error', 'ไม่สามารถเริ่มรายการชำระเงินใหม่ได้ กรุณาลองอีกครั้ง');
        }

        $payload = json_encode([
            'payment_attempt_id' => $attemptId,
            'payment_intent_id' => $intentId,
            'provider_id' => $payment->public_id,
            'failure_code' => $payment->failure_code,
        ], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, (string) config('paymock.webhook_secret'));

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Signature' => "t={$timestamp},v1={$signature}",
                ])
                ->withBody($payload, 'application/json')
                ->post($endpoint);
            $checkoutUrl = $response->json('checkout_url');

            if (! $response->successful() || ! is_string($checkoutUrl) || $checkoutUrl === '') {
                throw new \RuntimeException('Merchant retry endpoint did not return checkout_url.');
            }

            $newPublicId = basename(parse_url($checkoutUrl, PHP_URL_PATH) ?: '');
            $newPayment = Payment::where('public_id', $newPublicId)->firstOrFail();
            $cardRequest = Request::create('', 'POST', $request->all());

            return $this->settleCard($newPayment, $cardRequest);
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('checkout.show', $publicId)
                ->with('error', 'ไม่สามารถเริ่มรายการชำระเงินใหม่ได้ กรุณาลองอีกครั้ง');
        }
    }

    private function settleCard(Payment $payment, Request $request): RedirectResponse
    {
        $cardNumber = preg_replace('/\D/', '', $request->input('card_number', ''));
        $rules = config('paymock.card_rules', []);
        [$status, $failureCode] = $rules[$cardNumber] ?? ['FAILED', 'card_declined'];

        $this->service->transition($payment, $status, $failureCode);

        return redirect()->route('checkout.show', $payment->public_id);
    }

    /**
     * POST /checkout/{publicId}/promptpay
     * ผู้ใช้กดปุ่ม "จำลองจ่ายแล้ว" (PromptPay)
     */
    public function processPromptPay(string $publicId, Request $request): RedirectResponse
    {
        $payment = Payment::where('public_id', $publicId)->firstOrFail();

        if (! $payment->isPending()) {
            return redirect()->route('checkout.show', $publicId)
                ->with('error', 'Payment is no longer pending.');
        }

        $action = $request->input('action', 'pay');

        if ($action === 'fail') {
            $this->service->transition($payment, 'FAILED', 'payment_declined');
        } else {
            $this->service->transition($payment, 'COMPLETED');
        }

        if ($request->boolean('redirect_to_return') && $payment->return_url) {
            return redirect($payment->return_url);
        }

        return redirect()->route('checkout.show', $publicId);
    }

    /**
     * POST /checkout/{publicId}/simulate
     * API สำหรับจำลองสถานะการชำระเงิน (COMPLETED / FAILED)
     */
    public function simulate(string $publicId, Request $request): \Illuminate\Http\JsonResponse
    {
        $payment = Payment::where('public_id', $publicId)->firstOrFail();

        if (! $payment->isPending()) {
            return response()->json(['ok' => false, 'message' => 'Not pending']);
        }

        $status      = $request->input('status', 'COMPLETED');
        $failureCode = $request->input('failure_code');

        $this->service->transition($payment, $status, $failureCode);

        return response()->json(['ok' => true, 'status' => $status]);
    }

    private function generatePromptPayPayload(float $amount): string
    {
        // สร้าง EMV QR payload พื้นฐาน (ใช้เบอร์โทรศัพทร์สาธิต)
        $phone       = '0812345678'; // demo phone
        $amountStr   = number_format($amount, 2, '.', '');
        $phoneFormatted = '0066' . ltrim($phone, '0');

        // EMV QR Code Specification for PromptPay
        $payload  = '000201';                  // Payload Format Indicator
        $payload .= '010212';                  // Point of Initiation Method
        $ppPayload = '0016A000000677010111'    // Application identifier
                   . '01' . sprintf('%02d', strlen($phoneFormatted)) . $phoneFormatted; // Account
        $payload .= '29' . sprintf('%02d', strlen($ppPayload)) . $ppPayload;
        $payload .= '5303764';                 // Transaction Currency (THB=764)
        $payload .= '54' . sprintf('%02d', strlen($amountStr)) . $amountStr; // Amount
        $payload .= '5802TH';                  // Country code
        $payload .= '6304';                    // CRC placeholder

        // CRC16-CCITT
        $crc = $this->crc16($payload);
        return $payload . $crc;
    }

    private function crc16(string $data): string
    {
        $crc = 0xFFFF;
        for ($i = 0; $i < strlen($data); $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($j = 0; $j < 8; $j++) {
                if ($crc & 0x8000) {
                    $crc = ($crc << 1) ^ 0x1021;
                } else {
                    $crc <<= 1;
                }
                $crc &= 0xFFFF;
            }
        }
        return strtoupper(sprintf('%04X', $crc));
    }
}
