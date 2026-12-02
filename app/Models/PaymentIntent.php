<?php

/**
 * PaymentIntent
 * เจตนาชำระเงินของการจอง 1 รายการ (ตาราง payment_intent) คงที่ตลอดแม้ผู้ใช้จะลองชำระใหม่หลายครั้ง
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 02/12/2569
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentIntent extends Model
{
    protected $table = 'payment_intent';
    protected $primaryKey = 'pi_id';
    public $incrementing = true;
    protected $keyType = 'int';

    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';

    // Status Enumerations (payment_intent.status)
    public const STATUS_REQUIRES_PAYMENT_METHOD = 'REQUIRES_PAYMENT_METHOD';
    public const STATUS_PROCESSING              = 'PROCESSING';
    public const STATUS_SUCCEEDED               = 'SUCCEEDED';
    public const STATUS_CANCELLED               = 'CANCELLED';

    protected $fillable = [
        'pi_booking_id',
        'amount',
        'currency',
        'status',
        'order_code',
        'provider_payment_intent_id',
        'metadata',
        'succeeded_attempt_id',
    ];

    protected $casts = [
        'amount'     => 'decimal:2',
        'metadata'   => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * booking()
     * ความสัมพันธ์กับการจองของเจตนาชำระเงินนี้
     *
     * @return BelongsTo Booking
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'pi_booking_id', 'b_id');
    }

    /**
     * attempts()
     * ความสัมพันธ์กับความพยายามชำระเงินทั้งหมด (เรียงตามครั้งที่)
     *
     * @return HasMany PaymentAttempt
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class, 'pa_payment_intent_id', 'pi_id')->orderBy('attempt_number');
    }

    /**
     * succeededAttempt()
     * ความสัมพันธ์กับความพยายามที่ชำระสำเร็จ
     *
     * @return BelongsTo PaymentAttempt
     */
    public function succeededAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class, 'succeeded_attempt_id', 'pa_id');
    }
}
