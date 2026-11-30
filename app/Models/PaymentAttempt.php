<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One immutable charge attempt at a payment provider. */
class PaymentAttempt extends Model
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_FAILED = 'FAILED';
    public const STATUS_EXPIRED = 'EXPIRED';

    protected $table = 'payment_attempt';
    protected $primaryKey = 'pa_id';
    public $timestamps = false;

    protected $fillable = [
        'pa_payment_intent_id', 'attempt_number', 'method', 'amount', 'currency',
        'status', 'provider', 'provider_transaction_id', 'idempotency_key',
        'failure_code', 'gateway_snapshot', 'expires_at', 'paid_at',
        'created_at', 'updated_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2', 'gateway_snapshot' => 'array',
        'expires_at' => 'datetime', 'paid_at' => 'datetime',
    ];

    public function intent(): BelongsTo { return $this->belongsTo(PaymentIntent::class, 'pa_payment_intent_id', 'pi_id'); }
    public function isPending(): bool { return $this->status === self::STATUS_PENDING; }
}
