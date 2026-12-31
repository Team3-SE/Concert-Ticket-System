<?php

/**
 * PaymentController
 * จัดการการชำระเงิน: หน้าชำระเงิน ตรวจ rate limit สร้าง/ยืนยันการชำระเงิน และสร้างคำสั่งซื้อ
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 04/09/2569
 * Updated : 31/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\CustomerOrder;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Services\PaymockService;
use App\Services\SeatRealtime;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PaymentController extends Controller
{
    /* ช่วงเวลาที่ใช้นับการชำระเงินล้มเหลว (นาที) */
    private const RATE_LIMIT_WINDOW_MINUTES = 15;

    /* จำนวนครั้งที่ชำระเงินล้มเหลวได้สูงสุดในช่วงเวลา */
    private const RATE_LIMIT_MAX_FAILURES = 5;

    /* ค่าธรรมเนียมบริการต่อคำสั่งซื้อ (บาท) */
    private const SERVICE_FEE = 30;

    /* ค่าประกันต่อ 1 ตัวเลือก = 5% ของราคาบัตรรวม (เลือกได้ทั้งสองอย่าง คิดค่าประกันแยกกันแล้วรวมกัน) */
    private const PROTECTION_RATE = 0.05;

    /* ตัวเลือกประกันที่รับได้ (ไม่เลือกเลยก็ได้) */
    private const PROTECTION_OPTIONS = ['show', 'travel'];

    /* แปลงช่องทางชำระเงินจากหน้าเว็บเป็นค่าที่เก็บในตาราง payment_attempt */
    private const METHOD_MAP = ['promptpay' => 'PROMPTPAY', 'credit' => 'CREDIT_CARD'];

    /**
     * index($request)
     * แสดงหน้าชำระเงิน ถ้ามี booking_id จะใช้ข้อมูลการจองจริง (ที่นั่ง ยอดเงิน เวลาที่เหลือ ผู้ซื้อ)
     *
     * @param Request $request booking_id หรือ concert_id
     * @return View booking.payment หรือ Redirect เมื่อการจองหมดเวลา
     */
    public function index(Request $request)
    {
        $bookingId = (int) $request->query('booking_id');

        if ($bookingId) {
            if (!$request->user()) {
                return redirect('/')->with('error', 'กรุณาเข้าสู่ระบบก่อนชำระเงิน');
            }

            $booking = $this->findOwnBooking($request, $bookingId);
            $booking->loadMissing(['bookingSeats', 'zone', 'concert.organization']);

            if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
                return redirect()->route('tickets.index');
            }
            if ($booking->checkExpiry()) {
                $this->expireBooking($booking);
                return redirect('/booking?concert_id=' . $booking->concertId())
                    ->with('error', 'หมดเวลาชำระเงิน กรุณาเลือกที่นั่งใหม่');
            }

            // เปิดหน้าชำระเงิน (รวมถึงรีเฟรชหน้า) = ถือที่นั่งต่อ ล็อกหลุดไปแล้วและมีคนอื่นจองต่อ = ใช้การจองนี้ไม่ได้
            if (! $this->keepPresenceHold($booking)) {
                $this->expireBooking($booking);
                return redirect('/booking?concert_id=' . $booking->concertId())
                    ->with('error', 'ที่นั่งถูกปล่อยแล้วเพราะออกจากหน้าชำระเงิน กรุณาเลือกที่นั่งใหม่');
            }

            $concert = $booking->concert;
            $user = $request->user();
            $seats = $booking->bookingSeats;
            $pendingPayment = $this->latestAttempt($booking, PaymentAttempt::STATUS_PENDING);

            // schema 3.4.2: 1 การจอง = 1 โซน ชื่อโซนและราคาต่อใบเก็บไว้ที่ booking
            $checkout = [
                'bookingId'     => $booking->b_id,
                'concertId'     => $booking->concertId(),   // ใช้ชื่อช่อง Real-time ของการจอง
                'zoneName'      => (string) $booking->zone_name_snapshot,
                // โซนยืนไม่มีเลขที่นั่ง แสดงเป็น "บัตรยืน"
                'seatNo'        => $seats->isNotEmpty() ? $seats->pluck('seat_label_snapshot')->filter()->join(', ') : 'บัตรยืน',
                'quantity'      => $booking->isStanding() ? (int) $booking->standing_quantity : $seats->count(),
                'ticketPrice'   => (float) $booking->zone_price_snapshot,
                'subtotal'      => (float) $booking->total_amount,
                'serviceFee'    => self::SERVICE_FEE,
                'protectionRate' => self::PROTECTION_RATE,
                'secondsLeft'   => max(0, (int) now()->diffInSeconds($booking->expiry_time, false)),
                'orderCode'     => $booking->order_code_reserved,
                'paymentId'     => $pendingPayment?->pa_id,
                'gatewayEnabled' => app(PaymockService::class)->enabled(),   // true = ชำระผ่าน PayMock (รองรับบัตรเครดิต)
                'buyer'         => [
                    'name'  => trim($user->first_name . ' ' . $user->last_name),
                    'email' => $user->email,
                    'phone' => $user->phone,
                ],
            ];

            return view('user.booking.payment', [
                'concert'      => $concert,
                'organization' => $concert?->organization,
                'checkout'     => $checkout,
            ]);
        }

        // ไม่มี booking_id: แสดงหน้าตัวอย่างแบบเดิม (ค่าจาก query string)
        $concertId = (int) $request->query('concert_id');

        $concert = $concertId
            ? Concert::with('organization')->whereKey($concertId)->firstOrFail()
            : Concert::with('organization')->where('status', Concert::STATUS_ON_SALE)->orderBy('event_datetime')->first();

        return view('user.booking.payment', [
            'concert'      => $concert,
            'organization' => $concert?->organization,
            'checkout'     => null,
        ]);
    }

    /**
     * store($request)
     * เตรียมการชำระเงินของการจอง: ใช้ payment_intent เดิมของการจอง (หมายเลขคำสั่งซื้อไม่เปลี่ยน) และใช้ attempt ที่รออยู่ถ้าช่องทาง/ยอดยังตรง
     * ไม่ตรง = ยกเลิก attempt เดิมที่ gateway (เก็บไว้เป็นหลักฐาน) แล้วสร้าง attempt ใหม่ที่มี Idempotency-Key ใหม่
     *
     * @param Request $request booking_id, method, protection = array ของ show/travel จะว่างก็ได้
     * @return JsonResponse { payment_id (= รหัส attempt), order_code, amount, gateway }
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'booking_id' => ['required', 'integer'],
            'method'     => ['required', 'in:' . implode(',', array_keys(self::METHOD_MAP))],
            'protection'   => ['nullable', 'array', 'max:' . count(self::PROTECTION_OPTIONS)],
            'protection.*' => ['string', 'distinct', 'in:' . implode(',', self::PROTECTION_OPTIONS)],
        ]);
        $protection = array_values($data['protection'] ?? []);

        $booking = $this->findOwnBooking($request, (int) $data['booking_id']);

        if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
            return response()->json(['message' => 'การจองนี้ชำระเงินแล้วหรือถูกยกเลิก'], 409);
        }
        if ($booking->checkExpiry()) {
            $this->expireBooking($booking);
            return response()->json(['message' => 'หมดเวลาชำระเงิน กรุณาเลือกที่นั่งใหม่'], 410);
        }

        $method = self::METHOD_MAP[$data['method']];
        $amount = $this->calculateAmount($booking, $protection);
        $paymock = app(PaymockService::class);

        $attempt = $this->latestAttempt($booking, PaymentAttempt::STATUS_PENDING);

        if ($attempt && ($attempt->method !== $method || abs((float) $attempt->amount - $amount) >= 0.01)) {
            // เปลี่ยนช่องทาง/ยอด/ประกัน: attempt เดิมแก้ไม่ได้ ปิดเป็น EXPIRED (superseded) แล้วสร้างใหม่
            // ปิดเฉพาะเมื่อยังรอผลอยู่: ถ้า webhook เพิ่งยืนยันว่าจ่ายสำเร็จ ห้ามเขียนทับเป็น EXPIRED
            $closed = PaymentAttempt::whereKey($attempt->pa_id)
                ->where('status', PaymentAttempt::STATUS_PENDING)
                ->update(['status' => PaymentAttempt::STATUS_EXPIRED, 'failure_code' => 'SUPERSEDED']);
            if ($closed === 0) {
                return response()->json(['message' => 'สถานะการชำระเงินเปลี่ยนไปแล้ว กรุณารีเฟรชหน้าอีกครั้ง'], 409);
            }
            // ปิดในระบบเราก่อนแล้วค่อยยกเลิกที่ gateway (webhook ของการยกเลิกจะไม่มาแก้สถานะแทรก)
            if ($attempt->provider_transaction_id && $paymock->enabled()) {
                $paymock->cancelPayment($attempt->provider_transaction_id);
            }
            $attempt = null;
        }

        if ($attempt === null) {
            $request->merge(['method' => $method]);
            $attempt = $this->processPayment($request, $booking->b_id, $protection);
        } else {
            // ช่องทาง/ยอดเดิม: อัปเดตเฉพาะข้อมูลประกันในเจตนาชำระเงิน
            $this->syncIntentMetadata($attempt->intent, $booking, $protection);
        }

        // เชื่อม PayMock: สร้างรายการที่ gateway (ได้ QR / ลิงก์กรอกบัตร) ถ้าไม่ได้ตั้งค่า PAYMOCK_URL จะใช้การจำลองแบบเดิม
        $gateway = null;
        if ($paymock->enabled()) {
            try {
                $gateway = $this->ensureGatewayAttempt($paymock, $attempt, $booking, $request->getSchemeAndHttpHost());
            } catch (HttpExceptionInterface $e) {
                throw $e;   // การจองถูกยกเลิกระหว่างสร้างรายการ (409) ไม่ใช่ gateway มีปัญหา
            } catch (\Throwable $e) {
                report($e);
                return response()->json(['message' => 'ระบบชำระเงินไม่พร้อมใช้งานชั่วคราว กรุณาลองใหม่อีกครั้ง'], 502);
            }
        }

        return response()->json([
            'payment_id' => $attempt->pa_id,   // ชื่อ key เดิมที่ JS หน้า payment ใช้ (ค่าคือรหัส payment_attempt)
            'order_code' => $attempt->intent->order_code,
            'amount'     => (float) $attempt->amount,
            'gateway'    => $gateway,          // null = ไม่ใช้ gateway | { method, qr_image, qrcode_url, checkout_url }
        ]);
    }

    /**
     * ensureGatewayAttempt($paymock, $attempt, $booking, $returnOrigin)
     * ให้ attempt มีรายการที่ PayMock (ถ้ายังไม่มี id ก็สร้าง โดยใช้ Idempotency-Key ของ attempt เดิมซ้ำได้อย่างปลอดภัยเมื่อ timeout)
     * เก็บ origin ที่ผู้ใช้เปิดเว็บไว้ใน gateway_snapshot ด้วย เพื่อให้ attempt ที่ลองบัตรใหม่ (สร้างแบบ server-to-server) กลับมาที่ host เดิม
     *
     * @param PaymockService $paymock ข้อมูลจาก PayMock
     * @param PaymentAttempt $attempt PENDING
     * @param Booking $booking ข้อมูลการจอง
     * @param string|null $returnOrigin scheme + host ที่เบราว์เซอร์ของผู้ใช้เปิดเว็บอยู่ (null = ใช้ APP_URL)
     * @return array { method, qr_image, qrcode_url, checkout_url, bank_simulator_url }
     */
    private function ensureGatewayAttempt(PaymockService $paymock, PaymentAttempt $attempt, Booking $booking, ?string $returnOrigin = null): array
    {
        $attempt->refresh()->loadMissing('intent');

        if (! $attempt->provider_transaction_id) {
            $created = $paymock->createAttempt($attempt, $booking, $returnOrigin);

            $attempt->update([
                'provider_transaction_id' => $created['id'],
                'gateway_snapshot'        => array_merge($attempt->gateway_snapshot ?? [], array_filter([
                    'gateway'       => $created + ['method' => $attempt->method, 'amount' => (float) $attempt->amount],
                    'return_origin' => $returnOrigin,
                ])),
            ]);

            // การจองหมดเวลา/ถูกยกเลิกระหว่างที่รอ gateway: ปิดรายการที่เพิ่งสร้าง ไม่ให้ QR ใช้จ่ายได้
            if ($attempt->refresh()->status !== PaymentAttempt::STATUS_PENDING) {
                $paymock->cancelPayment($created['id']);
                abort(409, 'การจองนี้หมดเวลาหรือถูกยกเลิกแล้ว กรุณาเลือกที่นั่งใหม่');
            }

            $attempt->intent->update(['status' => PaymentIntent::STATUS_PROCESSING]);
        }

        $gateway = $attempt->gateway_snapshot['gateway'] ?? [];

        return [
            'method'       => $attempt->method,
            'qr_image'     => $attempt->method === 'PROMPTPAY' ? $paymock->fetchQrImage($attempt->provider_transaction_id) : null,   // ภาพ QR จาก PayMock (data URI)
            'qrcode_url'   => $paymock->publicUrl($gateway['qrcode_url'] ?? null),   // สำรอง: ให้เบราว์เซอร์โหลดจาก PayMock ตรง
            'checkout_url' => $paymock->publicUrl($gateway['checkout_url'] ?? null),
            // ลิงก์จำลองหน้าแอปธนาคาร (เฉพาะเครื่อง dev ใช้แทนการสแกน QR จริง)
            'bank_simulator_url' => app()->environment('local') ? $paymock->publicUrl($gateway['bank_simulator_url'] ?? null) : null,
        ];
    }

    /**
     * mockComplete($request, $paymentId)
     * จำลองว่าธนาคารยืนยันการชำระเงินสำเร็จ (ใช้ได้เฉพาะเครื่อง dev ที่ APP_ENV=local แทน webhook ของ payment provider)
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param int $paymentId รหัสความพยายามชำระเงิน (payment_attempt)
     * @return JsonResponse { order_code, redirect }
     */
    public function mockComplete(Request $request, int $paymentId): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);

        $attempt = PaymentAttempt::with('intent.booking')->findOrFail($paymentId);
        abort_unless((int) $attempt->intent?->booking?->b_user_id === (int) $request->user()->u_id, 403);

        if ($attempt->status !== PaymentAttempt::STATUS_PENDING) {
            return response()->json(['message' => 'รายการนี้ไม่ได้อยู่ในสถานะรอชำระ'], 409);
        }

        $order = $this->completePayment($paymentId);

        return response()->json([
            'order_code' => $order->order_code,
            'redirect'   => route('tickets.index'),
        ]);
    }

    /**
     * gatewayReturn(request, bookingId)
     * จุดกลับจาก Hosted Checkout ของบัตรเครดิต Redirect ไม่ใช่หลักฐานการชำระเงิน:
     * อ่านสถานะล่าสุดจาก gateway อีกครั้งก่อนเลือกหน้าปลายทางเสมอ เพื่อรองรับ webhook
     * ที่ยังรอ queue อยู่หรือผู้ใช้ปิดหน้า checkout ก่อน webhook มาถึง.
     */
    public function gatewayReturn(Request $request, int $bookingId): \Illuminate\Http\RedirectResponse
    {
        $booking = $this->findOwnBooking($request, $bookingId);
        $attempt = $this->latestAttempt($booking);

        // attempt ของ PayMock จบแล้วเมื่อบัตรไม่ผ่าน: ถ้า checkout ขอลองใหม่ ให้สร้าง attempt ใหม่ (Idempotency-Key ใหม่)
        // แล้วพา browser กลับหน้ากรอกบัตรเดิม attempt ที่ล้มเหลวยังเก็บไว้เป็นหลักฐาน และที่นั่งไม่ถูกปล่อย
        if ($request->boolean('retry_card')
            && $attempt
            && $attempt->method === 'CREDIT_CARD'
            && $attempt->status === PaymentAttempt::STATUS_FAILED
            && $booking->status === Booking::STATUS_PENDING_PAYMENT) {
            if ($booking->checkExpiry()) {
                $this->expireBooking($booking);

                return redirect('/booking?concert_id=' . $booking->concertId())
                    ->with('error', 'หมดเวลาชำระเงิน กรุณาเลือกที่นั่งใหม่');
            }

            try {
                $retryAttempt = $this->createCardRetry($booking, $attempt);
                $gateway = $this->ensureGatewayAttempt(app(PaymockService::class), $retryAttempt, $booking, $request->getSchemeAndHttpHost());

                return redirect()->away($gateway['checkout_url']);
            } catch (\Throwable $exception) {
                report($exception);

                return redirect('/payment?booking_id=' . $booking->b_id)
                    ->with('error', 'ไม่สามารถสร้างรายการชำระเงินใหม่ได้ กรุณาลองอีกครั้ง');
            }
        }

        if ($attempt
            && $attempt->method === 'CREDIT_CARD'
            && $attempt->status === PaymentAttempt::STATUS_PENDING
            && $attempt->provider_transaction_id
            && app(PaymockService::class)->enabled()) {
            // ไม่อ่านผลใด ๆ จาก redirect; GET นี้ใช้ API key ระหว่าง backend กับ gateway.
            app(PaymockService::class)->syncAttempt($attempt, 'return');
            $booking->refresh();
            $attempt->refresh();
        }

        if ($booking->status === Booking::STATUS_CONFIRMED) {
            return redirect()->route('tickets.index');
        }

        if ($booking->checkExpiry()) {
            $this->expireBooking($booking);

            return redirect('/booking?concert_id=' . $booking->concertId())
                ->with('error', 'หมดเวลาชำระเงิน กรุณาเลือกที่นั่งใหม่');
        }

        $message = $attempt?->status === PaymentAttempt::STATUS_FAILED
            ? 'การชำระเงินไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'
            : 'กำลังยืนยันผลการชำระเงิน กรุณาตรวจสอบสถานะอีกครั้ง';

        return redirect('/payment?booking_id=' . $booking->b_id)->with('error', $message);
    }

    /**
     * createCardRetry($booking, $failedAttempt)
     * สร้าง attempt บัตรเครดิตใหม่ใน payment_intent เดิม (ยอดและข้อมูลลูกค้าเดิม) โดยไม่แก้ attempt ที่ล้มเหลว
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param PaymentAttempt $failedAttempt attempt ที่ล้มเหลวล่าสุด
     * @return PaymentAttempt ที่สร้างขึ้น (PENDING)
     */
    private function createCardRetry(Booking $booking, PaymentAttempt $failedAttempt): PaymentAttempt
    {
        return DB::transaction(function () use ($booking, $failedAttempt) {
            $lockedBooking = Booking::whereKey($booking->b_id)->lockForUpdate()->firstOrFail();
            $latest = $this->latestAttempt($lockedBooking);

            if (! $latest || $latest->pa_id !== $failedAttempt->pa_id || $latest->status !== PaymentAttempt::STATUS_FAILED) {
                throw new \RuntimeException('Payment retry is no longer available.');
            }

            return $this->newAttempt(
                $latest->intent,
                'CREDIT_CARD',
                (float) $latest->amount,
                $lockedBooking,
                $latest->gateway_snapshot['client'] ?? [],
                ['retryOfAttemptId' => $latest->pa_id],
            );
        });
    }

    /**
     * createGatewayCardRetry($attemptId, $bookingId, $providerId, $failureCode)
     * ใช้โดย PayMock card-retry bridge (server-to-server): สร้าง attempt ใหม่ + รายการใหม่ที่ gateway โดยเก็บ attempt เดิมไว้เป็นหลักฐาน
     *
     * @param int $attemptId รหัส payment_attempt ที่ล้มเหลว (metadata.p_id)
     * @param int $bookingId รหัสการจอง
     * @param string $providerId รหัสรายการที่ gateway
     * @param string|null $failureCode รหัสสาเหตุที่ล้มเหลว
     * @return array { payment_id, checkout_url }
     */
    public function createGatewayCardRetry(int $attemptId, int $bookingId, string $providerId, ?string $failureCode): array
    {
        $failedAttempt = PaymentAttempt::with('intent.booking')->findOrFail($attemptId);
        $booking = $failedAttempt->intent?->booking;

        if (! $booking
            || $booking->b_id !== $bookingId
            || $booking->status !== Booking::STATUS_PENDING_PAYMENT
            || $failedAttempt->method !== 'CREDIT_CARD'
            || $failedAttempt->provider_transaction_id !== $providerId) {
            throw new \RuntimeException('Card retry does not match the current booking payment.');
        }

        // gateway ตัดสิน attempt นี้แล้ว: ปรับสถานะทันที เพื่อให้ webhook COMPLETED ที่ตามมาเป็นของ attempt ใหม่ ไม่ใช่ของอันที่ล้มเหลว
        if ($failedAttempt->status === PaymentAttempt::STATUS_PENDING) {
            app(PaymockService::class)->applyResult($failedAttempt, [
                'id'           => $providerId,
                'status'       => 'FAILED',
                'failure_code' => $failureCode,
            ], 'card_retry');
            $failedAttempt->refresh();
        }

        if ($failedAttempt->status !== PaymentAttempt::STATUS_FAILED || $booking->checkExpiry()) {
            throw new \RuntimeException('Card retry is no longer available.');
        }

        $retryAttempt = $this->createCardRetry($booking, $failedAttempt);
        // คำขอนี้มาจาก PayMock ไม่ใช่เบราว์เซอร์ จึงใช้ origin ที่ attempt เดิมเก็บไว้
        $gateway = $this->ensureGatewayAttempt(
            app(PaymockService::class),
            $retryAttempt,
            $booking,
            $failedAttempt->gateway_snapshot['return_origin'] ?? null
        );

        if (empty($gateway['checkout_url'])) {
            throw new \RuntimeException('Card retry gateway checkout URL is unavailable.');
        }

        return [
            'payment_id'   => $retryAttempt->pa_id,
            'checkout_url' => $gateway['checkout_url'],
        ];
    }

    /**
     * checkRateLimit(customerId, ipAddress, deviceFingerprint)
     * ตรวจว่าการชำระเงินล้มเหลวเกินจำนวนที่กำหนดในช่วงเวลาหรือไม่ (ตามผู้ใช้ IP และอุปกรณ์ ที่บันทึกไว้ใน attempt)
     *
     * @param int $customerId รหัสลูกค้า
     * @param string $ipAddress ที่อยู่ IP
     * @param string|null $deviceFingerprint ลายนิ้วมืออุปกรณ์
     * @return bool true ถ้ายังชำระเงินได้
     */
    public function checkRateLimit(int $customerId, string $ipAddress, ?string $deviceFingerprint): bool
    {
        $failCount = PaymentAttempt::whereHas('intent.booking', fn ($q) => $q->where('b_user_id', $customerId))
            ->where('status', PaymentAttempt::STATUS_FAILED)
            ->where('created_at', '>=', now()->subMinutes(self::RATE_LIMIT_WINDOW_MINUTES))
            ->where(function ($q) use ($ipAddress, $deviceFingerprint) {
                $q->whereJsonContains('gateway_snapshot->client->ipAddress', $ipAddress);
                if ($deviceFingerprint) {
                    $q->orWhereJsonContains('gateway_snapshot->client->deviceFingerprint', $deviceFingerprint);
                }
            })
            ->count();

        return $failCount < self::RATE_LIMIT_MAX_FAILURES;
    }

    /**
     * processPayment($request, $bookingId, $protection)
     * ตรวจ rate limit แล้วเตรียม payment_intent ของการจอง (สร้างถ้ายังไม่มี) และสร้าง payment_attempt ใหม่
     * (บันทึก IP และ device fingerprint ไว้ใน attempt ส่วนค่าธรรมเนียม/ประกันอยู่ใน payment_intent.metadata)
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param int $bookingId รหัสการจอง
     * @param array $protection array ของ show/travel
     * @return PaymentAttempt ที่สร้างขึ้น
     */
    public function processPayment(Request $request, int $bookingId, array $protection = []): PaymentAttempt
    {
        $request->validate([
            'method' => ['required', 'in:PROMPTPAY,CREDIT_CARD'],
        ]);

        $booking = Booking::findOrFail($bookingId);
        $ipAddress = $request->ip();
        $deviceFingerprint = $request->header('X-Device-Fingerprint');

        if (!$this->checkRateLimit((int) $booking->b_user_id, $ipAddress, $deviceFingerprint)) {
            abort(429, 'คำขอชำระเงินเกินจำนวนที่กำหนด กรุณารอสักครู่');
        }

        return DB::transaction(function () use ($request, $booking, $protection, $ipAddress, $deviceFingerprint) {
            // ล็อกแถวการจอง กัน 2 คำขอสร้าง intent/attempt พร้อมกัน
            $locked = Booking::whereKey($booking->b_id)->lockForUpdate()->firstOrFail();
            $amount = $this->calculateAmount($locked, $protection);
            $method = (string) $request->input('method');

            // คำขอที่เข้ามาพร้อมกัน (กดซ้ำ/เปิดสองแท็บ) เพิ่งสร้าง attempt ไปแล้ว: ใช้อันเดิม ไม่สร้างรายการชำระเงินซ้อนกัน
            $pending = $this->latestAttempt($locked, PaymentAttempt::STATUS_PENDING);
            if ($pending !== null) {
                abort_if($pending->method !== $method || abs((float) $pending->amount - $amount) >= 0.01,
                    409, 'มีรายการชำระเงินที่กำลังดำเนินการอยู่ กรุณาลองใหม่อีกครั้ง');

                return $pending;
            }

            $intent = PaymentIntent::where('pi_booking_id', $locked->b_id)->first()
                ?? PaymentIntent::create([
                    'pi_booking_id' => $locked->b_id,
                    'amount'        => $amount,
                    'currency'      => 'THB',
                    'status'        => PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
                    // หมายเลขคำสั่งซื้อที่จองไว้ที่ booking.order_code_reserved แสดงในหน้าต่าง QR และใช้ตอนสร้าง CustomerOrder
                    'order_code'    => $locked->order_code_reserved,
                ]);

            $this->syncIntentMetadata($intent, $locked, $protection);

            return $this->newAttempt(
                $intent,
                $method,
                $amount,
                $locked,
                ['ipAddress' => $ipAddress, 'deviceFingerprint' => $deviceFingerprint],
            );
        });
    }

    /**
     * newAttempt($intent, $method, $amount, $booking, $client, $extra)
     * สร้างแถว payment_attempt ใหม่ (PENDING) ต่อท้ายลำดับของ intent (ต้องเรียกภายใน transaction ที่ล็อกการจองแล้ว)
     *
     * @param PaymentIntent $intent เจตนาชำระเงิน
     * @param string $method PROMPTPAY|CREDIT_CARD
     * @param float $amount ยอดของ attempt นี้
     * @param Booking $booking ข้อมูลการจอง (ใช้เวลาหมดอายุ)
     * @param array $client ข้อมูลผู้เรียก { ipAddress, deviceFingerprint }
     * @param array $extra ข้อมูลเพิ่มใน gateway_snapshot
     * @return PaymentAttempt ที่สร้างขึ้น
     */
    private function newAttempt(PaymentIntent $intent, string $method, float $amount, Booking $booking, array $client, array $extra = []): PaymentAttempt
    {
        // ตรวจซ้ำหลังล็อกแถวการจอง: อาจเพิ่งถูกยกเลิกหรือหมดเวลาระหว่างที่คำขอนี้รอล็อก
        if ($booking->status !== Booking::STATUS_PENDING_PAYMENT || $booking->checkExpiry()) {
            abort(409, 'การจองนี้หมดเวลาหรือถูกยกเลิกแล้ว กรุณาเลือกที่นั่งใหม่');
        }

        // กดชำระเงินแล้ว: ถือที่นั่งจนครบเวลาการจอง ไม่ต้องพึ่งหน้าชำระเงิน (ลูกค้าอาจสลับไปแอปธนาคารหรือหน้ากรอกบัตร)
        if (! $booking->claimHolds($booking->expiry_time)) {
            abort(409, 'ที่นั่งถูกปล่อยแล้วเพราะออกจากหน้าชำระเงิน กรุณาเลือกที่นั่งใหม่');
        }

        $attempt = PaymentAttempt::create([
            'pa_payment_intent_id' => $intent->pi_id,
            'attempt_number'       => ((int) PaymentAttempt::where('pa_payment_intent_id', $intent->pi_id)->max('attempt_number')) + 1,
            'method'               => $method,
            'amount'               => $amount,
            'currency'             => 'THB',
            'status'               => PaymentAttempt::STATUS_PENDING,
            'provider'             => PaymentAttempt::PROVIDER_PAYMOCK,
            'gateway_snapshot'     => ['client' => $client] + $extra,
            'expires_at'           => $booking->expiry_time,
        ]);

        // intent กลับมาเป็นรอวิธีชำระเงินจนกว่า attempt นี้จะถูกสร้างที่ gateway สำเร็จ (ensureGatewayAttempt จะตั้งเป็น PROCESSING)
        if ($intent->status !== PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD) {
            $intent->update(['status' => PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD]);
        }

        return $attempt->setRelation('intent', $intent);
    }

    /**
     * syncIntentMetadata($intent, $booking, $protection)
     * อัปเดตยอด ค่าธรรมเนียม และประกันของ payment_intent ให้ตรงกับตัวเลือกล่าสุด (หมายเลขคำสั่งซื้อคงเดิม)
     *
     * @param PaymentIntent $intent เจตนาชำระเงิน
     * @param Booking $booking ข้อมูลการจอง
     * @param array $protection array ของ show/travel
     * @return void ไม่มีค่าส่งกลับ
     */
    private function syncIntentMetadata(PaymentIntent $intent, Booking $booking, array $protection): void
    {
        $intent->update([
            'amount'   => $this->calculateAmount($booking, $protection),
            'metadata' => array_merge($intent->metadata ?? [], [
                'protection'    => $protection,
                'serviceFee'    => self::SERVICE_FEE,
                'protectionFee' => $this->calculateProtectionFee($booking, $protection),
            ]),
        ]);
    }

    /**
     * latestAttempt($booking, $status)
     * attempt ล่าสุดของการจอง (กรองตามสถานะได้)
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param string|null $status null = ทุกสถานะ
     * @return PaymentAttempt|null ค่าที่ส่งกลับตามที่อธิบายข้างต้น
     */
    private function latestAttempt(Booking $booking, ?string $status = null): ?PaymentAttempt
    {
        return PaymentAttempt::with('intent')
            ->whereIn('pa_payment_intent_id', PaymentIntent::where('pi_booking_id', $booking->b_id)->select('pi_id'))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('pa_id')
            ->first();
    }

    /**
     * verifyPayment($paymentId)
     * ตรวจสอบสถานะธุรกรรมการชำระเงิน
     *
     * @param int $paymentId รหัสความพยายามชำระเงิน (payment_attempt)
     * @return bool true ถ้าชำระเงินสำเร็จ
     */
    public function verifyPayment(int $paymentId): bool
    {
        return PaymentAttempt::findOrFail($paymentId)->status === PaymentAttempt::STATUS_COMPLETED;
    }

    /**
     * completePayment($paymentId)
     * ยืนยันการชำระเงินและการจอง: attempt เป็น COMPLETED, intent เป็น SUCCEEDED แล้วสร้างคำสั่งซื้อพร้อม snapshot และบัตร
     *
     * @param int $paymentId รหัสความพยายามชำระเงิน (payment_attempt)
     * @return CustomerOrder ที่สร้างขึ้น
     */
    public function completePayment(int $paymentId): \App\Models\CustomerOrder
    {
        $order = DB::transaction(function () use ($paymentId) {
            // ล็อกการจองก่อน แล้วล็อก attempt กันยืนยันซ้ำพร้อมกัน (webhook + poll + reconcile)
            Booking::lockForAttempt(PaymentAttempt::findOrFail($paymentId));
            $attempt = PaymentAttempt::whereKey($paymentId)->lockForUpdate()->firstOrFail();
            $attempt->load(['intent.booking.zone', 'intent.booking.concert.organization']);
            $intent = $attempt->intent;
            $booking = $intent->booking;

            if ($attempt->status !== PaymentAttempt::STATUS_PENDING) {
                abort(409, 'รายการชำระเงินนี้ถูกประมวลผลไปแล้ว');
            }

            // การจองหมดเวลา/ถูกยกเลิกแล้ว (ที่นั่งถูกปล่อยไปแล้ว) ห้ามยืนยันการชำระเงิน
            if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
                abort(409, 'การจองนี้หมดเวลาหรือถูกยกเลิกแล้ว');
            }

            $concert = $booking->concert;
            $customer = AppUser::find($booking->b_user_id);

            // attempt → COMPLETED, intent → SUCCEEDED (ชี้ attempt ที่สำเร็จ)
            $attempt->update(['status' => PaymentAttempt::STATUS_COMPLETED, 'paid_at' => now()]);
            $intent->update(['status' => PaymentIntent::STATUS_SUCCEEDED, 'succeeded_attempt_id' => $attempt->pa_id]);

            // ยืนยัน Booking (ตรวจล็อกใน Redis, ที่นั่งเป็น sold, ปิดประวัติล็อก, โซนยืนเพิ่มยอด sold)
            $booking->confirmBooking();

            // สร้าง CustomerOrder พร้อม Snapshot (schema 3.4.2 เก็บโซน ราคา ยอดรวม จำนวน และอีเมลผู้ซื้อด้วย)
            $order = CustomerOrder::create([
                'uo_booking_id'              => $booking->b_id,
                'uo_payment_attempt_id'      => $attempt->pa_id,
                'order_code'                 => $intent->order_code,
                'concert_name_snapshot'      => $concert->name,
                'artist_snapshot'            => $concert->artist,
                'venue_snapshot'             => $concert->venue,
                'event_datetime_snapshot'    => $concert->event_datetime,
                'organization_name_snapshot' => $concert->organization?->name ?? '',
                'user_firstname_snapshot'    => $customer?->first_name ?? '',
                'user_lastname_snapshot'     => $customer?->last_name ?? '',
                'user_phone_snapshot'        => $customer?->phone,
                'user_email_snapshot'        => $customer?->email,
                'zone_name_snapshot'         => $booking->zone_name_snapshot,
                'unit_price_snapshot'        => $booking->zone_price_snapshot,
                'total_amount_snapshot'      => $booking->total_amount,
                'quantity'                   => $booking->ticketQuantity(),
                'order_date'                 => now(),
            ]);

            // สร้าง Ticket ผ่าน TicketController (1 ใบต่อ 1 ที่นั่ง/บัตรยืน)
            (new TicketController())->generateTickets($order->uo_id);

            // รายได้/ตั๋วขายแล้วเพิ่มหลังสร้างคำสั่งซื้อ: แจ้งหน้าตรวจสอบของผู้จัดให้ดึงตัวเลขใหม่
            SeatRealtime::statsChanged((int) $concert->c_id, 'payment');

            return $order;
        }, Booking::TRANSACTION_ATTEMPTS);

        return $order;
    }

    /**
     * status($request, $bookingId)
     * ตรวจสถานะการจองกับ server (หน้าชำระเงินเรียกตอนตัวนับเวลาถึง 0 ก่อนแจ้งว่าไม่สำเร็จ)
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param int $bookingId รหัสการจอง
     * @return JsonResponse { status, seconds_left }
     */
    public function status(Request $request, int $bookingId): JsonResponse
    {
        $booking = $this->findOwnBooking($request, $bookingId);
        $attempt = $this->latestAttempt($booking);

        // webhook ยังไม่มา/หาย: ถาม PayMock ตรง ๆ แล้วปรับสถานะ (หน้าชำระเงินเรียกทุกไม่กี่วินาทีขณะเปิด QR)
        if ($attempt && $booking->status === Booking::STATUS_PENDING_PAYMENT
            && $attempt->status === PaymentAttempt::STATUS_PENDING && $attempt->provider_transaction_id) {
            app(PaymockService::class)->syncAttempt($attempt, 'poll');
            $booking->refresh();
            $attempt->refresh();
        }

        // EXPIRED (หมดอายุที่ gateway) แสดงให้หน้าเว็บเหมือน FAILED: ชำระใหม่ได้ถ้าการจองยังไม่หมดเวลา
        $paymentStatus = $attempt?->status === PaymentAttempt::STATUS_EXPIRED ? PaymentAttempt::STATUS_FAILED : $attempt?->status;

        return response()->json([
            'status'         => $booking->status,
            'payment_status' => $paymentStatus,   // PENDING | COMPLETED | FAILED (FAILED = ชำระไม่สำเร็จ ลองใหม่ได้ถ้ายังไม่หมดเวลา)
            'seconds_left'   => $booking->expiry_time ? max(0, (int) now()->diffInSeconds($booking->expiry_time, false)) : 0,
        ]);
    }

    /**
     * cancel($request, $bookingId)
     * ยกเลิกการจองที่ยังรอชำระเงิน (กดย้อนกลับจากหน้าชำระเงิน) แล้วปลดล็อกที่นั่งทันที
     * เปิด QR หรือหน้ากรอกบัตรไปแล้ว: ต้องส่ง confirm = true (ผู้ใช้กดยืนยันใน popup) แล้วปิดรายการที่ gateway ให้สำเร็จก่อน
     * จึงไม่มีกรณียกเลิกแล้ว QR เดิมยังจ่ายได้ ถ้าจ่ายสำเร็จไปก่อนแล้วจะไม่ยกเลิก และตอบ paid = true (ออกตั๋วแล้ว)
     *
     * @param Request $request confirm (ไม่ส่ง = ยังไม่ได้ยืนยัน)
     * @param int $bookingId รหัสการจอง
     * @return JsonResponse { cancelled, requires_confirmation?, paid?, redirect?, message? }
     */
    public function cancel(Request $request, int $bookingId): JsonResponse
    {
        $booking = $this->findOwnBooking($request, $bookingId);
        $attempt = $booking->status === Booking::STATUS_PENDING_PAYMENT
            ? $this->latestAttempt($booking, PaymentAttempt::STATUS_PENDING)
            : null;

        if ($attempt !== null) {
            $paymock = app(PaymockService::class);
            $isAtGateway = $paymock->enabled() && $attempt->provider_transaction_id;

            // สร้างรายการที่ gateway ไม่สำเร็จ (ไม่มีรหัสรายการ) = ยังไม่มีอะไรให้จ่าย ไม่ต้องถามยืนยัน
            if (($isAtGateway || ! $paymock->enabled()) && ! $request->boolean('confirm')) {
                return $this->cancelNeedsConfirmation();
            }
            if ($isAtGateway && ! $paymock->closePayment($attempt)) {
                return response()->json([
                    'cancelled' => false,
                    'message'   => 'ติดต่อระบบชำระเงินไม่ได้ จึงยังไม่ได้ยกเลิกการจอง กรุณาลองใหม่อีกครั้ง',
                ], 503);
            }

            PaymentAttempt::whereKey($attempt->pa_id)
                ->where('status', PaymentAttempt::STATUS_PENDING)
                ->update(['status' => PaymentAttempt::STATUS_EXPIRED, 'failure_code' => 'USER_CANCELLED']);
        }

        $booking->releaseSeats(onlyIfUnpaid: true);

        return match ($booking->refresh()->status) {
            Booking::STATUS_CANCELLED => response()->json(['cancelled' => true]),
            Booking::STATUS_CONFIRMED => response()->json([
                'cancelled' => false,
                'paid'      => true,
                'message'   => 'การจองนี้ชำระเงินสำเร็จแล้ว จึงไม่ได้ยกเลิก',
                'redirect'  => route('tickets.index'),
            ], 409),
            // เพิ่งกดชำระเงินจากอีกแท็บพอดี: มีรายการใหม่ที่ต้องยืนยันก่อนยกเลิก
            default => $this->cancelNeedsConfirmation(),
        };
    }

    /**
     * cancelNeedsConfirmation()
     * คำตอบเมื่อมีรายการชำระเงินที่เปิดไว้ ให้หน้าเว็บถามผู้ใช้ก่อนยกเลิก
     *
     * @return JsonResponse { cancelled, requires_confirmation, message }
     */
    private function cancelNeedsConfirmation(): JsonResponse
    {
        return response()->json([
            'cancelled'             => false,
            'requires_confirmation' => true,
            'message'               => 'มีรายการชำระเงินที่รอยืนยันอยู่',
        ], 409);
    }

    /**
     * heartbeat($request, $bookingId)
     * หน้าชำระเงินเรียกทุก 15 วินาทีเพื่อตรวจว่าการจองยังใช้ได้ และถือล็อกที่นั่งไว้จนหมดเวลาการจอง (10 นาที)
     * ล็อกหลุดแล้วและที่นั่งถูกคนอื่นจองต่อ = ยกเลิกการจองนี้ แล้วตอบ active = false ให้หน้าเว็บพาไปเลือกที่นั่งใหม่
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param int $bookingId รหัสการจอง
     * @return JsonResponse { active, status, paying }
     */
    public function heartbeat(Request $request, int $bookingId): JsonResponse
    {
        $booking = $this->findOwnBooking($request, $bookingId);

        if ($booking->status !== Booking::STATUS_PENDING_PAYMENT || $booking->checkExpiry()) {
            return response()->json(['active' => false, 'status' => $booking->status, 'paying' => false]);
        }

        if (! $this->keepPresenceHold($booking)) {
            $this->expireBooking($booking);

            return response()->json(['active' => false, 'status' => Booking::STATUS_CANCELLED, 'paying' => false]);
        }

        // ชำระเงินสำเร็จ/ถูกยกเลิกระหว่างที่คำขอนี้ทำงาน
        if ($booking->refresh()->status !== Booking::STATUS_PENDING_PAYMENT) {
            return response()->json(['active' => false, 'status' => $booking->status, 'paying' => false]);
        }

        return response()->json([
            'active' => true,
            'status' => $booking->status,
            'paying' => $booking->hasPendingPaymentAttempt(),
        ]);
    }

    /**
     * leave($request, $bookingId)
     * หน้าชำระเงินส่งมาตอนปิด/ออกจากหน้า (navigator.sendBeacon ตอน pagehide): ลดเวลาล็อกเหลือ 10 วินาที
     * ถ้าเป็นการรีเฟรช หน้าที่โหลดใหม่จะต่อล็อกเอง ถ้าออกไปจริงล็อกจะหลุดแล้ว scheduler ยกเลิกการจอง
     * กดชำระเงินแล้ว (มี attempt รอผล) ไม่ลดเวลา
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param int $bookingId รหัสการจอง
     * @return \Illuminate\Http\Response 204
     */
    public function leave(Request $request, int $bookingId): \Illuminate\Http\Response
    {
        $booking = $this->findOwnBooking($request, $bookingId);

        $this->claimHoldsWhileUnpaid($booking, now()->addSeconds(Booking::LEAVE_HOLD_SECONDS));

        return response()->noContent();
    }

    /**
     * keepPresenceHold($booking)
     * ยังอยู่หน้าชำระเงิน: ถือล็อกที่นั่งจนหมดเวลาการจอง (กดชำระเงินแล้วไม่ต้องต่อ เพราะล็อกยาวจนหมดเวลาการจองอยู่แล้ว)
     *
     * @param Booking $booking การจองที่รอชำระเงิน
     * @return bool false ถ้าล็อกหลุดและที่นั่ง/บัตรถูกคนอื่นจองต่อแล้ว
     */
    private function keepPresenceHold(Booking $booking): bool
    {
        return $this->claimHoldsWhileUnpaid($booking, $booking->presenceHoldUntil());
    }

    /**
     * claimHoldsWhileUnpaid($booking, $until)
     * ตั้งเวลาล็อกที่นั่งเป็น $until เฉพาะการจองที่ยังรอชำระและยังไม่ได้กดชำระเงิน โดยล็อกแถวการจองก่อนตรวจ
     * กันการลดเวลาล็อกของคนที่เพิ่งกดชำระเงิน และกันการถือล็อกค้างหลังชำระเงินสำเร็จแล้ว
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param CarbonInterface $until เวลาที่ถือล็อกถึง
     * @return bool false ถ้าล็อกหลุดและที่นั่ง/บัตรถูกคนอื่นจองต่อแล้ว
     */
    private function claimHoldsWhileUnpaid(Booking $booking, CarbonInterface $until): bool
    {
        return DB::transaction(function () use ($booking, $until) {
            $locked = Booking::whereKey($booking->b_id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Booking::STATUS_PENDING_PAYMENT || $locked->hasPendingPaymentAttempt()) {
                return true;
            }

            return $locked->claimHolds($until);
        }, Booking::TRANSACTION_ATTEMPTS);
    }

    /**
     * calculateProtectionFee($booking, $protection)
     * คำนวณค่าประกัน = 5% ของราคาบัตรรวม ต่อประกัน 1 ตัวเลือกที่เลือก (เลือกทั้งสองอย่างจะคิดสองเท่า)
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param array $protection array ของ show/travel
     * @return float ค่าประกันรวม
     */
    private function calculateProtectionFee(Booking $booking, array $protection): float
    {
        $perOption = round((float) $booking->total_amount * self::PROTECTION_RATE, 2);

        return $perOption * count($protection);
    }

    /**
     * calculateAmount($booking, $protection)
     * คำนวณยอดที่ต้องชำระ = ราคาบัตร + ค่าธรรมเนียมบริการ + ค่าประกัน (ถ้าเลือก)
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param array $protection array ของ show/travel
     * @return float ยอดที่ต้องชำระ
     */
    private function calculateAmount(Booking $booking, array $protection): float
    {
        return (float) $booking->total_amount + self::SERVICE_FEE + $this->calculateProtectionFee($booking, $protection);
    }

    /**
     * findOwnBooking($request, $bookingId)
     * ดึงการจองที่เป็นของผู้ใช้ที่ล็อกอินอยู่ (ไม่ใช่ของตัวเองตอบ 404)
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param int $bookingId รหัสการจอง
     * @return Booking ค่าที่ส่งกลับตามที่อธิบายข้างต้น
     */
    private function findOwnBooking(Request $request, int $bookingId): Booking
    {
        return Booking::whereKey($bookingId)
            ->where('b_user_id', $request->user()->u_id)
            ->firstOrFail();
    }

    /**
     * expireBooking($booking)
     * ยกเลิกการจองที่หมดเวลา และปลดล็อกที่นั่งกลับเป็น AVAILABLE
     *
     * @param Booking $booking ข้อมูลการจอง
     * @return void ไม่มีค่าส่งกลับ
     */
    private function expireBooking(Booking $booking): void
    {
        $booking->releaseSeats();
    }
}
