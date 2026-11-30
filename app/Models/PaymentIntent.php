<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The merchant's payment decision for one booking.  It owns the amount and
 * order details; individual provider interactions belong to PaymentAttempt.
 */
class PaymentIntent extends Model
{
    public const STATUS_REQUIRES_PAYMENT_METHOD = 'REQUIRES_PAYMENT_METHOD';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_SUCCEEDED = 'SUCCEEDED';
    public const STATUS_CANCELLED = 'CANCELLED';

    protected $table = 'payment_intent';
    protected $primaryKey = 'pi_id';
    public $timestamps = false;

    protected $fillable = [
        'pi_booking_id', 'amount', 'currency', 'status', 'order_code',
        'metadata', 'succeeded_attempt_id', 'created_at', 'updated_at',
    ];

    protected $casts = ['amount' => 'decimal:2', 'metadata' => 'array'];

    public function booking(): BelongsTo { return $this->belongsTo(Booking::class, 'pi_booking_id', 'b_id'); }
    public function attempts(): HasMany { return $this->hasMany(PaymentAttempt::class, 'pa_payment_intent_id', 'pi_id'); }
    public function latestAttempt(): HasOne { return $this->hasOne(PaymentAttempt::class, 'pa_payment_intent_id', 'pi_id')->latestOfMany(); }
}
