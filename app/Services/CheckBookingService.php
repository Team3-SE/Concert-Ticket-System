<?php

/**
 * CheckBookingService
 * ค้นหา กรอง และจัดรูปแบบข้อมูลการจองสำหรับหน้าตรวจสอบของ Admin
 * Author: 67160434 จิตฏิยากร โสภา
 * Created: 08/12/2569
 * Updated: 08/12/2569 67160434 จิตฏิยากร โสภา
 */

namespace App\Services;

use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class CheckBookingService
{
    private const BOOKINGS_PER_PAGE = 10;

    private const STATUS_PAID = 'paid';
    private const STATUS_PENDING = 'pending';
    private const STATUS_FAILED = 'failed';
    private const STATUS_EXPIRED = 'expired';
    private const PAYMENT_INTENT_STATUS_FAILED = 'FAILED';
    private const METHOD_CREDIT_CARD = 'CREDIT_CARD';
    private const CARD_LAST_FOUR_LENGTH = 4;
    private const BUDDHIST_YEAR_OFFSET = 543;
    private const INTEGER_DECIMAL_PLACES = 0;
    private const FRACTIONAL_DECIMAL_PLACES = 2;

    private const STATUS_LABELS = [
        self::STATUS_PAID => 'ชำระแล้ว',
        self::STATUS_PENDING => 'รอชำระเงิน',
        self::STATUS_FAILED => 'ล้มเหลว',
        self::STATUS_EXPIRED => 'หมดอายุ',
    ];

    private const THAI_MONTHS = [
        1 => 'ม.ค.',
        2 => 'ก.พ.',
        3 => 'มี.ค.',
        4 => 'เม.ย.',
        5 => 'พ.ค.',
        6 => 'มิ.ย.',
        7 => 'ก.ค.',
        8 => 'ส.ค.',
        9 => 'ก.ย.',
        10 => 'ต.ค.',
        11 => 'พ.ย.',
        12 => 'ธ.ค.',
    ];

    /**
     * รายการสถานะที่รองรับโดยตัวกรอง
     *
     * @return array<string, string> ค่าและข้อความของสถานะ
     */
    public function statuses(): array
    {
        return [
            '' => 'สถานะทั้งหมด',
            self::STATUS_PAID => 'ชำระเงินแล้ว',
            self::STATUS_PENDING => 'รอชำระเงิน',
            self::STATUS_FAILED => 'ล้มเหลว',
            self::STATUS_EXPIRED => 'หมดอายุ',
        ];
    }

    /**
     * ค้นหาและแบ่งหน้าการจอง พร้อมจัดรูปแบบข้อมูลสำหรับตารางและ Modal
     *
     * @param array<string, mixed> $filters เงื่อนไขค้นหาและสถานะ
     * @return LengthAwarePaginator รายการจองในหน้าปัจจุบัน
     */
    public function getBookings(array $filters): LengthAwarePaginator
    {
        $bookings = Booking::query()
            ->with([
                'customer',
                'zone.concert.organization',
                'bookingSeats',
                'paymentIntent.attempts',
            ])
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $searchTerms = preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [$search];

                $query->where(function (Builder $searchQuery) use ($search, $searchTerms): void {
                    $searchQuery->where('booking_code', 'like', '%' . $search . '%')
                        ->orWhereHas('customer', function (Builder $customerQuery) use ($searchTerms): void {
                            foreach ($searchTerms as $searchTerm) {
                                $customerQuery->where(function (Builder $customerFields) use ($searchTerm): void {
                                    $customerFields->where('first_name', 'like', '%' . $searchTerm . '%')
                                        ->orWhere('last_name', 'like', '%' . $searchTerm . '%')
                                        ->orWhere('email', 'like', '%' . $searchTerm . '%')
                                        ->orWhere('phone', 'like', '%' . $searchTerm . '%');
                                });
                            }
                        })
                        ->orWhereHas('zone.concert', function (Builder $concertQuery) use ($search): void {
                            $concertQuery->where('name', 'like', '%' . $search . '%')
                                ->orWhereHas('organization', function (Builder $organizationQuery) use ($search): void {
                                    $organizationQuery->where('name', 'like', '%' . $search . '%');
                                });
                        });
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $this->applyStatusFilter($query, $status))
            ->orderByDesc('booking_date')
            ->orderByDesc('b_id')
            ->paginate(self::BOOKINGS_PER_PAGE)
            ->withQueryString();

        $bookings->getCollection()->transform(fn (Booking $booking): array => $this->presentBooking($booking));

        return $bookings;
    }

    /**
     * กรองการจองด้วยสถานะที่คำนวณจาก booking, payment intent และ attempt ล่าสุด
     *
     * @param Builder $query คำค้นหาการจอง
     * @param string $status สถานะที่เลือก
     * @return Builder คำค้นหาหลังกรองสถานะ
     */
    private function applyStatusFilter(Builder $query, string $status): Builder
    {
        $now = now();

        return match ($status) {
            self::STATUS_PAID => $this->wherePaid($query),
            self::STATUS_FAILED => $this->whereFailed($this->whereNotPaid($query)),
            self::STATUS_EXPIRED => $this->whereNotFailed($this->whereNotPaid($query))
                ->whereNotNull('expiry_time')
                ->where('expiry_time', '<=', $now),
            self::STATUS_PENDING => $this->whereNotFailed($this->whereNotPaid($query))
                ->where(function (Builder $expiryQuery) use ($now): void {
                    $expiryQuery->whereNull('expiry_time')->orWhere('expiry_time', '>', $now);
                }),
            default => $query,
        };
    }

    /**
     * เลือกการจองที่สำเร็จแล้ว โดยไม่คำนึงถึงสถานะเวลา
     *
     * @param Builder $query คำค้นหาการจอง
     * @return Builder คำค้นหาที่ชำระเงินสำเร็จ
     */
    private function wherePaid(Builder $query): Builder
    {
        return $query->where(function (Builder $paidQuery): void {
            $paidQuery->where('status', Booking::STATUS_CONFIRMED)
                ->orWhereHas('paymentIntent', fn (Builder $intentQuery): Builder => $intentQuery->where('status', PaymentIntent::STATUS_SUCCEEDED))
                ->orWhere(fn (Builder $attemptQuery): Builder => $this->whereLatestAttemptHasStatus($attemptQuery, PaymentAttempt::STATUS_COMPLETED));
        });
    }

    /**
     * ตัดรายการที่เข้าเงื่อนไขชำระเงินสำเร็จออก
     *
     * @param Builder $query คำค้นหาการจอง
     * @return Builder คำค้นหาที่ไม่มีรายการชำระเงินสำเร็จ
     */
    private function whereNotPaid(Builder $query): Builder
    {
        return $query->where('status', '!=', Booking::STATUS_CONFIRMED)
            ->whereDoesntHave('paymentIntent', fn (Builder $intentQuery): Builder => $intentQuery->where('status', PaymentIntent::STATUS_SUCCEEDED))
            ->where(fn (Builder $attemptQuery): Builder => $this->whereLatestAttemptHasNoneOfStatuses(
                $attemptQuery,
                [PaymentAttempt::STATUS_COMPLETED]
            ));
    }

    /**
     * เลือกการจองที่ PaymentIntent หรือล่าสุด PaymentAttempt ล้มเหลว
     *
     * @param Builder $query คำค้นหาการจอง
     * @return Builder คำค้นหาที่มีสถานะล้มเหลว
     */
    private function whereFailed(Builder $query): Builder
    {
        return $query->where(function (Builder $failedQuery): void {
            $failedQuery->whereHas('paymentIntent', fn (Builder $intentQuery): Builder => $intentQuery->where('status', self::PAYMENT_INTENT_STATUS_FAILED))
                ->orWhere(fn (Builder $attemptQuery): Builder => $this->whereLatestAttemptHasStatus($attemptQuery, PaymentAttempt::STATUS_FAILED));
        });
    }

    /**
     * ตัดรายการที่มีสถานะล้มเหลวออก
     *
     * @param Builder $query คำค้นหาการจอง
     * @return Builder คำค้นหาที่ไม่มีสถานะล้มเหลว
     */
    private function whereNotFailed(Builder $query): Builder
    {
        return $query->whereDoesntHave('paymentIntent', fn (Builder $intentQuery): Builder => $intentQuery->where('status', self::PAYMENT_INTENT_STATUS_FAILED))
            ->where(fn (Builder $attemptQuery): Builder => $this->whereLatestAttemptHasNoneOfStatuses(
                $attemptQuery,
                [PaymentAttempt::STATUS_FAILED]
            ));
    }

    /**
     * เลือกการจองที่ attempt ล่าสุดมีสถานะตามที่กำหนด
     *
     * @param Builder $query คำค้นหาการจอง
     * @param string $status สถานะของ attempt
     * @return Builder คำค้นหาที่มี attempt ล่าสุดตรงสถานะ
     */
    private function whereLatestAttemptHasStatus(Builder $query, string $status): Builder
    {
        return $query->whereHas('paymentAttempts', function (Builder $attemptQuery) use ($status): void {
            $attemptQuery->where('payment_attempt.status', $status)
                ->whereNotExists(function (QueryBuilder $newerAttemptQuery): void {
                    $newerAttemptQuery->select('newer_attempt.pa_id')
                        ->from('payment_attempt as newer_attempt')
                        ->whereColumn('newer_attempt.pa_payment_intent_id', 'payment_attempt.pa_payment_intent_id')
                        ->whereColumn('newer_attempt.attempt_number', '>', 'payment_attempt.attempt_number');
                });
        });
    }

    /**
     * เลือกการจองที่ attempt ล่าสุดไม่มีสถานะใดในรายการ
     *
     * @param Builder $query คำค้นหาการจอง
     * @param array<int, string> $statuses สถานะที่ต้องยกเว้น
     * @return Builder คำค้นหาที่ไม่มี attempt ล่าสุดในสถานะที่ยกเว้น
     */
    private function whereLatestAttemptHasNoneOfStatuses(Builder $query, array $statuses): Builder
    {
        foreach ($statuses as $status) {
            $query->whereDoesntHave('paymentAttempts', function (Builder $attemptQuery) use ($status): void {
                $attemptQuery->where('payment_attempt.status', $status)
                    ->whereNotExists(function (QueryBuilder $newerAttemptQuery): void {
                        $newerAttemptQuery->select('newer_attempt.pa_id')
                            ->from('payment_attempt as newer_attempt')
                            ->whereColumn('newer_attempt.pa_payment_intent_id', 'payment_attempt.pa_payment_intent_id')
                            ->whereColumn('newer_attempt.attempt_number', '>', 'payment_attempt.attempt_number');
                    });
            });
        }

        return $query;
    }

    /**
     * สร้างข้อมูลที่แสดงในตารางและ Modal ของการจอง
     *
     * @param Booking $booking ข้อมูลการจองพร้อมความสัมพันธ์
     * @return array<string, mixed> ข้อมูลที่จัดรูปแบบแล้ว
     */
    private function presentBooking(Booking $booking): array
    {
        $intent = $booking->paymentIntent;
        $latestAttempt = $intent?->attempts->last();
        $status = $this->bookingStatus($booking, $latestAttempt);
        $concert = $booking->zone?->concert;
        $customer = $booking->customer;
        $seats = $booking->bookingSeats
            ->pluck('seat_label_snapshot')
            ->filter()
            ->implode(', ');
        $zoneName = $booking->zone_name_snapshot ?: $booking->zone?->name;
        $seatDescription = $booking->isStanding()
            ? (int) $booking->standing_quantity . ' ใบ (' . ($zoneName ?: 'โซนยืน') . ')'
            : ($seats !== '' ? $seats . ' (' . ($zoneName ?: '—') . ')' : ($zoneName ?: '—'));
        $amount = (float) ($intent?->amount ?? $latestAttempt?->amount ?? $booking->total_amount);
        $currency = (string) ($intent?->currency ?? $latestAttempt?->currency ?? 'THB');

        return [
            'id' => (int) $booking->getKey(),
            'code' => (string) $booking->booking_code,
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status],
            'customer_name' => trim((string) $customer?->first_name . ' ' . (string) $customer?->last_name) ?: (string) ($customer?->username ?: $customer?->email ?: '—'),
            'customer_email' => (string) ($customer?->email ?: '—'),
            'customer_phone' => (string) ($customer?->phone ?: '—'),
            'organizer_name' => (string) ($concert?->organization?->name ?: '—'),
            'concert_name' => (string) ($concert?->name ?: '—'),
            'seat_description' => $seatDescription !== '' ? $seatDescription : '—',
            'amount' => number_format(
                $amount,
                $amount === (float) (int) $amount ? self::INTEGER_DECIMAL_PLACES : self::FRACTIONAL_DECIMAL_PLACES
            ) . ' ' . $currency,
            'payment_method' => $this->paymentMethodLabel($latestAttempt),
            'booking_date' => $this->formatThaiDateTime($booking->booking_date),
            'audit_note' => $this->auditNote($status),
        ];
    }

    /**
     * คำนวณสถานะที่แสดงจากสถานะการจองและข้อมูลชำระเงิน
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param PaymentAttempt|null $latestAttempt ความพยายามชำระเงินล่าสุด
     * @return string สถานะภายในที่ใช้กับหน้า
     */
    private function bookingStatus(Booking $booking, ?PaymentAttempt $latestAttempt): string
    {
        if ($this->isPaid($booking, $latestAttempt)) {
            return self::STATUS_PAID;
        }

        if ($this->hasFailedPayment($booking, $latestAttempt)) {
            return self::STATUS_FAILED;
        }

        return $booking->expiry_time !== null && $booking->expiry_time->lessThanOrEqualTo(now())
            ? self::STATUS_EXPIRED
            : self::STATUS_PENDING;
    }

    /**
     * ตรวจว่าการจองมีผลการชำระเงินสำเร็จหรือไม่
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param PaymentAttempt|null $latestAttempt ความพยายามชำระเงินล่าสุด
     * @return bool true เมื่อมีการชำระเงินสำเร็จ
     */
    private function isPaid(Booking $booking, ?PaymentAttempt $latestAttempt): bool
    {
        return $booking->status === Booking::STATUS_CONFIRMED
            || $booking->paymentIntent?->status === PaymentIntent::STATUS_SUCCEEDED
            || $latestAttempt?->status === PaymentAttempt::STATUS_COMPLETED;
    }

    /**
     * ตรวจว่ามีสถานะการชำระเงินล้มเหลวใน PaymentIntent หรือล่าสุด PaymentAttempt หรือไม่
     *
     * @param Booking $booking ข้อมูลการจอง
     * @param PaymentAttempt|null $latestAttempt ความพยายามชำระเงินล่าสุด
     * @return bool true เมื่อมีการชำระเงินล้มเหลว
     */
    private function hasFailedPayment(Booking $booking, ?PaymentAttempt $latestAttempt): bool
    {
        return $booking->paymentIntent?->status === self::PAYMENT_INTENT_STATUS_FAILED
            || $latestAttempt?->status === PaymentAttempt::STATUS_FAILED;
    }

    /**
     * แสดงช่องทางชำระเงินโดยอ่านเฉพาะข้อมูลบัตรที่อนุญาตให้แสดง
     *
     * @param PaymentAttempt|null $attempt ความพยายามชำระเงินล่าสุด
     * @return string ช่องทางชำระเงินที่ปลอดภัยสำหรับแสดงผล
     */
    private function paymentMethodLabel(?PaymentAttempt $attempt): string
    {
        if ($attempt === null) {
            return '—';
        }

        if ($attempt->method !== self::METHOD_CREDIT_CARD) {
            return 'พร้อมเพย์';
        }

        $snapshot = $attempt->gateway_snapshot ?? [];
        $cardDetails = data_get($snapshot, 'card', data_get($snapshot, 'gateway.card', []));
        $cardDetails = is_array($cardDetails) ? $cardDetails : [];
        $brand = trim((string) ($cardDetails['brand'] ?? ''));
        $lastFour = preg_replace('/\D/', '', (string) ($cardDetails['last4'] ?? $cardDetails['last_four'] ?? ''));

        if (strlen((string) $lastFour) !== self::CARD_LAST_FOUR_LENGTH) {
            return 'บัตรเครดิต';
        }

        return 'บัตรเครดิต (' . ($brand !== '' ? $brand . ' ' : '') . $lastFour . ')';
    }

    /**
     * แปลงวันที่เป็นรูปแบบวัน เดือนย่อไทย ปีพุทธศักราช และเวลา
     *
     * @param CarbonInterface|null $date วันเวลาที่ต้องการแสดง
     * @return string วันเวลาที่จัดรูปแบบแล้ว
     */
    private function formatThaiDateTime(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '—';
        }

        return $date->day . ' ' . self::THAI_MONTHS[$date->month] . ' ' . ($date->year + self::BUDDHIST_YEAR_OFFSET) . ' ' . $date->format('H:i');
    }

    /**
     * เลือกหมายเหตุ Audit Log สำรองจากสถานะการชำระเงิน
     *
     * @param string $status สถานะที่คำนวณแล้ว
     * @return string หมายเหตุที่ใช้แสดง
     */
    private function auditNote(string $status): string
    {
        return match ($status) {
            self::STATUS_PAID => 'ชำระเงินสำเร็จ',
            self::STATUS_FAILED => 'ชำระเงินไม่สำเร็จ',
            self::STATUS_EXPIRED => 'หมดอายุชำระเงิน',
            default => 'รอชำระเงิน',
        };
    }
}
