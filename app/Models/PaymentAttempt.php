<?php

/**
 * PaymentAttempt
 * ความพยายามชำระเงิน 1 ครั้งที่ gateway (ตาราง payment_attempt) เป็นหลักฐานที่แก้ไม่ได้: ลองใหม่ = สร้างแถวใหม่ + idempotency key ใหม่
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 02/12/2569
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class PaymentAttempt extends Model
{
    protected $table = 'payment_attempt';
    protected $primaryKey = 'pa_id';
    public $incrementing = true;
    protected $keyType = 'int';

    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';

    // Status Enumerations (payment_attempt.status)
    public const STATUS_PENDING   = 'PENDING';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_FAILED    = 'FAILED';
    public const STATUS_EXPIRED   = 'EXPIRED';

    // Provider ที่ใช้ในระบบนี้ (default ของ schema 3.6.0 คือ stripe จึงต้องระบุเสมอ)
    public const PROVIDER_PAYMOCK = 'paymock';

    protected $fillable = [
        'pa_payment_intent_id',
        'attempt_number',
        'method',
        'amount',
        'currency',
        'status',
        'provider',
        'provider_transaction_id',
        'idempotency_key',
        'failure_code',
        'gateway_snapshot',
        'expires_at',
        'paid_at',
    ];

    protected $casts = [
        'amount'           => 'decimal:2',
        'gateway_snapshot' => 'array',
        'expires_at'       => 'datetime',
        'paid_at'          => 'datetime',
        'created_at'       => 'datetime',
        'updated_at'       => 'datetime',
    ];

    /**
     * intent()
     * ความสัมพันธ์กับเจตนาชำระเงินที่ความพยายามนี้สังกัด
     *
     * @return BelongsTo PaymentIntent
     */
    public function intent(): BelongsTo
    {
        return $this->belongsTo(PaymentIntent::class, 'pa_payment_intent_id', 'pi_id');
    }

    /**
     * booking()
     * ความสัมพันธ์กับการจอง (attempt -> intent -> booking)
     *
     * @return HasOneThrough Booking
     */
    public function booking(): HasOneThrough
    {
        return $this->hasOneThrough(Booking::class, PaymentIntent::class, 'pi_id', 'b_id', 'pa_payment_intent_id', 'pi_booking_id');
    }

    /**
     * customerOrder()
     * ความสัมพันธ์กับคำสั่งซื้อที่เกิดจากความพยายามนี้ (มีเฉพาะครั้งที่สำเร็จ)
     *
     * @return HasOne CustomerOrder
     */
    public function customerOrder(): HasOne
    {
        return $this->hasOne(CustomerOrder::class, 'uo_payment_attempt_id', 'pa_id');
    }
}
