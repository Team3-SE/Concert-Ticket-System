<?php

/**
 * PaymockService
 * ติดต่อ PayMock (mock payment gateway ในโฟลเดอร์ paymentsgateway) สร้างรายการชำระเงิน ตรวจลายเซ็น webhook
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 20/11/2569
 * Updated : 31/12/2569 67160292 ธีรเมธ พลสาย
 */

/*
 * และนำผลการชำระเงินมาปรับสถานะ payment_attempt/payment_intent/booking (ใช้ร่วมกันทั้ง webhook, scheduler และการ poll จากหน้าชำระเงิน)
 */

namespace App\Services;

use App\Http\Controllers\User\PaymentController;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\PaymentWebhookReceipt;
use App\Models\SystemAnomaly;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymockService
{
    /* ช่องทางชำระเงินของระบบหลัก → ค่าที่ PayMock รับ */
    private const METHOD_MAP = ['PROMPTPAY' => 'promptpay', 'CREDIT_CARD' => 'card'];

    /**
     * enabled()
     * ตรวจว่าตั้งค่า PayMock ไว้ครบหรือไม่ (ไม่ครบ = ใช้การจำลองแบบเดิม)
     *
     * @return bool true หรือ false ตามที่อธิบายข้างต้น
     */
    public function enabled(): bool
    {
        return filled(config('services.paymock.url')) && filled(config('services.paymock.api_key'));
    }

    /**
     * createAttempt($attempt, $booking, $returnOrigin)
     * สร้างรายการชำระเงินที่ PayMock ของ attempt นี้ แล้วเก็บ id / qrcode_url / checkout_url ไว้ใน attempt
     * ใช้ Idempotency-Key ประจำ attempt (สร้างครั้งแรกแล้วเก็บไว้ที่ attempt) ถ้า timeout แล้วเรียกซ้ำจะได้รายการเดิมจาก gateway ไม่เกิดรายการซ้ำ
     * expires_in = เวลาที่เหลือของการจอง (ขั้นต่ำ 60 วินาที)
     *
     * @param PaymentAttempt $attempt PENDING ที่ยังไม่มี provider_transaction_id
     * @param Booking $booking ข้อมูลการจอง
     * @param string|null $returnOrigin scheme + host ที่เบราว์เซอร์ของผู้ใช้เปิดเว็บอยู่ (null = ใช้ APP_URL)
     * @return array ข้อมูล gateway { id, qrcode_url, checkout_url, bank_simulator_url }
     * @throws \RuntimeException เมื่อติดต่อ gateway ไม่ได้หรือถูกปฏิเสธ
     */
    public function createAttempt(PaymentAttempt $attempt, Booking $booking, ?string $returnOrigin = null): array
    {
        $intent = $attempt->intent;
        $orderCode = $intent->order_code;

        // key ผูกกับ attempt เดียว: ใส่เวลาสร้างด้วย เพื่อไม่ให้ชนกับรายการเก่าที่ PayMock จำไว้เมื่อฐานข้อมูลระบบหลักถูกรีเซ็ต
        if (! $attempt->idempotency_key) {
            $attempt->update(['idempotency_key' => 'pa-' . $attempt->pa_id . '-' . ($attempt->created_at?->format('YmdHis') ?? '0')]);
        }

        $expiresIn = $booking->expiry_time ? (int) now()->diffInSeconds($booking->expiry_time, false) : 600;
        $expiresIn = max(60, $expiresIn);

        $body = [
            // bundled PayMock ต้องการ payment_id (string) จึงใช้ค่าเดียวกับ Idempotency-Key
            'payment_id'   => $attempt->idempotency_key,
            'booking_ref'  => $orderCode,
            'amount'       => (float) $attempt->amount,
            'method'       => self::METHOD_MAP[$attempt->method] ?? 'promptpay',
            'callback_url' => config('services.paymock.callback_url'),
            // Redirect กลับเป็นเพียงจุดให้ browser กลับเข้าเว็บเราเท่านั้น ปลายทางจะอ่านสถานะจาก PayMock ซ้ำก่อนตัดสินผล
            // ต้องกลับมาที่ host เดียวกับที่ผู้ใช้เปิดเว็บอยู่ เพราะ cookie session ผูกกับ host ถ้ากลับไปคนละ host
            // (เช่น APP_URL ไม่ตรงกับที่อยู่จริง หรือ localhost กับ 127.0.0.1) จะไม่มี session และถูกพาไปหน้าเข้าสู่ระบบ
            // ที่นี่ไม่อ่าน Host header เอง (card retry มาจาก host.docker.internal ซึ่ง browser เปิดไม่ได้) controller ส่ง origin มาให้
            'return_url'   => rtrim($returnOrigin ?: (string) config('app.url'), '/')
                . route('payments.gateway-return', ['bookingId' => $booking->b_id], false),
            'expires_in'   => $expiresIn,
            // p_id / b_id ใช้โดย card-retry bridge ของ PayMock: p_id คือรหัส attempt ปัจจุบัน
            'metadata'     => [
                'p_id'              => $attempt->pa_id,
                'b_id'              => $booking->b_id,
                'payment_intent_id' => $intent->pi_id,
                'payment_attempt_id' => $attempt->pa_id,
                'booking_ref'       => $orderCode,
            ],
        ];

        $response = $this->client()
            ->withHeaders(['Idempotency-Key' => $attempt->idempotency_key])
            ->post($this->path(), $body);

        $responseData = $response->json();
        $expectedMethod = self::METHOD_MAP[$attempt->method] ?? null;
        $isValidResponse = $response->successful()
            && is_array($responseData)
            && filled($responseData['id'] ?? null)
            && ($responseData['method'] ?? null) === $expectedMethod
            && strtoupper((string) ($responseData['currency'] ?? 'THB')) === 'THB'
            && abs((float) ($responseData['amount'] ?? -1) - (float) $attempt->amount) < 0.01;

        if (! $isValidResponse) {
            Log::warning('PayMock create failed', ['pa_id' => $attempt->pa_id, 'status' => $response->status(), 'body' => $response->body()]);
            throw new \RuntimeException('PayMock create payment failed: HTTP ' . $response->status());
        }

        return [
            'id'                 => $response->json('id'),
            'qrcode_url'         => $response->json('qrcode_url'),
            'checkout_url'       => $response->json('checkout_url'),
            'bank_simulator_url' => $response->json('bank_simulator_url'),
        ];
    }

    /**
     * publicUrl($url)
     * แปลง URL ที่ PayMock ส่งมา (สร้างจาก host ที่ server เรียก เช่น host.docker.internal ซึ่งเบราว์เซอร์เปิดไม่ได้)
     * ให้เป็น URL ที่เบราว์เซอร์ผู้ใช้เปิดได้ โดยคงเฉพาะ path/query แล้วใช้ PAYMOCK_PUBLIC_URL เป็นฐาน
     *
     * @param string|null $url null ได้
     * @return string|null ค่าที่ส่งกลับตามที่อธิบายข้างต้น
     */
    public function publicUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $parts = parse_url($url);
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');

        return rtrim((string) config('services.paymock.public_url'), '/') . $path;
    }

    /**
     * fetchQrImage($providerId)
     * ดึงภาพ QR (SVG) ที่ PayMock สร้างให้รายการนี้ผ่าน server-to-server แล้วแปลงเป็น data URI ให้หน้าเว็บแสดงได้โดยไม่ต้องเข้า PayMock เอง
     * PayMock สร้างภาพใหม่ทุกครั้งที่ถูกเรียก แต่เนื้อหา QR ผูกกับรายการ (payment) เดียวกัน จึงเหมือนเดิมเสมอ
     *
     * @param string $providerId รหัสผู้ให้บริการ
     * @return string|null data URI หรือ null ถ้าดึงไม่ได้/ไม่ใช่ SVG
     */
    public function fetchQrImage(string $providerId): ?string
    {
        try {
            $response = $this->client()->get($this->path(urlencode($providerId) . '/qr.svg'));
            $body = ltrim($response->body());

            if (! $response->successful() || ! str_contains(substr($body, 0, 300), '<svg')) {
                return null;
            }

            return 'data:image/svg+xml;base64,' . base64_encode($body);
        } catch (\Throwable $e) {
            Log::info('PayMock QR fetch failed', ['id' => $providerId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * cancelPayment($providerId)
     * ยกเลิกรายการที่ PayMock (ใช้เมื่อผู้ใช้เปลี่ยนช่องทาง/ยอด จึงต้องสร้างรายการใหม่) ผิดพลาดแล้วข้ามได้
     *
     * @param string $providerId รหัสผู้ให้บริการ
     * @return void ไม่มีค่าส่งกลับ
     */
    public function cancelPayment(string $providerId): void
    {
        try {
            $this->client()->post($this->path(urlencode($providerId) . '/cancel'));
        } catch (\Throwable $e) {
            Log::info('PayMock cancel skipped', ['id' => $providerId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * closePayment($attempt)
     * ปิดรายการที่ PayMock ก่อนยกเลิกการจองตามที่ผู้ใช้กด และรอผลให้แน่ใจ (ต่างจาก cancelPayment() ที่ผิดพลาดแล้วข้าม)
     * รายการจบไปก่อนแล้ว (409) = อ่านผลจริงมาปรับสถานะ ถ้าจ่ายสำเร็จแล้วการจองจะถูกยืนยันและออกตั๋วใน applyResult()
     *
     * @param PaymentAttempt $attempt PENDING ที่มี provider_transaction_id
     * @return bool true = จ่ายรายการนี้ไม่ได้อีกแล้วหรือรู้ผลแล้ว, false = ติดต่อ gateway ไม่ได้ ห้ามยกเลิกการจอง
     */
    public function closePayment(PaymentAttempt $attempt): bool
    {
        try {
            $response = $this->client()->post($this->path(urlencode($attempt->provider_transaction_id) . '/cancel'));
        } catch (\Throwable $e) {
            Log::warning('PayMock close failed', ['id' => $attempt->provider_transaction_id, 'error' => $e->getMessage()]);

            return false;
        }

        if ($response->status() === 409) {
            return $this->syncAttempt($attempt, 'cancel') !== 'unreachable';
        }

        // 404 = gateway ไม่มีรายการนี้แล้ว จึงจ่ายไม่ได้เช่นกัน
        return $response->successful() || $response->status() === 404;
    }

    /**
     * cancelReleasedPayments($providerIds)
     * ยกเลิกรายการที่ PayMock ของการจองที่ถูกปล่อยแล้ว (QR เดิมจ่ายไม่ได้อีก) เรียกหลัง commit
     * คำขอจากหน้าเว็บทำหลังส่งคำตอบให้ผู้ใช้แล้ว เพื่อไม่ให้หน้าค้างเมื่อ gateway ช้า ส่วน scheduler ทำทันที
     * ยกเลิกไม่ทัน (ลูกค้าจ่ายไปก่อน) = webhook COMPLETED ที่ตามมาถูกบันทึกเป็น SystemAnomaly ใน applyResult()
     *
     * @param array $providerIds รหัสรายการที่ gateway
     * @return void ไม่มีค่าส่งกลับ
     */
    public function cancelReleasedPayments(array $providerIds): void
    {
        if ($providerIds === [] || ! $this->enabled()) {
            return;
        }

        $cancel = fn () => array_map(fn (string $providerId) => $this->cancelPayment($providerId), $providerIds);

        app()->runningInConsole() ? $cancel() : app()->terminating($cancel);
    }

    /**
     * fetchPayment($providerId)
     * ดูสถานะรายการที่ PayMock (ใช้ตอน reconcile/poll)
     *
     * @param string $providerId รหัสผู้ให้บริการ
     * @return array|null ข้อมูลรายการ หรือ null ถ้าติดต่อไม่ได้
     */
    public function fetchPayment(string $providerId): ?array
    {
        try {
            $response = $this->client()->get($this->path(urlencode($providerId)));

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $e) {
            Log::warning('PayMock fetch failed', ['id' => $providerId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * verifySignature($header, $rawBody)
     * ตรวจลายเซ็น webhook: X-Signature = t={timestamp},v1={HMAC-SHA256("t.rawBody")} และ timestamp ต้องไม่เก่าเกินที่กำหนด
     *
     * @param string|null $header ค่า X-Signature
     * @param string $rawBody body ดิบ
     * @return bool true หรือ false ตามที่อธิบายข้างต้น
     */
    public function verifySignature(?string $header, string $rawBody): bool
    {
        $secret = (string) config('services.paymock.webhook_secret');
        if ($header === null || $secret === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $piece) {
            [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$k] = $v;
        }

        $timestamp = $parts['t'] ?? '';
        $signature = $parts['v1'] ?? '';
        if (! ctype_digit($timestamp) || $signature === '') {
            return false;
        }
        if (abs(time() - (int) $timestamp) > (int) config('services.paymock.tolerance', 300)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret), $signature);
    }

    /**
     * findAttempt($data)
     * หา payment_attempt ของระบบหลักจากข้อมูลที่ PayMock ส่งมา (ใช้ id ของ gateway ก่อน)
     * ถ้ายังไม่เคยบันทึก id (ตอบ create ไม่ทัน/timeout) จะหาจาก metadata.payment_attempt_id แล้วผูก id ให้
     * ไม่พบ = ไม่ใช่รายการของระบบนี้
     *
     * @param array $data ข้อมูลจาก gateway
     * @return PaymentAttempt|null ค่าที่ส่งกลับตามที่อธิบายข้างต้น
     */
    public function findAttempt(array $data): ?PaymentAttempt
    {
        if (! empty($data['id'])) {
            $attempt = PaymentAttempt::where('provider_transaction_id', $data['id'])->first();
            if ($attempt !== null) {
                return $attempt;
            }
        }

        $attemptId = (int) ($data['metadata']['payment_attempt_id'] ?? 0);
        if (! empty($data['id']) && $attemptId > 0) {
            $attempt = PaymentAttempt::whereKey($attemptId)
                ->where('provider', PaymentAttempt::PROVIDER_PAYMOCK)
                ->whereNull('provider_transaction_id')
                ->first();
            if ($attempt !== null) {
                Booking::lockForAttempt($attempt);
                $attempt->update(['provider_transaction_id' => $data['id']]);

                return $attempt;
            }
        }

        return null;
    }

    /**
     * handleWebhook($data, $eventId, $eventType)
     * ประมวลผล webhook ใน transaction เดียว: บันทึก receipt (กัน event ซ้ำ) → ปรับสถานะ attempt/intent/booking → ตั้ง processed_at
     * ถ้าส่วนใดผิดพลาดจะ rollback ทั้งหมด (รวม receipt) แล้วให้ gateway ส่งซ้ำด้วย event id เดิม
     *
     * @param array $data ข้อมูลจาก gateway
     * @param string $eventId รหัส event (X-Event-Id)
     * @param string $eventType ชนิด event เช่น payment.completed
     * @return string duplicate|unknown_payment|completed|failed|expired|anomaly|pending|ignored
     */
    public function handleWebhook(array $data, string $eventId, string $eventType): string
    {
        return DB::transaction(function () use ($data, $eventId, $eventType) {
            $receipt = PaymentWebhookReceipt::where('event_id', $eventId)->lockForUpdate()->first();
            if ($receipt !== null && $receipt->processed_at !== null) {
                return 'duplicate';
            }

            $receipt ??= PaymentWebhookReceipt::create([
                'event_id'                => $eventId,
                'event_type'              => $eventType,
                'provider_transaction_id' => $data['id'] ?? null,
                'received_at'             => now(),
            ]);

            $attempt = $this->findAttempt($data);
            $result = $attempt === null ? 'unknown_payment' : $this->applyResult($attempt, $data, 'webhook');

            $receipt->update([
                'pwr_attempt_id' => $attempt?->pa_id,
                'processed_at'   => now(),
            ]);

            return $result;
        }, Booking::TRANSACTION_ATTEMPTS);
    }

    /**
     * applyResult($attempt, $data, $source)
     * นำสถานะจาก gateway มาปรับ attempt/intent/booking (idempotent: ทำเฉพาะ attempt ที่ยัง PENDING)
     * COMPLETED → ยืนยันผ่าน completePayment() (ยอดไม่ตรง/การจองหมดเวลาแล้ว = บันทึก SystemAnomaly ไม่ออกบัตร)
     * FAILED → attempt เป็น FAILED, intent กลับเป็น REQUIRES_PAYMENT_METHOD (การจองและที่นั่งยังอยู่จนหมดเวลา ผู้ใช้ชำระใหม่ได้)
     * EXPIRED → attempt เป็น EXPIRED (ไม่ปล่อยที่นั่ง ที่นั่งปล่อยตามเวลาการจองเท่านั้น)
     * COMPLETED ของ attempt ที่ระบบปิดเป็น EXPIRED ไปก่อนแล้ว → บันทึก SystemAnomaly (เงินเข้าแต่ไม่มีบัตร ต้องคืนเงิน)
     *
     * @param PaymentAttempt $attempt ความพยายามชำระเงิน
     * @param array $data ข้อมูลจาก gateway
     * @param string $source webhook|reconcile|poll|return|card_retry|cancel
     * @return string completed|failed|expired|anomaly|pending|ignored
     */
    public function applyResult(PaymentAttempt $attempt, array $data, string $source): string
    {
        $status = strtoupper((string) ($data['status'] ?? ''));
        if (! in_array($status, ['COMPLETED', 'FAILED', 'EXPIRED'], true)) {
            return 'pending';
        }

        return DB::transaction(function () use ($attempt, $data, $status, $source) {
            // ล็อกการจองก่อน attempt (ลำดับเดียวกับ Booking::releaseSeats) การจองจึงไม่ถูกยกเลิกแทรกระหว่างยืนยัน
            $booking = Booking::lockForAttempt($attempt);
            $locked = PaymentAttempt::with('intent')->whereKey($attempt->pa_id)->lockForUpdate()->first();

            // เงินเข้าหลังระบบปิด attempt นี้ไปแล้ว (การจองหมดเวลา หรือผู้ใช้เปลี่ยนช่องทางชำระเงิน): ห้ามเงียบ ต้องให้ผู้ดูแลคืนเงิน
            if ($status === 'COMPLETED' && $locked?->status === PaymentAttempt::STATUS_EXPIRED) {
                $this->recordAnomaly($booking, SystemAnomaly::TYPE_PAYMENT_LATE, $locked->pa_id,
                    "ได้รับเงินจาก gateway หลังรายการชำระเงินถูกปิดไปแล้ว attempt #{$locked->pa_id} ต้องคืนเงินหรือจัดการด้วยมือ");
                $locked->update(['status' => PaymentAttempt::STATUS_FAILED, 'failure_code' => 'LATE_PAYMENT']);

                return 'anomaly';
            }

            if ($locked === null || $locked->status !== PaymentAttempt::STATUS_PENDING) {
                return 'ignored';   // ประมวลผลไปแล้ว (webhook ซ้ำ/ส่งหลัง reconcile)
            }

            $intent = $locked->intent;
            $snapshot = array_merge($locked->gateway_snapshot ?? [], [
                'result' => ['status' => $status, 'source' => $source, 'at' => now()->toIso8601String(), 'failure_code' => $data['failure_code'] ?? null],
            ]);

            if ($status === 'EXPIRED') {
                $locked->update(['status' => PaymentAttempt::STATUS_EXPIRED, 'gateway_snapshot' => $snapshot]);
                $this->reopenIntent($intent);
                if ($booking !== null) {
                    SeatRealtime::bookingChanged($booking);
                }

                return 'expired';
            }

            if ($status === 'FAILED') {
                $locked->update([
                    'status'           => PaymentAttempt::STATUS_FAILED,
                    'failure_code'     => $data['failure_code'] ?? null,
                    'gateway_snapshot' => $snapshot,
                ]);
                $this->reopenIntent($intent);
                if ($booking !== null) {
                    SeatRealtime::bookingChanged($booking);
                }

                return 'failed';
            }

            // COMPLETED
            $paidAmount = (float) ($data['amount'] ?? 0);
            if (abs($paidAmount - (float) $locked->amount) > 0.009) {
                $this->recordAnomaly($booking, SystemAnomaly::TYPE_PAYMENT_AMOUNT_MISMATCH, $locked->pa_id,
                    "ยอดที่ gateway รับ ({$paidAmount}) ไม่ตรงกับยอดที่ระบบเรียกเก็บ ({$locked->amount}) attempt #{$locked->pa_id}");
                $locked->update(['status' => PaymentAttempt::STATUS_FAILED, 'failure_code' => 'AMOUNT_MISMATCH', 'gateway_snapshot' => $snapshot + ['anomaly' => 'amount_mismatch']]);
                if ($booking !== null) {
                    SeatRealtime::bookingChanged($booking);
                }

                return 'anomaly';
            }

            // การจองหมดเวลา/ถูกยกเลิกแล้ว หรือล็อกใน Redis หมดเวลาและที่นั่ง/บัตรถูกคนอื่นจองไปแล้ว
            if ($booking === null || $booking->status !== Booking::STATUS_PENDING_PAYMENT || ! $booking->claimHolds()) {
                $this->recordAnomaly($booking, SystemAnomaly::TYPE_PAYMENT_LATE, $locked->pa_id,
                    "ได้รับเงินจาก gateway หลังการจองหมดเวลา/ถูกยกเลิก (ที่นั่งถูกปล่อยแล้ว) attempt #{$locked->pa_id} ต้องคืนเงินหรือจัดการด้วยมือ");
                $locked->update(['status' => PaymentAttempt::STATUS_FAILED, 'failure_code' => 'LATE_PAYMENT', 'gateway_snapshot' => $snapshot + ['anomaly' => 'late_payment']]);

                return 'anomaly';
            }

            $locked->update(['gateway_snapshot' => $snapshot]);
            app(PaymentController::class)->completePayment($locked->pa_id);

            return 'completed';
        }, Booking::TRANSACTION_ATTEMPTS);
    }

    /**
     * syncAttempt($attempt, $source)
     * ถาม gateway ถึงสถานะล่าสุดของ attempt แล้วปรับสถานะ (ใช้ตอน reconcile/poll เมื่อ webhook ไม่มา)
     * ถ้าติดต่อ gateway ไม่ได้ จะไม่ถือว่าล้มเหลว (ปล่อย PENDING ให้รอบถัดไปตรวจซ้ำ)
     *
     * @param PaymentAttempt $attempt ความพยายามชำระเงิน
     * @param string $source แหล่งที่มา
     * @return string ผลเหมือน applyResult() หรือ unreachable
     */
    public function syncAttempt(PaymentAttempt $attempt, string $source): string
    {
        if (! $attempt->provider_transaction_id) {
            return 'ignored';
        }

        $data = $this->fetchPayment($attempt->provider_transaction_id);

        return $data === null ? 'unreachable' : $this->applyResult($attempt, $data, $source);
    }

    /**
     * reopenIntent($intent)
     * ให้เจตนาชำระเงินกลับมารอวิธีชำระเงินใหม่หลัง attempt ล้มเหลว/หมดอายุ (ไม่แตะการจองและที่นั่ง)
     *
     * @param PaymentIntent $intent เจตนาชำระเงิน
     * @return void ไม่มีค่าส่งกลับ
     */
    private function reopenIntent(PaymentIntent $intent): void
    {
        if ($intent->status === PaymentIntent::STATUS_PROCESSING) {
            $intent->update(['status' => PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD]);
        }
    }

    /**
     * recordAnomaly($booking, $type, $attemptId, $message)
     * บันทึกความผิดปกติของการชำระเงินให้ผู้ดูแลระบบตรวจ (anomaly_code ซ้ำไม่ได้ จึงบันทึกครั้งเดียวต่อ attempt)
     *
     * @param Booking|null $booking null ได้ = ข้าม
     * @param string $type ค่า SystemAnomaly::TYPE_PAYMENT_* ใช้เก็บใน system_anomaly.type และประกอบ anomaly_code
     * @param int $attemptId รหัส payment_attempt
     * @param string $message ข้อความ
     * @return void ไม่มีค่าส่งกลับ
     */
    private function recordAnomaly(?Booking $booking, string $type, int $attemptId, string $message): void
    {
        Log::warning('PayMock anomaly: ' . $type, ['pa_id' => $attemptId, 'message' => $message]);

        if ($booking === null) {
            return;
        }

        SystemAnomaly::firstOrCreate(
            ['anomaly_code' => "PAYMOCK-{$type}-{$attemptId}"],
            [
                'sa_booking_id'        => $booking->b_id,
                'sa_caused_by_user_id' => $booking->b_user_id,
                'type'                 => $type,
                'message'              => $message,
                'status'               => SystemAnomaly::STATUS_UNRESOLVED,
                'detected_at'          => now(),
            ]
        );
    }

    /**
     * path($suffix)
     * path ของ endpoint รายการชำระเงินที่ PayMock ตามค่า PAYMOCK_API_PREFIX (ค่าปกติ /v1) เช่น /v1/payments/txn_xxx/cancel
     *
     * @param string $suffix ส่วนต่อท้ายหลัง /payments (ว่าง = /payments เฉยๆ)
     * @return string path ที่ใช้เรียก
     */
    private function path(string $suffix = ''): string
    {
        $prefix = '/' . trim((string) config('services.paymock.api_prefix', '/v1'), '/');
        $prefix = $prefix === '/' ? '' : $prefix;

        return $prefix . '/payments' . ($suffix !== '' ? '/' . $suffix : '');
    }

    /**
     * client()
     * HTTP client ไป PayMock (Bearer API key, timeout สั้น ไม่ให้หน้าเว็บค้าง)
     *
     * @return PendingRequest ค่าที่ส่งกลับตามที่อธิบายข้างต้น
     */
    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.paymock.url'), '/'))
            ->withToken((string) config('services.paymock.api_key'))
            ->acceptJson()
            ->timeout(8)
            ->connectTimeout(4);
    }
}
