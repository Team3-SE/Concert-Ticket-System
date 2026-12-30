<?php

/**
 * Booking
 * การจองบัตรคอนเสิร์ต (ตาราง booking)
 * Author :
 * Created :
 * Updated : 31/12/2569 67160292 ธีรเมธ พลสาย
 */

/*
 * schema 3.4.2: 1 การจอง = 1 โซน (b_zone_id) เก็บ snapshot ชื่อโซน/ราคาไว้ที่ booking
 * โซนที่นั่งเก็บที่นั่งใน booking_seat, โซนยืนเก็บจำนวนใน standing_quantity และนับยอดขายใน zone_inventory
 * ระหว่างรอชำระเงิน ล็อกที่นั่ง/จำนวนบัตรยืนอยู่ใน Redis (SeatLockService) เจ้าของล็อกคือ booking_code
 */

namespace App\Models;

use App\Services\PaymockService;
use App\Services\SeatLockService;
use App\Services\SeatRealtime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class Booking extends Model
{
    public const SEAT_LOCK_MINUTES = 10;

    /* เวลาขั้นต่ำที่ต่อล็อกใน Redis ตอนยืนยันการชำระเงิน ให้บันทึกคำสั่งซื้อเสร็จก่อนล็อกหมด (วินาที) */
    private const CONFIRM_HOLD_SECONDS = 120;

    /* จำนวนครั้งที่ลองทำ transaction ของการจอง/ชำระเงินใหม่เมื่อเกิด deadlock */
    public const TRANSACTION_ATTEMPTS = 3;

    /* ล็อกที่นั่งถือไว้จนถึง expiry_time (10 นาที) ตั้งแต่กดจอง
       ปิดหน้าชำระเงินก่อนกดชำระเงิน = ลดเหลือ LEAVE_HOLD_SECONDS แล้ว scheduler ยกเลิกการจอง
       หน้าเว็บส่งสัญญาณปิดไม่ทัน (เน็ตหลุด เครื่องดับ) หรือกดชำระเงินแล้ว (มี payment attempt รอผล) = ล็อกอยู่จนครบ expiry_time */

    /* ออกจากหน้าชำระเงิน (หน้าเว็บส่งสัญญาณตอน pagehide): เหลือเวลาล็อกเท่านี้ เผื่อเป็นการรีเฟรชหน้า (วินาที) */
    public const LEAVE_HOLD_SECONDS = 10;

    /* ลำดับสูงสุดของเลขคำสั่งซื้อต่อคอนเสิร์ต (6 หลัก) */
    private const MAX_ORDER_SEQUENCE = 999999;

    // Status Enumerations (booking.status)
    public const STATUS_PENDING_PAYMENT = 'PENDING_PAYMENT';
    public const STATUS_CONFIRMED       = 'CONFIRMED';
    public const STATUS_CANCELLED       = 'CANCELLED';

    // สถานะการชำระเงินที่แสดงผล (คำนวณจาก status + expiry_time ดู paymentStatus())
    public const PAYMENT_PENDING = 'pending';
    public const PAYMENT_PAID    = 'paid';
    public const PAYMENT_FAILED  = 'failed';
    public const PAYMENT_EXPIRED = 'expired';

    public const PAYMENT_STATUS_LABELS = [
        self::PAYMENT_PENDING => 'รอชำระเงิน',
        self::PAYMENT_PAID    => 'ชำระเงินแล้ว',
        self::PAYMENT_FAILED  => 'ชำระเงินไม่สำเร็จ',
        self::PAYMENT_EXPIRED => 'หมดอายุ',
    ];

    protected $table = 'booking';

    protected $primaryKey = 'b_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'booking_code',
        'order_code_reserved',
        'b_user_id',
        'b_zone_id',
        'booking_date',
        'total_amount',
        'status',
        'expiry_time',
        'updated_at',
        'zone_price_snapshot',
        'zone_name_snapshot',
        'standing_quantity',
    ];

    protected $casts = [
        'booking_date'        => 'datetime',
        'expiry_time'         => 'datetime',
        'updated_at'          => 'datetime',
        'total_amount'        => 'decimal:2',
        'zone_price_snapshot' => 'decimal:2',
        'standing_quantity'   => 'integer',
    ];

    // ==========================================
    // Methods from Specification
    // ==========================================

    /**
     * isStanding()
     * ตรวจว่าเป็นการจองโซนยืน (มีจำนวนใน standing_quantity)
     *
     * @return bool true หรือ false ตามที่อธิบายข้างต้น
     */
    public function isStanding(): bool
    {
        return (int) $this->standing_quantity > 0;
    }

    /**
     * generateOrderCode($concert)
     * สร้างหมายเลขคำสั่งซื้อ ORD-[รหัสคอนเสิร์ต 7 ตัว]-[ลำดับ 6 หลัก] เช่น ORD-C000024-000038 เพื่อจองไว้ที่ booking.order_code_reserved (schema 3.5.1)
     * ลำดับนับต่อคอนเสิร์ต รวมเลขที่จองไว้ใน booking และเลขที่ออกเป็นคำสั่งซื้อแล้ว ต้องเรียกระหว่างที่ล็อกแถวคอนเสิร์ต (lockForUpdate ใน transaction)
     *
     * @param Concert $concert ข้อมูลคอนเสิร์ต
     * @return string หมายเลขคำสั่งซื้อ
     */
    public static function generateOrderCode(Concert $concert): string
    {
        $prefix = 'ORD-' . $concert->publicCode() . '-';
        $range = [$prefix . '000000', $prefix . self::MAX_ORDER_SEQUENCE];

        // อ่านเฉพาะเลขสูงสุดจาก UNIQUE index (ลำดับมี 6 หลักเท่ากันเสมอ) ต้องเห็นเลขที่คนอื่นเพิ่ง commit ระหว่างรอล็อกคอนเสิร์ต
        // จึงต้องใช้ isolation READ COMMITTED (config/database.php) และไม่ล็อกแถว booking ที่อ่าน
        // เพราะการจองนั้นอาจกำลังชำระเงินและรอล็อกคอนเสิร์ตอยู่ (deadlock)
        $lastReserved = static::query()
            ->whereBetween('order_code_reserved', $range)
            ->where('order_code_reserved', 'like', $prefix . '______')
            ->max('order_code_reserved');
        $lastOrder = CustomerOrder::query()
            ->whereBetween('order_code', $range)
            ->where('order_code', 'like', $prefix . '______')
            ->max('order_code');

        $lastSequence = max(
            $lastReserved === null ? 0 : (int) substr((string) $lastReserved, -6),
            $lastOrder === null ? 0 : (int) substr((string) $lastOrder, -6)
        );

        $next = $lastSequence + 1;
        if ($next > self::MAX_ORDER_SEQUENCE) {
            throw new \RuntimeException("Order sequence is exhausted for concert {$concert->publicCode()}.");
        }

        return $prefix . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    /**
     * ticketQuantity()
     * จำนวนบัตรในการจอง (โซนยืน = standing_quantity, โซนที่นั่ง = จำนวนที่นั่งใน booking_seat)
     *
     * @return int ค่าจำนวนตามที่อธิบายข้างต้น
     */
    public function ticketQuantity(): int
    {
        return $this->isStanding() ? (int) $this->standing_quantity : $this->bookingSeats()->count();
    }

    /**
     * concertId()
     * รหัสคอนเสิร์ตของการจอง (schema 3.4.2 ไม่มี concert_id ในตาราง booking จึงดูจากโซนที่จอง)
     *
     * @return int ค่าจำนวนตามที่อธิบายข้างต้น
     */
    public function concertId(): int
    {
        return (int) ($this->zone?->z_concert_id ?? 0);
    }

    /**
     * calculateTotal()
     * คำนวณยอดรวม = จำนวนบัตร x ราคาโซน ณ เวลาที่จอง (zone_price_snapshot)
     *
     * @return float ยอดรวม
     */
    public function calculateTotal(): float
    {
        return $this->ticketQuantity() * (float) $this->zone_price_snapshot;
    }

    /**
     * confirmBooking()
     * ยืนยันการจองหลังชำระเงินสำเร็จ: ตรวจว่ายังถือล็อกใน Redis อยู่ (claimHolds) แล้วตั้งสถานะ CONFIRMED,
     * ที่นั่งเป็น sold, ปิดประวัติล็อก (sold_at), โซนยืนเพิ่มยอด sold และปล่อยล็อกใน Redis หลัง commit
     *
     * @return void ไม่มีค่าส่งกลับ
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 409 เมื่อล็อกหมดเวลาและที่นั่ง/บัตรถูกคนอื่นจองไปแล้ว
     */
    public function confirmBooking(): void
    {
        DB::transaction(function () {
            if (! $this->claimHolds()) {
                abort(Response::HTTP_CONFLICT, 'ที่นั่งของการจองนี้หมดเวลาและถูกผู้อื่นจองไปแล้ว');
            }

            // ปล่อยล็อกใน Redis หลัง commit (ที่นั่งต้องเป็น SOLD ในฐานข้อมูลก่อน คนอื่นจึงจองซ้ำไม่ได้)
            // ลงทะเบียนก่อนการแจ้ง Real-time ด้านล่าง เพื่อให้จำนวนบัตรยืนคงเหลือที่ส่งออกไปไม่นับล็อกนี้ซ้ำ
            DB::afterCommit(fn () => $this->releaseHolds());

            $this->update(['status' => self::STATUS_CONFIRMED]);

            foreach ($this->bookingSeats()->with('seat')->get() as $bookingSeat) {
                $bookingSeat->seat?->confirmSeat();
            }

            $this->seatLockLogs()->active()->update(['sold_at' => now()]);

            if ($this->isStanding()) {
                ZoneInventory::lockForZone((int) $this->b_zone_id)->sell((int) $this->standing_quantity);
            }

            SeatRealtime::bookingChanged($this);
        });
    }

    /**
     * cancelBooking()
     * ยกเลิกการจอง (สถานะ CANCELLED)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function cancelBooking(): void
    {
        $this->update(['status' => self::STATUS_CANCELLED]);
        SeatRealtime::bookingChanged($this);
    }

    /**
     * checkExpiry()
     * ตรวจว่าการจองที่รอชำระเงินหมดเวลาแล้วหรือยัง
     *
     * @return bool true ถ้าหมดเวลาแล้ว
     */
    public function checkExpiry(): bool
    {
        return $this->status === self::STATUS_PENDING_PAYMENT
            && $this->expiry_time !== null
            && $this->expiry_time->isPast();
    }

    /**
     * paymentStatus()
     * สถานะการชำระเงินสำหรับแสดงผล: CONFIRMED = paid, PENDING_PAYMENT ที่ยังไม่หมดเวลา = pending,
     * หมดเวลาแล้ว (CANCELLED หรือ PENDING_PAYMENT ที่เลย expiry_time) = expired, CANCELLED ก่อนหมดเวลา = failed
     *
     * @return string ค่าใดค่าหนึ่งของ PAYMENT_* (pending / paid / failed / expired)
     */
    public function paymentStatus(): string
    {
        $isExpired = $this->expiry_time !== null && $this->expiry_time->isPast();

        return match ($this->status) {
            self::STATUS_CONFIRMED       => self::PAYMENT_PAID,
            self::STATUS_PENDING_PAYMENT => $isExpired ? self::PAYMENT_EXPIRED : self::PAYMENT_PENDING,
            default                      => $isExpired ? self::PAYMENT_EXPIRED : self::PAYMENT_FAILED,
        };
    }

    /**
     * paymentStatusLabel()
     * ข้อความภาษาไทยของ paymentStatus()
     *
     * @return string เช่น ชำระเงินแล้ว
     */
    public function paymentStatusLabel(): string
    {
        return self::PAYMENT_STATUS_LABELS[$this->paymentStatus()];
    }

    /**
     * scopeWherePaymentStatus($query, $paymentStatus)
     * กรองการจองตามสถานะการชำระเงินด้วยเงื่อนไขเดียวกับ paymentStatus() (ใช้ใน SQL ได้)
     *
     * @param Builder $query query ของ booking
     * @param string $paymentStatus pending / paid / failed / expired
     * @return Builder query ที่กรองแล้ว
     */
    public function scopeWherePaymentStatus(Builder $query, string $paymentStatus): Builder
    {
        $table = $this->getTable();
        $now = now();
        $notExpired = fn (Builder $subQuery) => $subQuery
            ->whereNull("{$table}.expiry_time")
            ->orWhere("{$table}.expiry_time", '>', $now);

        return match ($paymentStatus) {
            self::PAYMENT_PAID    => $query->where("{$table}.status", self::STATUS_CONFIRMED),
            self::PAYMENT_PENDING => $query->where("{$table}.status", self::STATUS_PENDING_PAYMENT)
                ->where($notExpired),
            self::PAYMENT_EXPIRED => $query->where("{$table}.status", '!=', self::STATUS_CONFIRMED)
                ->whereNotNull("{$table}.expiry_time")->where("{$table}.expiry_time", '<=', $now),
            self::PAYMENT_FAILED  => $query->whereNotIn("{$table}.status", [self::STATUS_CONFIRMED, self::STATUS_PENDING_PAYMENT])
                ->where($notExpired),
            default               => $query,
        };
    }

    /**
     * releaseSeats()
     * ยกเลิกการจองที่หมดเวลา/ถูกยกเลิก: คืนล็อกที่นั่ง/บัตรยืนใน Redis, ปิดประวัติล็อก (released_at),
     * แจ้งผังที่นั่งแบบ Real-time และตั้งการจองเป็น CANCELLED
     * ทำเฉพาะการจองที่ยังรอชำระเงิน (ล็อกแถวก่อนตรวจ กันการปล่อยซ้ำตอน scheduler กับผู้ใช้กดพร้อมกัน)
     *
     * @param bool $onlyIfAbandoned true = ปล่อยเฉพาะเมื่อยังเป็นการจองที่ถูกทิ้ง (ตรวจซ้ำหลังล็อกแถว เพราะผู้ใช้อาจกดชำระเงินพอดี)
     * @param bool $onlyIfUnpaid true = ไม่ปล่อยถ้ามีรายการชำระเงินที่รอผลอยู่ (ตรวจหลังล็อกแถวเช่นกัน)
     * @return void ไม่มีค่าส่งกลับ
     */
    public function releaseSeats(bool $onlyIfAbandoned = false, bool $onlyIfUnpaid = false): void
    {
        DB::transaction(function () use ($onlyIfAbandoned, $onlyIfUnpaid) {
            $current = static::query()->whereKey($this->getKey())->lockForUpdate()->first();
            if ($current === null || $current->status !== self::STATUS_PENDING_PAYMENT) {
                return;
            }
            if ($onlyIfAbandoned && ! $current->isAbandoned()) {
                return;
            }
            if ($onlyIfUnpaid && $current->hasPendingPaymentAttempt()) {
                return;
            }

            // คืนล็อกใน Redis หลัง commit และก่อนส่ง Real-time (callback หลัง commit ทำงานตามลำดับที่ลงทะเบียน)
            DB::afterCommit(fn () => $this->releaseHolds());

            foreach ($this->bookingSeats()->with('seat')->get() as $bookingSeat) {
                $seat = $bookingSeat->seat;
                if ($seat === null) {
                    continue;
                }

                // การจองที่สร้างก่อนย้ายไป Redis อาจยังมี LOCKED ในตาราง seat: ปลดกลับเป็น AVAILABLE ด้วย
                if ($seat->seat_booking_status === Seat::STATUS_LOCKED) {
                    $seat->unlockSeat();
                } else {
                    SeatRealtime::seatChanged($seat);
                }
            }

            $this->seatLockLogs()->active()->update(['released_at' => now()]);

            if ($this->isStanding()) {
                SeatRealtime::zoneChanged((int) $this->b_zone_id);
            }

            // ความพยายามชำระเงินที่ยังรอยืนยันของการจองนี้ ถือว่าหมดอายุ และเจตนาชำระเงินถูกยกเลิก
            $pendingAttempts = PaymentAttempt::whereIn('pa_payment_intent_id', PaymentIntent::where('pi_booking_id', $this->b_id)->select('pi_id'))
                ->where('status', PaymentAttempt::STATUS_PENDING);
            $providerIds = (clone $pendingAttempts)->whereNotNull('provider_transaction_id')->pluck('provider_transaction_id')->all();
            // ปิด QR / หน้ากรอกบัตรที่ gateway หลัง commit ไม่ให้จ่ายเงินให้การจองที่ถูกยกเลิกแล้วได้
            DB::afterCommit(fn () => app(PaymockService::class)->cancelReleasedPayments($providerIds));
            $pendingAttempts->update(['status' => PaymentAttempt::STATUS_EXPIRED]);
            PaymentIntent::where('pi_booking_id', $this->b_id)
                ->whereIn('status', [PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, PaymentIntent::STATUS_PROCESSING])
                ->update(['status' => PaymentIntent::STATUS_CANCELLED]);
            $this->cancelBooking();
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * lockForAttempt($attempt)
     * ล็อกแถวการจองของ attempt นี้ ต้องเรียกก่อนล็อกแถว payment_attempt เสมอ (ลำดับเดียวกับ releaseSeats: booking -> payment_attempt)
     * กัน deadlock และกันการจองถูกยกเลิกแทรกระหว่างยืนยันการชำระเงิน ต้องเรียกภายใน DB::transaction
     *
     * @param PaymentAttempt $attempt ความพยายามชำระเงิน
     * @return self|null การจองที่ล็อกแล้ว (null ถ้าไม่พบ)
     */
    public static function lockForAttempt(PaymentAttempt $attempt): ?self
    {
        $bookingId = PaymentIntent::query()->whereKey($attempt->pa_payment_intent_id)->value('pi_booking_id');

        return $bookingId === null ? null : static::query()->whereKey($bookingId)->lockForUpdate()->first();
    }

    /**
     * claimHolds($until)
     * ตรวจว่าการจองนี้ยังถือล็อกใน Redis อยู่ และตั้งเวลาล็อกเป็น $until
     * ล็อกหมดเวลาไปแล้วแต่ยังไม่มีใครจองต่อ = ได้ล็อกกลับคืน, คนอื่นถืออยู่หรือบัตรยืนไม่พอแล้ว = false
     * ต้องเรียกภายใน DB::transaction (โซนยืนล็อกแถว zone_inventory ระหว่างอ่านยอดขาย)
     *
     * @param CarbonInterface|null $until เวลาที่ถือล็อกถึง (null = ตอนยืนยันการชำระเงิน: จนถึง expiry_time หรืออย่างน้อย 2 นาที)
     * @return bool true ถ้ายังถือล็อกครบ
     */
    public function claimHolds(?CarbonInterface $until = null): bool
    {
        if (! $this->booking_code) {
            return false;
        }

        $locks = app(SeatLockService::class);
        if ($until === null) {
            $until = now()->addSeconds(self::CONFIRM_HOLD_SECONDS);
            if ($this->expiry_time !== null && $this->expiry_time->gt($until)) {
                $until = $this->expiry_time;
            }
        }

        if ($this->isStanding()) {
            $zone = $this->zone;
            if ($zone === null) {
                return false;
            }

            $limit = ZoneInventory::lockForZone((int) $this->b_zone_id)->available((int) $zone->capacity);

            return $locks->acquireStanding((int) $this->b_zone_id, $this->booking_code, (int) $this->standing_quantity, $until, $limit);
        }

        $seatIds = $this->bookingSeats()->pluck('bs_seat_id')->all();

        if (! $locks->acquireSeats((int) $this->b_zone_id, $seatIds, $this->booking_code, $until)) {
            return false;
        }

        // ล็อกว่างไม่ได้แปลว่าที่นั่งว่าง: ระหว่างที่ล็อกหลุด ที่นั่งอาจถูกขายไปแล้ว (เช่น ผู้จัดออกตั๋วใหม่ย้ายมาที่นั่งนี้)
        $isTaken = Seat::query()
            ->whereIn('s_id', $seatIds)
            ->whereNotIn('seat_booking_status', [Seat::STATUS_AVAILABLE, Seat::STATUS_LOCKED])
            ->exists();
        if ($isTaken) {
            $this->releaseHolds();

            return false;
        }

        return true;
    }

    /**
     * releaseHolds()
     * ปล่อยล็อกใน Redis ของการจองนี้ (ที่นั่ง หรือจำนวนบัตรยืน) ปล่อยไม่ได้ก็ไม่เป็นไร ล็อกจะหมดอายุเองตามเวลา
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function releaseHolds(): void
    {
        if (! $this->booking_code) {
            return;
        }

        try {
            $locks = app(SeatLockService::class);

            if ($this->isStanding()) {
                $locks->releaseStanding((int) $this->b_zone_id, $this->booking_code);

                return;
            }

            $seatIds = $this->bookingSeats()->pluck('bs_seat_id')->all();
            $locks->releaseSeats((int) $this->b_zone_id, $seatIds, $this->booking_code);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * presenceHoldUntil()
     * เวลาที่ล็อกถือต่อได้เมื่ออยู่หน้าชำระเงิน = จนถึงเวลาหมดอายุของการจอง (10 นาที)
     *
     * @return CarbonInterface เวลาที่ถือล็อกถึง
     */
    public function presenceHoldUntil(): CarbonInterface
    {
        return $this->expiry_time ?? now()->addMinutes(self::SEAT_LOCK_MINUTES);
    }

    /**
     * hasPendingPaymentAttempt()
     * มีรายการชำระเงินที่รอผลอยู่หรือไม่ (กดชำระเงินแล้ว เช่น เปิด QR หรือไปหน้ากรอกบัตร)
     *
     * @return bool true ถ้ามี attempt สถานะ PENDING
     */
    public function hasPendingPaymentAttempt(): bool
    {
        return PaymentAttempt::query()
            ->whereIn('pa_payment_intent_id', PaymentIntent::where('pi_booking_id', $this->b_id)->select('pi_id'))
            ->where('status', PaymentAttempt::STATUS_PENDING)
            ->exists();
    }

    /**
     * isHoldActive()
     * การจองนี้ยังถือล็อกใน Redis อยู่หรือไม่ (Redis ใช้ไม่ได้จะโยน error ออกไป ผู้เรียกต้องไม่ถือว่าล็อกหลุด)
     *
     * @return bool true ถ้ายังถือล็อกครบ
     */
    public function isHoldActive(): bool
    {
        if (! $this->booking_code) {
            return false;
        }

        $locks = app(SeatLockService::class);

        if ($this->isStanding()) {
            return $locks->isHoldingStanding((int) $this->b_zone_id, $this->booking_code);
        }

        return $locks->isHoldingSeats((int) $this->b_zone_id, $this->bookingSeats()->pluck('bs_seat_id')->all(), $this->booking_code);
    }

    /**
     * isAbandoned()
     * การจองที่ถูกทิ้ง = ยังไม่ได้กดชำระเงิน และล็อกใน Redis หลุดแล้ว (ปิดหน้าชำระเงินเกิน 10 วินาที)
     *
     * @return bool true ถ้าถูกทิ้ง
     */
    public function isAbandoned(): bool
    {
        return ! $this->hasPendingPaymentAttempt() && ! $this->isHoldActive();
    }

    /**
     * releaseAbandoned($concertId)
     * ยกเลิกการจองที่ยังไม่ครบ 10 นาที แต่ผู้ใช้ออกจากหน้าชำระเงินแล้ว (ล็อกหลุด และยังไม่ได้กดชำระเงิน)
     * scheduler เรียกทุก 5 วินาที ถ้า Redis ใช้ไม่ได้จะหยุดรอบนี้ (ไม่ยกเลิกเพราะอ่านสถานะล็อกไม่ได้)
     *
     * @param int|null $concertId ไม่ระบุ = ทุกคอนเสิร์ต
     * @return int จำนวนการจองที่ถูกปล่อย
     */
    public static function releaseAbandoned(?int $concertId = null): int
    {
        $payingBookingIds = PaymentIntent::query()
            ->select('pi_booking_id')
            ->whereIn('pi_id', PaymentAttempt::query()->select('pa_payment_intent_id')->where('status', PaymentAttempt::STATUS_PENDING));

        $candidates = static::query()
            ->where('status', self::STATUS_PENDING_PAYMENT)
            ->where('expiry_time', '>', now())
            ->whereNotIn('b_id', $payingBookingIds)
            ->when($concertId, fn ($q) => $q->whereHas('zone', fn ($z) => $z->where('z_concert_id', $concertId)))
            ->get();

        $released = 0;

        foreach ($candidates as $booking) {
            try {
                if ($booking->isHoldActive()) {
                    continue;
                }

                $booking->releaseSeats(true);
                $released++;
            } catch (Throwable $exception) {
                report($exception);

                return $released;
            }
        }

        return $released;
    }

    /**
     * releaseUnpaidByUser($userId, $zoneIds)
     * ผู้ใช้กลับมาหน้าเลือกที่นั่ง = ไม่ได้อยู่หน้าชำระเงินแล้ว: ยกเลิกการจองของคนนี้ในโซนที่ระบุที่ยังไม่ได้กดชำระเงิน
     * ที่นั่งกลับเป็นว่างทันที เลือกที่นั่งเดิมซ้ำได้ (การจองที่กดชำระเงินแล้วและรอผลอยู่จะไม่ถูกยกเลิก)
     *
     * @param int $userId รหัสผู้ใช้
     * @param array $zoneIds รหัสโซนของคอนเสิร์ต
     * @return int จำนวนการจองที่ถูกยกเลิก
     */
    public static function releaseUnpaidByUser(int $userId, array $zoneIds): int
    {
        if ($zoneIds === []) {
            return 0;
        }

        $bookings = static::query()
            ->where('b_user_id', $userId)
            ->where('status', self::STATUS_PENDING_PAYMENT)
            ->whereIn('b_zone_id', $zoneIds)
            ->get();

        $released = 0;

        foreach ($bookings as $booking) {
            if ($booking->hasPendingPaymentAttempt()) {
                continue;
            }

            $booking->releaseSeats(onlyIfUnpaid: true);
            $released++;
        }

        return $released;
    }

    /**
     * releaseExpired($concertId)
     * ปล่อยที่นั่งของทุกการจองที่รอชำระเงินและเลยเวลา (10 นาที) แล้วทันที โดยไม่มีช่วงผ่อนปรน
     *
     * @param int|null $concertId ไม่ระบุ = ทุกคอนเสิร์ต
     * @return int จำนวนการจองที่ถูกปล่อย
     */
    public static function releaseExpired(?int $concertId = null): int
    {
        $expired = static::query()
            ->where('status', self::STATUS_PENDING_PAYMENT)
            ->whereNotNull('expiry_time')
            ->where('expiry_time', '<=', now())
            ->when($concertId, fn ($q) => $q->whereHas('zone', fn ($z) => $z->where('z_concert_id', $concertId)))
            ->get();

        foreach ($expired as $booking) {
            $booking->releaseSeats();
        }

        return $expired->count();
    }

    // ==========================================
    // Relationships
    // ==========================================

    /**
     * customer()
     * ความสัมพันธ์กับผู้ใช้ที่จอง
     *
     * @return BelongsTo AppUser
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(AppUser::class, 'b_user_id', 'u_id');
    }

    /**
     * zone()
     * ความสัมพันธ์กับโซนที่จอง
     *
     * @return BelongsTo Zone
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'b_zone_id', 'z_id');
    }

    /**
     * concert()
     * ความสัมพันธ์กับคอนเสิร์ตที่จอง (booking -> zone -> concert)
     *
     * @return HasOneThrough Concert
     */
    public function concert(): HasOneThrough
    {
        return $this->hasOneThrough(Concert::class, Zone::class, 'z_id', 'c_id', 'b_zone_id', 'z_concert_id');
    }

    /**
     * bookingSeats()
     * ความสัมพันธ์กับที่นั่งในการจองนี้ (เฉพาะโซนที่นั่ง)
     *
     * @return HasMany BookingSeat
     */
    public function bookingSeats(): HasMany
    {
        return $this->hasMany(BookingSeat::class, 'bs_booking_id', 'b_id');
    }

    /**
     * paymentIntent()
     * ความสัมพันธ์กับเจตนาชำระเงินของการจองนี้ (1 การจอง = 1 เจตนา)
     *
     * @return HasOne PaymentIntent
     */
    public function paymentIntent(): HasOne
    {
        return $this->hasOne(PaymentIntent::class, 'pi_booking_id', 'b_id');
    }

    /**
     * paymentAttempts()
     * ความสัมพันธ์กับความพยายามชำระเงินทั้งหมดของการจองนี้ (booking -> payment_intent -> payment_attempt)
     *
     * @return HasManyThrough PaymentAttempt
     */
    public function paymentAttempts(): HasManyThrough
    {
        return $this->hasManyThrough(PaymentAttempt::class, PaymentIntent::class, 'pi_booking_id', 'pa_payment_intent_id', 'b_id', 'pi_id');
    }

    /**
     * tickets()
     * ความสัมพันธ์กับตั๋วของการจอง (schema 3.5.1 ตั๋วผูกกับ booking)
     *
     * @return HasMany Ticket
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 't_booking_id', 'b_id');
    }

    /**
     * customerOrder()
     * ความสัมพันธ์กับคำสั่งซื้อของการจองนี้
     *
     * @return HasOne CustomerOrder
     */
    public function customerOrder(): HasOne
    {
        return $this->hasOne(CustomerOrder::class, 'uo_booking_id', 'b_id');
    }

    /**
     * seatLockLogs()
     * ความสัมพันธ์กับประวัติการล็อกที่นั่งของการจองนี้
     *
     * @return HasMany SeatLockLog
     */
    public function seatLockLogs(): HasMany
    {
        return $this->hasMany(SeatLockLog::class, 'sll_booking_id', 'b_id');
    }

    /**
     * systemAnomalies()
     * ความสัมพันธ์กับความผิดปกติที่เกี่ยวกับการจองนี้
     *
     * @return HasMany SystemAnomaly
     */
    public function systemAnomalies(): HasMany
    {
        return $this->hasMany(SystemAnomaly::class, 'sa_booking_id', 'b_id');
    }
}
