<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Concert;
use App\Models\CustomerOrder;
use App\Models\PaymentIntent;
use App\Models\SystemAnomaly;
use App\Models\Ticket;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

class PublicCodeGenerator
{
    private const TYPES = ['ORD', 'TKT', 'BKK', 'ERR'];
    private const MAX_SEQUENCE = 999999;

    public function next(string $type, Concert $concert): string
    {
        return $this->reserve($type, $concert, 1)[0];
    }

    /**
     * Reserve consecutive codes while holding the concert row lock.
     *
     * @return list<string>
     */
    public function reserve(string $type, Concert $concert, int $count): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unsupported public code type [{$type}].");
        }
        if ($count < 1) {
            throw new InvalidArgumentException('At least one public code must be reserved.');
        }
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Public codes must be generated inside the transaction that creates their records.');
        }

        $lockedConcert = Concert::query()
            ->whereKey($concert->getKey())
            ->lockForUpdate()
            ->firstOrFail();
        $prefix = $type . '-' . $lockedConcert->publicCode() . '-';
        $pattern = '/^' . preg_quote($prefix, '/') . '([0-9]{6})$/';
        $lastSequence = 0;

        foreach ($this->issuedCodes($type, $prefix) as $code) {
            if (preg_match($pattern, (string) $code, $matches)) {
                $lastSequence = max($lastSequence, (int) $matches[1]);
            }
        }
        $lastSequence = max($lastSequence, $this->issuedRecordCount($type, (int) $lockedConcert->c_id));

        $lastReserved = $lastSequence + $count;
        if ($lastReserved > self::MAX_SEQUENCE) {
            throw new RuntimeException("Public code sequence is exhausted for {$type} {$lockedConcert->publicCode()}.");
        }

        $codes = [];
        for ($sequence = $lastSequence + 1; $sequence <= $lastReserved; $sequence++) {
            $codes[] = $prefix . str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
        }

        return $codes;
    }

    private function issuedCodes(string $type, string $prefix): Collection
    {
        $pattern = $prefix . '%';

        return match ($type) {
            'ORD' => Booking::query()->where('order_code_reserved', 'like', $pattern)->pluck('order_code_reserved')
                ->merge(PaymentIntent::query()->where('order_code', 'like', $pattern)->pluck('order_code'))
                ->merge(CustomerOrder::query()->where('order_code', 'like', $pattern)->pluck('order_code')),
            'TKT' => Ticket::query()->where('ticket_code', 'like', $pattern)->pluck('ticket_code'),
            'BKK' => Booking::query()->where('booking_code', 'like', $pattern)->pluck('booking_code'),
            'ERR' => SystemAnomaly::query()->where('anomaly_code', 'like', $pattern)->pluck('anomaly_code'),
        };
    }

    private function issuedRecordCount(string $type, int $concertId): int
    {
        return match ($type) {
            'ORD', 'BKK' => DB::table('booking')
                ->join('zone', 'zone.z_id', '=', 'booking.b_zone_id')
                ->where('zone.z_concert_id', $concertId)
                ->count(),
            'TKT' => DB::table('ticket')
                ->join('zone', 'zone.z_id', '=', 'ticket.t_zone_id')
                ->where('zone.z_concert_id', $concertId)
                ->count(),
            'ERR' => DB::table('system_anomaly')
                ->join('booking', 'booking.b_id', '=', 'system_anomaly.sa_booking_id')
                ->join('zone', 'zone.z_id', '=', 'booking.b_zone_id')
                ->where('zone.z_concert_id', $concertId)
                ->count(),
        };
    }
}
