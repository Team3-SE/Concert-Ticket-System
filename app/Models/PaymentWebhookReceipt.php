<?php

/**
 * PaymentWebhookReceipt
 * ใบรับ webhook จาก payment gateway (ตาราง payment_webhook_receipt) ใช้กัน event ซ้ำก่อนประมวลผลทางธุรกิจ
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 02/12/2569
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentWebhookReceipt extends Model
{
    protected $table = 'payment_webhook_receipt';
    protected $primaryKey = 'pwr_id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'event_id',
        'event_type',
        'pwr_attempt_id',
        'provider_transaction_id',
        'received_at',
        'processed_at',
    ];

    protected $casts = [
        'received_at'  => 'datetime',
        'processed_at' => 'datetime',
    ];

    /**
     * attempt()
     * ความสัมพันธ์กับความพยายามชำระเงินที่ event นี้อ้างถึง
     *
     * @return BelongsTo PaymentAttempt
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class, 'pwr_attempt_id', 'pa_id');
    }
}
