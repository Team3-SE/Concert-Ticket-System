<?php

/**
 * Booking
 * การจองบัตรคอนเสิร์ต (ตาราง booking)
 * Author :
 * Created :
 * Updated : 30/11/2569 67160292 ธีรเมธ พลสาย
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย (ใช้ payment_intent / payment_attempt)
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา (เพิ่ม paymentStatus() และ scope wherePaymentStatus)
 */

/*
 * schema 3.4.2: 1 การจอง = 1 โซน (b_zone_id) เก็บ snapshot ชื่อโซน/ราคาไว้ที่ booking
 * โซนที่นั่งเก็บที่นั่งใน booking_seat, โซนยืนเก็บจำนวนใน standing_quantity และนับใน zone_inventory
 */

namespace App\Models;

use App\Services\SeatLockService;
use App\Services\SeatRealtime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\DB;

class Booking extends Model
{
    public const SEAT_LOCK_MINUTES = 10;

    /* ลำดับสูงสุดของเลขคำสั่งซื้อต่อคอนเสิร์ต (6 หลัก) */
    private const MAX_ORDER_SEQUENCE = 999999;

    /* การจองที่มีรายการชำระเงินรอยืนยันอยู่ จะรอเพิ่มอีกกี่นาทีหลังหมดเวลา ก่อนปล่อยที่นั่ง (กันกรณีจ่ายเงินตอนใกล้หมดเวลา) */
    public const PAYMENT_GRACE_MINUTES = 2;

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
        $pattern = '/^' . preg_quote($prefix, '/') . '([0-9]{6})$/';

        $codes = static::query()->where('order_code_reserved', 'like', $prefix . '%')->pluck('order_code_reserved')
            ->merge(CustomerOrder::query()->where('order_code', 'like', $prefix . '%')->pluck('order_code'));

        $lastSequence = 0;
        foreach ($codes as $code) {
            if (preg_match($pattern, (string) $code, $matches)) {
                $lastSequence = max($lastSequence, (int) $matches[1]);
            }
        }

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
     * ยืนยันการจองหลังชำระเงินสำเร็จ: สถานะ CONFIRMED, ที่นั่งเป็น sold, ปิดล็อกที่นั่ง (sold_at), โซนยืนย้ายจำนวนจาก held ไป sold
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function confirmBooking(): void
    {
        DB::transaction(function () {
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

        return match ($paymentStatus) {
            self::PAYMENT_PAID    => $query->where("{$table}.status", self::STATUS_CONFIRMED),
            self::PAYMENT_PENDING => $query->where("{$table}.status", self::STATUS_PENDING_PAYMENT)
                ->where(fn (Builder $q) => $q->whereNull("{$table}.expiry_time")->orWhere("{$table}.expiry_time", '>', $now)),
            self::PAYMENT_EXPIRED => $query->where("{$table}.status", '!=', self::STATUS_CONFIRMED)
                ->whereNotNull("{$table}.expiry_time")->where("{$table}.expiry_time", '<=', $now),
            self::PAYMENT_FAILED  => $query->whereNotIn("{$table}.status", [self::STATUS_CONFIRMED, self::STATUS_PENDING_PAYMENT])
                ->where(fn (Builder $q) => $q->whereNull("{$table}.expiry_time")->orWhere("{$table}.expiry_time", '>', $now)),
            default               => $query,
        };
    }

    /**
     * releaseSeats()
     * ยกเลิกการจองที่หมดเวลา/ถูกยกเลิก: ปลดล็อกที่นั่งกลับเป็น available, ปิดล็อกที่นั่ง (released_at),
     * คืนจำนวนบัตรยืนใน zone_inventory (held) และตั้งการจองเป็น CANCELLED
     * ทำเฉพาะการจองที่ยังรอชำระเงิน (ล็อกแถวก่อนตรวจ กันการปล่อยซ้ำตอน scheduler กับผู้ใช้กดพร้อมกัน)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function releaseSeats(): void
    {
        DB::transaction(function () {
            $current = static::query()->whereKey($this->getKey())->lockForUpdate()->first();
            if ($current === null || $current->status !== self::STATUS_PENDING_PAYMENT) {
                return;
            }

            foreach ($this->bookingSeats()->with('seat')->get() as $bookingSeat) {
                if ($bookingSeat->seat?->seat_booking_status === Seat::STATUS_LOCKED) {
                    $bookingSeat->seat->unlockSeat();
                }
            }

            $this->seatLockLogs()->active()->update(['released_at' => now()]);

            if ($this->isStanding()) {
                ZoneInventory::lockForZone((int) $this->b_zone_id)->release((int) $this->standing_quantity);
            }

            // ความพยายามชำระเงินที่ยังรอยืนยันของการจองนี้ ถือว่าหมดอายุ และเจตนาชำระเงินถูกยกเลิก
            PaymentAttempt::whereIn('pa_payment_intent_id', PaymentIntent::where('pi_booking_id', $this->b_id)->select('pi_id'))
                ->where('status', PaymentAttempt::STATUS_PENDING)
                ->update(['status' => PaymentAttempt::STATUS_EXPIRED]);
            PaymentIntent::where('pi_booking_id', $this->b_id)
                ->whereIn('status', [PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, PaymentIntent::STATUS_PROCESSING])
                ->update(['status' => PaymentIntent::STATUS_CANCELLED]);
            $this->cancelBooking();
        });

        $this->releaseRedisSeatLocks();
    }

    /**
     * releaseRedisSeatLocks()
     * ปล่อยการล็อกที่นั่งใน Redis ของการจองนี้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function releaseRedisSeatLocks(): void
    {
        if (! $this->booking_code) {
            return;
        }

        $seatIds = $this->bookingSeats()->pluck('bs_seat_id')->all();
        app(SeatLockService::class)->releaseSeats($seatIds, $this->booking_code);
    }

    /**
     * releaseExpired($concertId)
     * ปล่อยที่นั่งของทุกการจองที่รอชำระเงินและเลยเวลา (10 นาที) แล้ว
     * การจองที่มีรายการชำระเงินรอยืนยันอยู่ที่ gateway (attempt PENDING ที่มี provider_transaction_id) จะรอเพิ่มอีก PAYMENT_GRACE_MINUTES นาที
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
            ->where(function ($q) {
                $q->whereDoesntHave('paymentAttempts', fn ($p) => $p->where('payment_attempt.status', PaymentAttempt::STATUS_PENDING)->whereNotNull('payment_attempt.provider_transaction_id'))
                    ->orWhere('expiry_time', '<=', now()->subMinutes(self::PAYMENT_GRACE_MINUTES));
            })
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
