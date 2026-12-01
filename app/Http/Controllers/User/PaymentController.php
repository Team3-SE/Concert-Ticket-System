<?php

/**
 * PaymentController
 * จัดการการชำระเงิน: หน้าชำระเงิน ตรวจ rate limit สร้าง/ยืนยันการชำระเงิน และสร้างคำสั่งซื้อ
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 04/09/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\CustomerOrder;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Services\PublicCodeGenerator;
use App\Services\PaymockService;
use App\Services\ZoneAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    /* ค่าธรรมเนียมบริการต่อคำสั่งซื้อ (บาท) */
    private const SERVICE_FEE = 30;

    /* ค่าประกันต่อ 1 ตัวเลือก = 5% ของราคาบัตรรวม (เลือกได้ทั้งสองอย่าง คิดค่าประกันแยกกันแล้วรวมกัน) */
    private const PROTECTION_RATE = 0.05;

    /* ตัวเลือกประกันที่รับได้ (ไม่เลือกเลยก็ได้) */
    private const PROTECTION_OPTIONS = ['show', 'travel'];

    private const ORDER_CODE_PATTERN = '/^ORD-[A-Z][0-9]{6}-[0-9]{6}$/';

    /* แปลงช่องทางชำระเงินจากหน้าเว็บเป็นค่าที่เก็บใน payment_attempt.method */
    private const METHOD_MAP = ['promptpay' => 'PROMPTPAY', 'credit' => 'CREDIT_CARD'];

    /**
     * index(request)
     * แสดงหน้าชำระเงิน ถ้ามี booking_id จะใช้ข้อมูลการจองจริง (ที่นั่ง ยอดเงิน เวลาที่เหลือ ผู้ซื้อ)
     * param : request (booking_id หรือ concert_id)
     * return : View booking.payment หรือ Redirect เมื่อการจองหมดเวลา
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

            if ($booking->status === Booking::STATUS_EXPIRED) {
                return redirect('/booking?concert_id=' . $booking->concertId())
                    ->with('error', 'หมดเวลาชำระเงิน กรุณาเลือกที่นั่งใหม่');
            }
            if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
                return redirect()->route('tickets.index');
            }
            if ($booking->checkExpiry()) {
                $this->expireBooking($booking);
                return redirect('/booking?concert_id=' . $booking->concertId())
                    ->with('error', 'หมดเวลาชำระเงิน กรุณาเลือกที่นั่งใหม่');
            }

            $concert = $booking->concert;
            $user = $request->user();
            $seats = $booking->bookingSeats;
            $pendingIntent = PaymentIntent::where('pi_booking_id', $booking->b_id)->first();
            $pendingAttempt = $pendingIntent?->attempts()->where('status', PaymentAttempt::STATUS_PENDING)->latest('pa_id')->first();

            // schema 3.4.2: 1 การจอง = 1 โซน ชื่อโซนและราคาต่อใบเก็บไว้ที่ booking
            $checkout = [
                'bookingId'     => $booking->b_id,
                'bookingStatus' => $booking->status,
                'statusSequence' => app(ZoneAvailabilityService::class)->currentBookingSequence((int) $booking->b_id),
                'zoneName'      => (string) $booking->zone_name_snapshot,
                // โซนยืนไม่มีเลขที่นั่ง แสดงเป็น "บัตรยืน"
                'seatNo'        => $seats->isNotEmpty() ? $seats->pluck('seat_label_snapshot')->filter()->join(', ') : 'บัตรยืน',
                'quantity'      => $booking->isStanding() ? (int) $booking->standing_quantity : $seats->count(),
                'ticketPrice'   => (float) $booking->zone_price_snapshot,
                'subtotal'      => (float) $booking->total_amount,
                'serviceFee'    => self::SERVICE_FEE,
                'protectionRate' => self::PROTECTION_RATE,
                'secondsLeft'   => max(0, (int) now()->diffInSeconds($booking->expiry_time, false)),
                'serverTime'    => now()->toIso8601String(),
                'orderCode'     => $pendingIntent?->order_code,
                'paymentId'     => $pendingAttempt?->pa_id,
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
     * store(request)
     * สร้างรายการชำระเงินของการจอง และออกหมายเลขคำสั่งซื้อไว้แสดงในหน้าต่าง QR
     * (ถ้ามีรายการชำระเงินที่รออยู่แล้ว จะใช้รายการเดิม หมายเลขคำสั่งซื้อจึงไม่เปลี่ยน)
     * param : request (booking_id, method, protection = array ของ show/travel จะว่างก็ได้)
     * return : JsonResponse { payment_id, order_code, amount }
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
        [$intent, $attempt] = $this->prepareIntentAttempt($booking, $method, $amount, $protection, $request);

        // เชื่อม PayMock: สร้างรายการที่ gateway (ได้ QR / ลิงก์กรอกบัตร) ถ้าไม่ได้ตั้งค่า PAYMOCK_URL จะใช้การจำลองแบบเดิม
        $gateway = null;
        $paymock = app(PaymockService::class);
        if ($paymock->enabled()) {
            try {
                $gateway = $this->ensureGatewayPayment($paymock, $attempt, $intent, $booking);
            } catch (\Throwable $e) {
                report($e);
                return response()->json(['message' => 'ระบบชำระเงินไม่พร้อมใช้งานชั่วคราว กรุณาลองใหม่อีกครั้ง'], 502);
            }
        }

        return response()->json([
            'payment_id' => $attempt->pa_id,
            'payment_intent_id' => $intent->pi_id,
            'order_code' => $intent->order_code,
            'amount'     => (float) $attempt->amount,
            'gateway'    => $gateway,         // null = ไม่ใช้ gateway | { method, qrcode_url, checkout_url }
        ]);
    }

    /**
     * ensureGatewayPayment(paymock, payment, booking)
     * ให้ payment มีรายการที่ PayMock ตรงกับช่องทางและยอดปัจจุบัน (ใช้รายการเดิมถ้ายังตรง ไม่ตรงก็ยกเลิกแล้วสร้างใหม่)
     * param : paymock, payment (PENDING), booking
     * return : array { method, qr_image, qrcode_url, checkout_url, bank_simulator_url }
     */
    private function ensureGatewayPayment(PaymockService $paymock, PaymentAttempt $attempt, PaymentIntent $intent, Booking $booking): array
    {
        $attempt->refresh();
        $gateway = $attempt->gateway_snapshot ?? [];
        if (! $attempt->provider_transaction_id) {
            $created = $paymock->createPayment($attempt, $intent, $booking);
            $gateway = $created + ['method' => $attempt->method, 'amount' => (float) $attempt->amount];
            $attempt->update(['provider_transaction_id' => $created['id'], 'gateway_snapshot' => $gateway]);
        }

        return [
            'method'       => $attempt->method,
            'qr_image'     => $attempt->method === 'PROMPTPAY' ? $paymock->fetchQrImage($attempt->provider_transaction_id) : null,
            'qrcode_url'   => $paymock->publicUrl($gateway['qrcode_url'] ?? null),   // สำรอง: ให้เบราว์เซอร์โหลดจาก PayMock ตรง
            'checkout_url' => $paymock->publicUrl($gateway['checkout_url'] ?? null),
            // ลิงก์จำลองหน้าแอปธนาคาร (เฉพาะเครื่อง dev ใช้แทนการสแกน QR จริง)
            'bank_simulator_url' => app()->environment('local') ? $paymock->publicUrl($gateway['bank_simulator_url'] ?? null) : null,
        ];
    }

    /**
     * Reuse a pending attempt only for the same payment request. A new card
     * entry after a failure gets a new immutable attempt and idempotency key.
     */
    private function prepareIntentAttempt(Booking $booking, string $method, float $amount, array $protection, ?Request $request, bool $forceNew = false): array
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $method, $amount, $protection, $request, $forceNew) {
            $lockedBooking = Booking::whereKey($booking->b_id)->lockForUpdate()->firstOrFail();
            $intent = PaymentIntent::where('pi_booking_id', $lockedBooking->b_id)->lockForUpdate()->first();

            if (! $intent) {
                $concert = Concert::whereKey($lockedBooking->concertId())->lockForUpdate()->firstOrFail();
                $orderCode = $lockedBooking->order_code_reserved;
                if (! $orderCode || ! preg_match(self::ORDER_CODE_PATTERN, $orderCode)) {
                    $orderCode = $this->generateOrderCode($concert);
                    $lockedBooking->update(['order_code_reserved' => $orderCode]);
                }

                $intent = PaymentIntent::create([
                    'pi_booking_id' => $lockedBooking->b_id,
                    'amount' => $amount,
                    'currency' => 'THB',
                    'status' => PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
                    'order_code' => $orderCode,
                    'metadata' => [],
                ]);
            }

            $metadata = array_merge($intent->metadata ?? [], [
                'protection' => $protection,
                'serviceFee' => self::SERVICE_FEE,
                'protectionFee' => $this->calculateProtectionFee($lockedBooking, $protection),
                'ipAddress' => $request?->ip(),
                'deviceFingerprint' => $request?->header('X-Device-Fingerprint'),
            ]);
            $intent->update(['amount' => $amount, 'metadata' => $metadata]);

            $latest = $intent->attempts()->lockForUpdate()->latest('attempt_number')->first();
            if (! $forceNew && $latest && $latest->isPending()
                && $latest->method === $method && abs((float) $latest->amount - $amount) < 0.01) {
                return [$intent, $latest];
            }

            if ($latest?->isPending()) {
                if ($latest->provider_transaction_id) {
                    app(PaymockService::class)->cancelPayment($latest->provider_transaction_id);
                }
                $latest->update(['status' => PaymentAttempt::STATUS_FAILED, 'failure_code' => 'superseded']);
            }

            $attempt = PaymentAttempt::create([
                'pa_payment_intent_id' => $intent->pi_id,
                'attempt_number' => ((int) ($latest?->attempt_number ?? 0)) + 1,
                'method' => $method,
                'amount' => $amount,
                'currency' => 'THB',
                'status' => PaymentAttempt::STATUS_PENDING,
                'provider' => 'paymock',
                'idempotency_key' => 'pi_' . $intent->pi_id . '_attempt_' . (((int) ($latest?->attempt_number ?? 0)) + 1) . '_' . Str::lower((string) Str::ulid()),
            ]);
            $intent->update(['status' => PaymentIntent::STATUS_PROCESSING]);

            return [$intent, $attempt];
        });
    }

    /**
     * mockComplete(request, paymentId)
     * จำลองว่าธนาคารยืนยันการชำระเงินสำเร็จ (ใช้ได้เฉพาะเครื่อง dev ที่ APP_ENV=local แทน webhook ของ payment provider)
     * param : request, paymentId
     * return : JsonResponse { order_code, redirect }
     */
    public function mockComplete(Request $request, int $paymentId): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);

        $attempt = PaymentAttempt::with('intent.booking')->findOrFail($paymentId);
        $intent = $attempt->intent;
        $booking = $intent?->booking;
        abort_unless((int) $booking?->b_user_id === (int) $request->user()->u_id, 403);

        if (! $attempt->isPending()) {
            return response()->json(['message' => 'รายการนี้ไม่ได้อยู่ในสถานะรอชำระ'], 409);
        }

        $attempt->update(['status' => PaymentAttempt::STATUS_COMPLETED, 'paid_at' => now()]);
        $intent->update([
            'status' => PaymentIntent::STATUS_SUCCEEDED,
            'succeeded_attempt_id' => $attempt->pa_id,
        ]);
        $order = $this->completePaymentIntent($intent, $attempt);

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
        $intent = PaymentIntent::where('pi_booking_id', $booking->b_id)->first();
        $attempt = $intent?->attempts()->latest('pa_id')->first();

        if ($attempt && $attempt->isPending() && $attempt->provider_transaction_id && app(PaymockService::class)->enabled()) {
            app(PaymockService::class)->syncPayment($attempt, 'return');
            $booking->refresh();
            $intent->refresh();
            $attempt->refresh();
        }

        if ($booking->status === Booking::STATUS_CONFIRMED) {
            return redirect()->route('tickets.index');
        }

        if ($booking->status === Booking::STATUS_EXPIRED) {
            return redirect('/booking?concert_id=' . $booking->concertId())
                ->with('error', 'หมดเวลาชำระเงิน กรุณาเลือกที่นั่งใหม่');
        }

        if ($booking->checkExpiry()) {
            $this->expireBooking($booking);

            return redirect('/booking?concert_id=' . $booking->concertId())
                ->with('error', 'หมดเวลาชำระเงิน กรุณาเลือกที่นั่งใหม่');
        }

        $message = in_array($attempt?->status, [PaymentAttempt::STATUS_FAILED, PaymentAttempt::STATUS_EXPIRED], true)
            ? 'การชำระเงินไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'
            : 'กำลังยืนยันผลการชำระเงิน กรุณาตรวจสอบสถานะอีกครั้ง';

        return redirect('/payment?booking_id=' . $booking->b_id)->with('error', $message);
    }

    /**
     * Trusted PayMock retry bridge. It creates a fresh Concert payment and
     * gateway payment, preserving the original failed attempt for auditing.
     */
    public function createGatewayCardRetry(int $attemptId, int $intentId, string $providerId, ?string $failureCode): array
    {
        $failedAttempt = PaymentAttempt::with('intent.booking')->findOrFail($attemptId);
        $intent = $failedAttempt->intent;
        $booking = $intent?->booking;

        if (! $booking
            || $intent->pi_id !== $intentId
            || $booking->status !== Booking::STATUS_PENDING_PAYMENT
            || $failedAttempt->method !== 'CREDIT_CARD'
            || $failedAttempt->provider_transaction_id !== $providerId) {
            throw new \RuntimeException('Card retry does not match the current booking payment.');
        }

        // The gateway already made this attempt terminal. Apply that result
        // synchronously so a following COMPLETED webhook belongs to the new
        // local payment attempt rather than the failed one.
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

        [, $retryAttempt] = $this->prepareIntentAttempt(
            $booking, 'CREDIT_CARD', (float) $intent->amount,
            $intent->metadata['protection'] ?? [], null, true
        );
        $gateway = $this->ensureGatewayPayment(app(PaymockService::class), $retryAttempt, $intent, $booking);

        if (empty($gateway['checkout_url'])) {
            throw new \RuntimeException('Card retry gateway checkout URL is unavailable.');
        }

        return [
            'payment_intent_id' => $intent->pi_id,
            'payment_attempt_id' => $retryAttempt->pa_id,
            'checkout_url' => $gateway['checkout_url'],
        ];
    }

    /** Complete a successful payment attempt once and create its order and tickets. */
    public function completePaymentIntent(PaymentIntent $intent, PaymentAttempt $attempt): CustomerOrder
    {
        $order = \Illuminate\Support\Facades\DB::transaction(function () use ($intent, $attempt) {
            $intent = PaymentIntent::lockForUpdate()->findOrFail($intent->pi_id);
            $attempt = PaymentAttempt::whereKey($attempt->pa_id)->lockForUpdate()->firstOrFail();
            if ((int) $attempt->pa_payment_intent_id !== (int) $intent->pi_id
                || $attempt->status !== PaymentAttempt::STATUS_COMPLETED) {
                abort(409, 'รายการชำระเงินไม่ตรงกับคำสั่งซื้อหรือยังไม่สำเร็จ');
            }

            $booking = Booking::with(['zone', 'concert.organization'])->findOrFail($intent->pi_booking_id);
            $existing = CustomerOrder::where('uo_booking_id', $booking->b_id)->first();
            if ($existing) {
                return $existing;
            }

            if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
                abort(409, 'การจองนี้หมดเวลาหรือถูกยกเลิกแล้ว');
            }

            $concert = $booking->concert;
            $customer = AppUser::find($booking->b_user_id);
            $booking->confirmBooking();

            $order = CustomerOrder::create([
                'uo_booking_id'              => $booking->b_id,
                'uo_payment_attempt_id'       => $attempt->pa_id,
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

            (new TicketController())->generateTickets($order->uo_id);
            app(ZoneAvailabilityService::class)->afterBookingTransition(
                (int) $booking->b_id,
                PaymentAttempt::STATUS_COMPLETED,
                (int) $order->quantity,
            );

            return $order;
        });

        Booking::find($order->uo_booking_id)?->releaseRedisSeatLocks();

        return $order;
    }

    /**
     * status(request, bookingId)
     * ตรวจสถานะการจองกับ server (หน้าชำระเงินเรียกตอนตัวนับเวลาถึง 0 ก่อนแจ้งว่าไม่สำเร็จ)
     * param : request, bookingId
     * return : JsonResponse { status, seconds_left }
     */
    public function status(Request $request, int $bookingId): JsonResponse
    {
        $booking = $this->findOwnBooking($request, $bookingId);
        $intent = PaymentIntent::where('pi_booking_id', $booking->b_id)->first();
        $attempt = $intent?->attempts()->latest('pa_id')->first();

        // webhook ยังไม่มา/หาย: ถาม PayMock ตรง ๆ แล้วปรับสถานะ (หน้าชำระเงินเรียกทุกไม่กี่วินาทีขณะเปิด QR)
        if ($attempt && $booking->status === Booking::STATUS_PENDING_PAYMENT
            && $attempt->isPending() && $attempt->provider_transaction_id) {
            app(PaymockService::class)->syncPayment($attempt, 'poll');
            $booking->refresh();
            $attempt->refresh();
        }

        if ($booking->checkExpiry()) {
            $this->expireBooking($booking);
            $booking->refresh();
            $attempt?->refresh();
        }

        return response()->json([
            'status'         => $booking->status,
            'payment_status' => $attempt?->status,
            'seconds_left'   => $booking->expiry_time ? max(0, (int) now()->diffInSeconds($booking->expiry_time, false)) : 0,
            'server_time'    => now()->toIso8601String(),
            'sequence'       => app(ZoneAvailabilityService::class)->currentBookingSequence((int) $booking->b_id),
        ]);
    }

    /**
     * cancel(request, bookingId)
     * ยกเลิกการจองที่ยังรอชำระเงิน (กดย้อนกลับจากหน้าชำระเงิน) แล้วปลดล็อกที่นั่งกลับเป็น AVAILABLE
     * ไม่ยกเลิกถ้าการจองไม่ได้อยู่ในสถานะรอชำระ หรือมีรายการชำระเงินที่รอยืนยันอยู่ (เปิด QR แล้ว)
     * param : request, bookingId
     * return : JsonResponse { cancelled }
     */
    public function cancel(Request $request, int $bookingId): JsonResponse
    {
        $booking = $this->findOwnBooking($request, $bookingId);

        if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
            return response()->json(['cancelled' => false, 'message' => 'การจองนี้ไม่ได้อยู่ในสถานะรอชำระเงิน'], 409);
        }

        if (PaymentIntent::where('pi_booking_id', $booking->b_id)
            ->whereHas('attempts', fn ($q) => $q->where('status', PaymentAttempt::STATUS_PENDING))
            ->exists()) {
            return response()->json(['cancelled' => false, 'message' => 'มีรายการชำระเงินที่รอยืนยันอยู่'], 409);
        }

        $booking->releaseSeats(Booking::STATUS_CANCELLED);

        return response()->json(['cancelled' => true]);
    }

    /**
     * calculateProtectionFee(booking, protection)
     * คำนวณค่าประกัน = 5% ของราคาบัตรรวม ต่อประกัน 1 ตัวเลือกที่เลือก (เลือกทั้งสองอย่างจะคิดสองเท่า)
     * param : booking, protection (array ของ show/travel)
     * return : float ค่าประกันรวม
     */
    private function calculateProtectionFee(Booking $booking, array $protection): float
    {
        $perOption = round((float) $booking->total_amount * self::PROTECTION_RATE, 2);

        return $perOption * count($protection);
    }

    /**
     * calculateAmount(booking, protection)
     * คำนวณยอดที่ต้องชำระ = ราคาบัตร + ค่าธรรมเนียมบริการ + ค่าประกัน (ถ้าเลือก)
     * param : booking, protection (array ของ show/travel)
     * return : float ยอดที่ต้องชำระ
     */
    private function calculateAmount(Booking $booking, array $protection): float
    {
        return (float) $booking->total_amount + self::SERVICE_FEE + $this->calculateProtectionFee($booking, $protection);
    }

    /**
     * generateOrderCode(concert)
     * สร้างหมายเลขคำสั่งซื้อ ORD-[รหัสคอนเสิร์ต 7 ตัว]-[ลำดับ 6 หลัก] เช่น ORD-C000024-000038 (Public Code Format Specification V2.0.0)
     * ลำดับนับต่อคอนเสิร์ต ไม่ผูกกับวันที่ รวมเลขที่อยู่ใน intents และ orders แล้วเพื่อป้องกันเลขซ้ำ
     * ต้องเรียกระหว่างที่ล็อกแถวคอนเสิร์ต (lockForUpdate ใน transaction) เพื่อให้ออกเลขแบบ atomic
     * param : concert
     * return : string หมายเลขคำสั่งซื้อ
     */
    private function generateOrderCode(Concert $concert): string
    {
        return app(PublicCodeGenerator::class)->next('ORD', $concert);
    }

    /**
     * findOwnBooking(request, bookingId)
     * ดึงการจองที่เป็นของผู้ใช้ที่ล็อกอินอยู่ (ไม่ใช่ของตัวเองตอบ 404)
     * param : request, bookingId
     * return : Booking
     */
    private function findOwnBooking(Request $request, int $bookingId): Booking
    {
        return Booking::whereKey($bookingId)
            ->where('b_user_id', $request->user()->u_id)
            ->firstOrFail();
    }

    /**
     * expireBooking(booking)
     * ยกเลิกการจองที่หมดเวลา และปลดล็อกที่นั่งกลับเป็น AVAILABLE
     * param : booking
     * return : void
     */
    private function expireBooking(Booking $booking): void
    {
        $booking->releaseSeats();
    }
}
