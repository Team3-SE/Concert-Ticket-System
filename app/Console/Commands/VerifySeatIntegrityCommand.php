<?php

/**
 * VerifySeatIntegrityCommand
 * คำสั่ง Artisan แบบอ่านอย่างเดียว (read-only) ตรวจความถูกต้องของที่นั่งและการจองหลังรัน k6
 * ห้าม INSERT, UPDATE, DELETE หรือเรียกงานที่เปลี่ยนสถานะ (เช่น releaseExpired, releaseAbandoned, Cache::remember/forget)
 */

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Concert;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\Zone;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Throwable;

class VerifySeatIntegrityCommand extends Command
{
    private const REDIS_KEY_PREFIX = 'concert:hold:';

    protected $signature = 'perf:verify-seats
        {concert_id : รหัสคอนเสิร์ต (concert.c_id)}
        {start : เวลาเริ่มรอบทดสอบ (เช่น "2026-12-25 10:00:00")}
        {end : เวลาจบรอบทดสอบ (เช่น "2026-12-25 10:30:00")}
        {--grace-seconds=60 : เวลาเผื่อรอบ scheduler หลัง expiry_time (วินาที)}
        {--base-url= : URL ของแอปสำหรับเทียบ API GET /concerts/{id}/seat-status (ไม่บังคับ)}
        {--cache-wait=6 : วินาทีที่รอก่อนเรียก API seat-status เพื่อให้ cache 5 วินาทีหมดอายุ}
        {--report-dir=reports : โฟลเดอร์บันทึกไฟล์รายงาน}
        {--label= : ป้ายกำกับรอบตรวจ เช่น PERF-004_run1_after_hold}
        {--skip-redis : ข้ามการตรวจข้อมูลล็อกใน Redis}
        {--skip-api : ข้ามการเรียก API seat-status แม้จะระบุ --base-url}';

    protected $description = 'ตรวจความถูกต้องของที่นั่งและการจองหลังรันทดสอบ k6 (อ่านอย่างเดียว)';

    public function handle(): int
    {
        $concertIdRaw = (string) $this->argument('concert_id');
        if (! ctype_digit($concertIdRaw) || (int) $concertIdRaw < 1) {
            $this->error('concert_id ต้องเป็นจำนวนเต็มบวก');

            return self::INVALID;
        }
        $concertId = (int) $concertIdRaw;

        $timezone = (string) config('app.timezone', 'Asia/Bangkok');
        try {
            $windowStart = Carbon::parse((string) $this->argument('start'), $timezone);
            $windowEnd = Carbon::parse((string) $this->argument('end'), $timezone);
        } catch (Throwable $e) {
            $this->error('รูปแบบเวลา start/end ไม่ถูกต้อง: ' . $e->getMessage());

            return self::INVALID;
        }

        if ($windowStart->gt($windowEnd)) {
            $this->error('เวลา start ต้องไม่มากกว่าเวลา end');

            return self::INVALID;
        }

        $graceSeconds = max(0, (int) $this->option('grace-seconds'));
        $now = now($timezone);
        $graceCutoff = $now->copy()->subSeconds($graceSeconds);

        $concert = Concert::query()->whereKey($concertId)->first();
        if (! $concert) {
            $this->error("ไม่พบคอนเสิร์ต concert.c_id = {$concertId}");

            return self::FAILURE;
        }

        $zones = Zone::query()
            ->where('z_concert_id', $concertId)
            ->orderBy('z_id')
            ->get()
            ->keyBy('z_id');

        $zoneIds = $zones->keys()->map(fn ($id) => (int) $id)->all();
        $limitations = [];

        // อ่านข้อมูล Redis แบบ read-only เท่านั้น (ไม่ใช้ SeatLockService เพราะต้องการแยกกรณี Redis เชื่อมต่อไม่ได้อย่างชัดเจน)
        $redisState = $this->readRedisHolds($zones, (bool) $this->option('skip-redis'), $now->getTimestamp());
        if ($redisState['status'] === 'skipped') {
            $limitations[] = 'ข้ามการตรวจ live hold ใน Redis (--skip-redis) — ตรวจเฉพาะฐานข้อมูล';
        } elseif ($redisState['status'] === 'unavailable') {
            $limitations[] = 'เชื่อมต่อ Redis ไม่ได้ (' . $redisState['error'] . ') — ไม่สามารถตรวจ live hold ใน Redis และ standing hold ใน Redis ได้';
        }

        // ดึงข้อมูลพื้นฐานทั้งหมดแบบอ่านอย่างเดียวครั้งเดียว
        $seats = $zoneIds === []
            ? collect()
            : Seat::query()
                ->whereIn('s_zone_id', $zoneIds)
                ->orderBy('s_zone_id')
                ->orderBy('row')
                ->orderBy('number')
                ->get()
                ->keyBy('s_id');

        $bookings = $zoneIds === []
            ? collect()
            : DB::table('booking')
                ->whereIn('b_zone_id', $zoneIds)
                ->orderBy('b_id')
                ->get()
                ->keyBy('b_id');

        $bookingIds = $bookings->keys()->map(fn ($id) => (int) $id)->all();

        $bookingSeats = $bookingIds === []
            ? collect()
            : DB::table('booking_seat as bs')
                ->leftJoin('seat as s', 's.s_id', '=', 'bs.bs_seat_id')
                ->whereIn('bs.bs_booking_id', $bookingIds)
                ->select(
                    'bs.bs_booking_id',
                    'bs.bs_seat_id',
                    'bs.seat_label_snapshot',
                    's.s_zone_id as seat_zone_id',
                    's.row as seat_row',
                    's.number as seat_number',
                    's.seat_booking_status',
                    's.seat_status'
                )
                ->get();

        $bookingSeatsByBooking = $bookingSeats->groupBy('bs_booking_id');
        $bookingSeatsBySeat = $bookingSeats->groupBy('bs_seat_id');

        $seatIds = $seats->keys()->map(fn ($id) => (int) $id)->all();
        $activeLockLogs = ($seatIds === [] && $bookingIds === [])
            ? collect()
            : DB::table('seat_lock_log')
                ->whereNull('released_at')
                ->whereNull('sold_at')
                ->where(function ($q) use ($seatIds, $bookingIds) {
                    if ($seatIds !== []) {
                        $q->whereIn('sll_seat_id', $seatIds);
                    }
                    if ($bookingIds !== []) {
                        $q->orWhereIn('sll_booking_id', $bookingIds);
                    }
                })
                ->orderBy('sll_id')
                ->get();

        $intentsByBooking = $bookingIds === []
            ? collect()
            : DB::table('payment_intent')
                ->whereIn('pi_booking_id', $bookingIds)
                ->get()
                ->keyBy('pi_booking_id');

        $intentIds = $intentsByBooking->pluck('pi_id')->map(fn ($id) => (int) $id)->all();
        $attemptsByIntent = $intentIds === []
            ? collect()
            : DB::table('payment_attempt')
                ->whereIn('pa_payment_intent_id', $intentIds)
                ->orderBy('pa_id')
                ->get()
                ->groupBy('pa_payment_intent_id');

        $ordersByBooking = $bookingIds === []
            ? collect()
            : DB::table('user_order')
                ->whereIn('uo_booking_id', $bookingIds)
                ->get()
                ->keyBy('uo_booking_id');

        $tickets = ($seatIds === [] && $bookingIds === [])
            ? collect()
            : DB::table('ticket')
                ->where(function ($q) use ($seatIds, $bookingIds) {
                    if ($bookingIds !== []) {
                        $q->whereIn('t_booking_id', $bookingIds);
                    }
                    if ($seatIds !== []) {
                        $q->orWhereIn('t_seat_id', $seatIds);
                    }
                })
                ->orderBy('t_id')
                ->get();

        $ticketsByBooking = $tickets->groupBy('t_booking_id');
        $validTicketsBySeat = $tickets
            ->filter(fn ($t) => strtolower((string) $t->status) === Ticket::STATUS_VALID && $t->t_seat_id !== null)
            ->groupBy('t_seat_id');

        $zoneInventories = $zoneIds === []
            ? collect()
            : DB::table('zone_inventory')
                ->whereIn('zi_zone_id', $zoneIds)
                ->get()
                ->keyBy('zi_zone_id');

        // จำแนกสถานะการจองตามเวลาที่ตรวจ
        $bookingsByCode = $bookings->keyBy('booking_code');
        $activeBookings = $bookings->filter(fn ($b) => $this->isBookingActive($b, $now));
        $inGraceExpiredBookings = $bookings->filter(fn ($b) => $this->isBookingExpiredInGrace($b, $now, $graceCutoff));
        $overdueBookings = $bookings->filter(fn ($b) => $this->isBookingOverdue($b, $graceCutoff));
        $confirmedBookings = $bookings->filter(fn ($b) => $b->status === Booking::STATUS_CONFIRMED);
        $cancelledOrExpiredBookings = $bookings->filter(fn ($b) => in_array($b->status, [Booking::STATUS_CANCELLED, 'EXPIRED'], true));
        $windowBookings = $bookings->filter(fn ($b) => $this->isInWindow($b->booking_date, $windowStart, $windowEnd));

        // ตรวจ API GET /concerts/{id}/seat-status (ถ้ากำหนด --base-url และไม่ได้ข้าม)
        $baseUrl = trim((string) ($this->option('base-url') ?? ''));
        $apiState = ['status' => 'skipped', 'url' => null, 'zones' => [], 'error' => null];
        if ($baseUrl !== '' && ! (bool) $this->option('skip-api')) {
            $cacheWait = max(0, (int) $this->option('cache-wait'));
            if ($cacheWait > 0) {
                $this->info("รอ {$cacheWait} วินาที เพื่อให้ cache 5 วินาทีของ seat-status หมดอายุ...");
                sleep($cacheWait);
            }
            $apiState = $this->fetchSeatStatusApi($baseUrl, $concertId);
            if ($apiState['status'] !== 'ok') {
                $limitations[] = 'เรียก API seat-status ไม่สำเร็จ (' . $apiState['error'] . ') — ข้อ 5 เทียบเฉพาะตรรกะ DB/Redis ไม่ได้เทียบ HTTP response จริง';
            }
        } elseif ($baseUrl === '') {
            $limitations[] = 'ไม่ได้ระบุ --base-url — ข้อ 5 ตรวจตรรกะ seat-status จากตาราง seat + Redis hold เทียบข้อมูลการจอง โดยไม่ได้เรียก HTTP API จริง';
        } else {
            $limitations[] = 'ข้ามการเรียก HTTP API seat-status (--skip-api)';
        }

        // รันการตรวจทั้ง 6 ข้อ
        $checks = [
            $this->check1NoDuplicateActiveSeats(
                $concertId,
                $zones,
                $seats,
                $activeBookings,
                $bookingSeats,
                $activeLockLogs,
                $validTicketsBySeat,
                $bookings
            ),
            $this->check2ConfirmedPaidAndComplete(
                $zones,
                $seats,
                $confirmedBookings,
                $bookingSeatsByBooking,
                $intentsByBooking,
                $attemptsByIntent,
                $ordersByBooking,
                $ticketsByBooking,
                $windowStart,
                $windowEnd
            ),
            $this->check3CancelledOrExpiredNotHolding(
                $zones,
                $seats,
                $cancelledOrExpiredBookings->merge($overdueBookings),
                $bookingSeatsByBooking,
                $activeLockLogs,
                $activeBookings,
                $redisState
            ),
            $this->check4NoExpiredLockedSeats(
                $zones,
                $seats,
                $bookings,
                $bookingsByCode,
                $overdueBookings,
                $activeBookings,
                $inGraceExpiredBookings,
                $bookingSeatsByBooking,
                $bookingSeatsBySeat,
                $activeLockLogs,
                $graceCutoff,
                $now,
                $redisState
            ),
            $this->check5SeatStatusMatchesBookings(
                $zones,
                $seats,
                $bookings,
                $activeBookings,
                $inGraceExpiredBookings,
                $confirmedBookings,
                $bookingSeats,
                $validTicketsBySeat,
                $tickets,
                $intentsByBooking,
                $attemptsByIntent,
                $zoneInventories,
                $redisState,
                $apiState,
                $now,
                $graceCutoff
            ),
            $this->check6NoDuplicateSeatsInTestWindow(
                $concertId,
                $zones,
                $seats,
                $bookings,
                $bookingSeats,
                $windowStart,
                $windowEnd
            ),
        ];

        $allPassed = collect($checks)->every(fn (array $check) => $check['status'] === 'PASS');

        $report = [
            'generated_at' => $now->toIso8601String(),
            'timezone' => $timezone,
            'label' => $this->option('label') ?: null,
            'read_only' => true,
            'concert_id' => $concertId,
            'concert_name' => (string) $concert->name,
            'window' => [
                'start' => $windowStart->toIso8601String(),
                'end' => $windowEnd->toIso8601String(),
            ],
            'grace_seconds' => $graceSeconds,
            'grace_cutoff' => $graceCutoff->toIso8601String(),
            'redis' => [
                'status' => $redisState['status'],
                'error' => $redisState['error'],
                'active_seat_holds' => $redisState['active_seat_hold_count'],
                'lazy_expired_seat_members' => $redisState['lazy_expired_seat_count'],
                'active_standing_holds' => $redisState['active_standing_hold_count'],
                'lazy_expired_standing_members' => $redisState['lazy_expired_standing_count'],
            ],
            'api' => [
                'status' => $apiState['status'],
                'url' => $apiState['url'],
                'error' => $apiState['error'],
            ],
            'summary' => [
                'total_zones' => $zones->count(),
                'total_seats' => $seats->count(),
                'total_bookings_in_concert' => $bookings->count(),
                'bookings_in_window' => $windowBookings->count(),
                'confirmed_in_concert' => $confirmedBookings->count(),
                'confirmed_in_window' => $windowBookings->where('status', Booking::STATUS_CONFIRMED)->count(),
                'cancelled_or_expired_in_window' => $windowBookings->whereIn('status', [Booking::STATUS_CANCELLED, 'EXPIRED'])->count(),
                'active_pending_now' => $activeBookings->where('status', Booking::STATUS_PENDING_PAYMENT)->count(),
                'expired_in_grace_now' => $inGraceExpiredBookings->count(),
                'overdue_pending_now' => $overdueBookings->count(),
            ],
            'overall_status' => $allPassed ? 'PASS' : 'FAIL',
            'checks' => $checks,
            'limitations' => $limitations,
        ];

        $savedPaths = $this->writeReportFiles($report, $concertId, $now);

        $this->renderSummary($report, $savedPaths);

        return $allPassed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * ข้อ 1: ที่นั่งเดียวกัน (concert + zone + เลขที่นั่ง) อยู่ในการจองที่ยังใช้งานได้ไม่เกิน 1 รายการ
     */
    private function check1NoDuplicateActiveSeats(
        int $concertId,
        Collection $zones,
        Collection $seats,
        Collection $activeBookings,
        Collection $bookingSeats,
        Collection $activeLockLogs,
        Collection $validTicketsBySeat,
        Collection $allBookings
    ): array {
        $violations = [];
        $activeBookingIds = $activeBookings->keys()->all();
        $activeBookingLookup = array_flip($activeBookingIds);

        // 1a) ตรวจจาก booking_seat ของการจองที่ยังใช้งาน (CONFIRMED หรือ PENDING_PAYMENT ที่ยังไม่หมดเวลา)
        $grouped = [];
        foreach ($bookingSeats as $bs) {
            if (! isset($activeBookingLookup[$bs->bs_booking_id])) {
                continue;
            }
            $booking = $activeBookings->get($bs->bs_booking_id);
            $seat = $seats->get($bs->bs_seat_id);

            $zoneId = (int) ($bs->seat_zone_id ?? $booking->b_zone_id);
            $label = $seat ? $seat->label() : (string) $bs->seat_label_snapshot;

            // แจ้งกรณี seat_id อยู่คนละโซนกับ booking.b_zone_id
            if ($bs->seat_zone_id !== null && (int) $bs->seat_zone_id !== (int) $booking->b_zone_id) {
                $violations[] = [
                    'source' => 'booking_seat_zone_mismatch',
                    'concert_id' => $concertId,
                    'booking_ids' => [(int) $booking->b_id],
                    'booking_codes' => [(string) $booking->booking_code],
                    'zone_id' => (int) $booking->b_zone_id,
                    'zone_name' => (string) ($zones->get($booking->b_zone_id)?->name ?? ''),
                    'seat_zone_id' => (int) $bs->seat_zone_id,
                    'seat_id' => (int) $bs->bs_seat_id,
                    'seat' => $label,
                    'count' => 1,
                    'detail' => "ที่นั่งอยู่โซน {$bs->seat_zone_id} แต่การจองอยู่โซน {$booking->b_zone_id}",
                ];
            }

            $key = "{$concertId}:{$zoneId}:{$label}";
            $grouped[$key]['zone_id'] = $zoneId;
            $grouped[$key]['zone_name'] = (string) ($zones->get($zoneId)?->name ?? '');
            $grouped[$key]['seat_ids'][$bs->bs_seat_id] = (int) $bs->bs_seat_id;
            $grouped[$key]['seat'] = $label;
            $grouped[$key]['bookings'][$booking->b_id] = $booking;
        }

        foreach ($grouped as $item) {
            if (count($item['bookings']) <= 1) {
                continue;
            }
            $bList = array_values($item['bookings']);
            $violations[] = [
                'source' => 'active_booking_seat',
                'concert_id' => $concertId,
                'zone_id' => $item['zone_id'],
                'zone_name' => $item['zone_name'],
                'seat_ids' => array_values($item['seat_ids']),
                'seat' => $item['seat'],
                'count' => count($bList),
                'booking_ids' => array_map(fn ($b) => (int) $b->b_id, $bList),
                'booking_codes' => array_map(fn ($b) => (string) $b->booking_code, $bList),
                'user_ids' => array_map(fn ($b) => (int) $b->b_user_id, $bList),
                'statuses' => array_map(fn ($b) => (string) $b->status, $bList),
            ];
        }

        // 1b) ตรวจ seat_lock_log ที่ยังเปิดอยู่ (released_at IS NULL AND sold_at IS NULL) ซ้ำที่นั่งเดียวกัน
        foreach ($activeLockLogs->groupBy('sll_seat_id') as $seatId => $logs) {
            if ($logs->count() <= 1) {
                continue;
            }
            $seat = $seats->get($seatId);
            $zoneId = $seat ? (int) $seat->s_zone_id : 0;
            $bIds = $logs->pluck('sll_booking_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            $violations[] = [
                'source' => 'active_seat_lock_log',
                'concert_id' => $concertId,
                'zone_id' => $zoneId,
                'zone_name' => (string) ($zones->get($zoneId)?->name ?? ''),
                'seat_id' => (int) $seatId,
                'seat' => $seat ? $seat->label() : "s_id:{$seatId}",
                'count' => $logs->count(),
                'booking_ids' => $bIds,
                'booking_codes' => array_map(fn ($id) => (string) ($allBookings->get($id)?->booking_code ?? ''), $bIds),
                'sll_ids' => $logs->pluck('sll_id')->map(fn ($id) => (int) $id)->all(),
            ];
        }

        // 1c) ตรวจ ticket สถานะ valid ซ้ำที่นั่งเดียวกัน
        foreach ($validTicketsBySeat as $seatId => $seatTickets) {
            if ($seatTickets->count() <= 1) {
                continue;
            }
            $seat = $seats->get($seatId);
            $zoneId = $seat ? (int) $seat->s_zone_id : 0;
            $bIds = $seatTickets->pluck('t_booking_id')->map(fn ($id) => (int) $id)->values()->all();
            $violations[] = [
                'source' => 'valid_ticket_duplicate_seat',
                'concert_id' => $concertId,
                'zone_id' => $zoneId,
                'zone_name' => (string) ($zones->get($zoneId)?->name ?? ''),
                'seat_id' => (int) $seatId,
                'seat' => $seat ? $seat->label() : "s_id:{$seatId}",
                'count' => $seatTickets->count(),
                'booking_ids' => $bIds,
                'ticket_ids' => $seatTickets->pluck('t_id')->map(fn ($id) => (int) $id)->all(),
            ];
        }

        return $this->makeCheckResult(
            1,
            'no_duplicate_active_seat_bookings',
            'ที่นั่งเดียวกันอยู่ในการจองที่ยังใช้งานได้ไม่เกิน 1 รายการ',
            $violations
        );
    }

    /**
     * ข้อ 2: การจองที่ CONFIRMED มีการชำระเงินสำเร็จ และมีที่นั่ง/ตั๋วครบตามที่จอง
     */
    private function check2ConfirmedPaidAndComplete(
        Collection $zones,
        Collection $seats,
        Collection $confirmedBookings,
        Collection $bookingSeatsByBooking,
        Collection $intentsByBooking,
        Collection $attemptsByIntent,
        Collection $ordersByBooking,
        Collection $ticketsByBooking,
        Carbon $windowStart,
        Carbon $windowEnd
    ): array {
        $violations = [];

        foreach ($confirmedBookings as $booking) {
            $issues = [];
            $zone = $zones->get($booking->b_zone_id);
            $isStanding = $zone ? $zone->zone_type === Zone::TYPE_STANDING : ((int) $booking->standing_quantity > 0);
            $bSeats = $bookingSeatsByBooking->get($booking->b_id, collect());
            $seatLabels = $bSeats->map(fn ($bs) => $this->resolveSeatLabel($bs, $seats))->values()->all();

            // ตรวจ payment_intent + payment_attempt + user_order
            $intent = $intentsByBooking->get($booking->b_id);
            $attempts = $intent ? $attemptsByIntent->get($intent->pi_id, collect()) : collect();
            $completedAttempts = $attempts->where('status', PaymentAttempt::STATUS_COMPLETED);
            $order = $ordersByBooking->get($booking->b_id);

            if (! $intent) {
                $issues[] = 'missing_payment_intent';
            } elseif ($intent->status !== PaymentIntent::STATUS_SUCCEEDED) {
                $issues[] = "payment_intent_status:{$intent->status}";
            }

            if ($completedAttempts->isEmpty()) {
                $issues[] = 'missing_completed_payment_attempt';
            } elseif ($intent && $intent->succeeded_attempt_id !== null) {
                $succeeded = $completedAttempts->firstWhere('pa_id', $intent->succeeded_attempt_id);
                if (! $succeeded) {
                    $issues[] = 'succeeded_attempt_id_not_completed';
                }
            }

            if (! $order) {
                $issues[] = 'missing_user_order';
            } else {
                $orderAttempt = $completedAttempts->firstWhere('pa_id', $order->uo_payment_attempt_id);
                if (! $orderAttempt) {
                    $issues[] = 'user_order_attempt_not_completed';
                }
            }

            // ตรวจความครบถ้วนของที่นั่ง/บัตร
            $bTickets = $ticketsByBooking->get($booking->b_id, collect());
            $validTickets = $bTickets->filter(fn ($t) => strtolower((string) $t->status) === Ticket::STATUS_VALID);
            $hasReissuedTicket = $bTickets->contains(
                fn ($t) => strtolower((string) $t->status) === Ticket::STATUS_VOID && $t->t_replaced_by_ticket_id !== null
            );

            if ($isStanding) {
                $expectedQty = (int) $booking->standing_quantity;
                if ($expectedQty < 1) {
                    $issues[] = 'standing_quantity_invalid';
                } else {
                    if ($order && (int) $order->quantity !== $expectedQty) {
                        $issues[] = "order_quantity_mismatch:{$order->quantity}!={$expectedQty}";
                    }
                    if ($validTickets->count() !== $expectedQty) {
                        $issues[] = "valid_ticket_count_mismatch:{$validTickets->count()}!={$expectedQty}";
                    }
                    $expectedTotal = round((float) $booking->zone_price_snapshot * $expectedQty, 2);
                    if (abs((float) $booking->total_amount - $expectedTotal) >= 0.01) {
                        $issues[] = "total_amount_mismatch:{$booking->total_amount}!={$expectedTotal}";
                    }
                }
            } else {
                $seatCount = $bSeats->count();
                if ($seatCount < 1) {
                    $issues[] = 'missing_booking_seat';
                } else {
                    $uniqueSeatIds = $bSeats->pluck('bs_seat_id')->map(fn ($id) => (int) $id)->unique();
                    if ($uniqueSeatIds->count() !== $seatCount) {
                        $issues[] = 'duplicate_seat_in_booking';
                    }
                    foreach ($bSeats as $bs) {
                        if ($bs->seat_zone_id === null) {
                            $issues[] = "seat_not_found:{$bs->bs_seat_id}";
                        } elseif ((int) $bs->seat_zone_id !== (int) $booking->b_zone_id) {
                            $issues[] = "seat_zone_mismatch:{$bs->bs_seat_id}";
                        }
                    }
                    if ($order && (int) $order->quantity !== $seatCount) {
                        $issues[] = "order_quantity_mismatch:{$order->quantity}!={$seatCount}";
                    }
                    if ($validTickets->count() !== $seatCount) {
                        $issues[] = "valid_ticket_count_mismatch:{$validTickets->count()}!={$seatCount}";
                    } elseif (! $hasReissuedTicket) {
                        $bookedSeatIdsSorted = $uniqueSeatIds->sort()->values()->all();
                        $ticketSeatIdsSorted = $validTickets
                            ->pluck('t_seat_id')
                            ->map(fn ($id) => $id === null ? null : (int) $id)
                            ->sort()
                            ->values()
                            ->all();
                        if ($bookedSeatIdsSorted !== $ticketSeatIdsSorted) {
                            $issues[] = 'valid_ticket_seats_mismatch_booking_seat';
                        }
                    }
                    $expectedTotal = round((float) $booking->zone_price_snapshot * $seatCount, 2);
                    if (abs((float) $booking->total_amount - $expectedTotal) >= 0.01) {
                        $issues[] = "total_amount_mismatch:{$booking->total_amount}!={$expectedTotal}";
                    }
                }
            }

            if ($issues !== []) {
                $violations[] = [
                    'booking_id' => (int) $booking->b_id,
                    'booking_code' => (string) $booking->booking_code,
                    'user_id' => (int) $booking->b_user_id,
                    'zone_id' => (int) $booking->b_zone_id,
                    'zone_name' => (string) ($zone?->name ?? $booking->zone_name_snapshot),
                    'seats' => $isStanding ? ['STANDING x' . (int) $booking->standing_quantity] : $seatLabels,
                    'in_window' => $this->isInWindow($booking->booking_date, $windowStart, $windowEnd),
                    'issues' => $issues,
                ];
            }
        }

        return $this->makeCheckResult(
            2,
            'confirmed_bookings_paid_and_complete',
            'การจองที่ CONFIRMED มีการชำระเงินสำเร็จและมีที่นั่ง/ตั๋วครบตามที่จอง',
            $violations
        );
    }

    /**
     * ข้อ 3: การจองที่ยกเลิกหรือหมดอายุ (เกินเวลาเผื่อ scheduler) ไม่ถือที่นั่งอยู่
     */
    private function check3CancelledOrExpiredNotHolding(
        Collection $zones,
        Collection $seats,
        Collection $releasedBookings,
        Collection $bookingSeatsByBooking,
        Collection $activeLockLogs,
        Collection $activeBookings,
        array $redisState
    ): array {
        $violations = [];
        $activeLockLogsByBooking = $activeLockLogs->groupBy('sll_booking_id');

        // ที่นั่งที่ถือโดยการจองอื่นที่ยัง active อยู่
        $seatsHeldByActiveBooking = [];
        foreach ($activeBookings as $ab) {
            foreach ($bookingSeatsByBooking->get($ab->b_id, collect()) as $bs) {
                $seatsHeldByActiveBooking[(int) $bs->bs_seat_id][] = (int) $ab->b_id;
            }
        }

        foreach ($releasedBookings->unique('b_id') as $booking) {
            $zone = $zones->get($booking->b_zone_id);
            $zoneId = (int) $booking->b_zone_id;
            $zoneName = (string) ($zone?->name ?? $booking->zone_name_snapshot);
            $bSeats = $bookingSeatsByBooking->get($booking->b_id, collect());

            // 3a) seat_lock_log ยังไม่ปิด
            foreach ($activeLockLogsByBooking->get($booking->b_id, collect()) as $log) {
                $seat = $seats->get($log->sll_seat_id);
                $violations[] = [
                    'source' => 'seat_lock_log_still_active',
                    'booking_id' => (int) $booking->b_id,
                    'booking_code' => (string) $booking->booking_code,
                    'booking_status' => (string) $booking->status,
                    'expiry_time' => $booking->expiry_time,
                    'zone_id' => $zoneId,
                    'zone_name' => $zoneName,
                    'seat_id' => (int) $log->sll_seat_id,
                    'seat' => $seat ? $seat->label() : "s_id:{$log->sll_seat_id}",
                    'sll_id' => (int) $log->sll_id,
                ];
            }

            // 3b) seat.seat_booking_status ยังเป็น LOCKED โดยไม่มีการจอง active อื่นถืออยู่
            foreach ($bSeats as $bs) {
                $seat = $seats->get($bs->bs_seat_id);
                if ($seat && strtoupper((string) $seat->seat_booking_status) === Seat::STATUS_LOCKED) {
                    if (empty($seatsHeldByActiveBooking[(int) $seat->s_id])) {
                        $violations[] = [
                            'source' => 'seat_table_still_locked',
                            'booking_id' => (int) $booking->b_id,
                            'booking_code' => (string) $booking->booking_code,
                            'booking_status' => (string) $booking->status,
                            'expiry_time' => $booking->expiry_time,
                            'zone_id' => $zoneId,
                            'zone_name' => $zoneName,
                            'seat_id' => (int) $seat->s_id,
                            'seat' => $seat->label(),
                        ];
                    }
                }
            }

            // 3c) Redis ยังถือล็อกของการจองนี้อยู่ (score > now)
            if ($redisState['status'] === 'ok') {
                $code = (string) $booking->booking_code;
                foreach ($redisState['seat_holds_by_owner'][$code] ?? [] as $hold) {
                    $seat = $seats->get($hold['seat_id']);
                    $violations[] = [
                        'source' => 'redis_seat_hold_still_active',
                        'booking_id' => (int) $booking->b_id,
                        'booking_code' => $code,
                        'booking_status' => (string) $booking->status,
                        'expiry_time' => $booking->expiry_time,
                        'zone_id' => (int) $hold['zone_id'],
                        'zone_name' => (string) ($zones->get($hold['zone_id'])?->name ?? ''),
                        'seat_id' => (int) $hold['seat_id'],
                        'seat' => $seat ? $seat->label() : "s_id:{$hold['seat_id']}",
                        'redis_expires_at' => Carbon::createFromTimestamp($hold['expires_at'], config('app.timezone'))->toIso8601String(),
                    ];
                }

                foreach ($redisState['standing_holds_by_owner'][$code] ?? [] as $hold) {
                    $violations[] = [
                        'source' => 'redis_standing_hold_still_active',
                        'booking_id' => (int) $booking->b_id,
                        'booking_code' => $code,
                        'booking_status' => (string) $booking->status,
                        'expiry_time' => $booking->expiry_time,
                        'zone_id' => (int) $hold['zone_id'],
                        'zone_name' => (string) ($zones->get($hold['zone_id'])?->name ?? ''),
                        'seat' => 'STANDING x' . $hold['quantity'],
                        'redis_expires_at' => Carbon::createFromTimestamp($hold['expires_at'], config('app.timezone'))->toIso8601String(),
                    ];
                }
            }
        }

        return $this->makeCheckResult(
            3,
            'cancelled_or_expired_bookings_release_seats',
            'การจองที่ยกเลิกหรือหมดอายุไม่ถือที่นั่งอยู่',
            $violations
        );
    }

    /**
     * ข้อ 4: ไม่มีที่นั่งค้างสถานะล็อกเกินเวลาหมดอายุ (เผื่อรอบ scheduler)
     */
    private function check4NoExpiredLockedSeats(
        Collection $zones,
        Collection $seats,
        Collection $allBookings,
        Collection $bookingsByCode,
        Collection $overdueBookings,
        Collection $activeBookings,
        Collection $inGraceExpiredBookings,
        Collection $bookingSeatsByBooking,
        Collection $bookingSeatsBySeat,
        Collection $activeLockLogs,
        Carbon $graceCutoff,
        Carbon $now,
        array $redisState
    ): array {
        $violations = [];
        $timezone = (string) config('app.timezone', 'Asia/Bangkok');

        // 4a) booking ยังเป็น PENDING_PAYMENT ทั้งที่เลย expiry_time + grace
        foreach ($overdueBookings as $booking) {
            $zone = $zones->get($booking->b_zone_id);
            $seatLabels = $bookingSeatsByBooking
                ->get($booking->b_id, collect())
                ->pluck('seat_label_snapshot')
                ->all();
            $violations[] = [
                'source' => 'booking_pending_past_expiry',
                'booking_id' => (int) $booking->b_id,
                'booking_code' => (string) $booking->booking_code,
                'zone_id' => (int) $booking->b_zone_id,
                'zone_name' => (string) ($zone?->name ?? $booking->zone_name_snapshot),
                'seat' => $seatLabels !== [] ? implode(', ', $seatLabels) : ('STANDING x' . (int) $booking->standing_quantity),
                'expiry_time' => $booking->expiry_time,
            ];
        }

        // 4b) seat_lock_log ยัง active แต่ expires_at <= graceCutoff หรือ booking ปิดไปแล้ว
        foreach ($activeLockLogs as $log) {
            $booking = $allBookings->get($log->sll_booking_id);
            $expiresAt = $log->expires_at ? Carbon::parse($log->expires_at, $timezone) : null;
            $isOverdue = $expiresAt !== null && $expiresAt->lte($graceCutoff);
            $bookingClosed = ! $booking || $booking->status !== Booking::STATUS_PENDING_PAYMENT;

            if ($isOverdue || $bookingClosed) {
                $seat = $seats->get($log->sll_seat_id);
                $zoneId = $seat ? (int) $seat->s_zone_id : (int) ($booking->b_zone_id ?? 0);
                $violations[] = [
                    'source' => $bookingClosed ? 'seat_lock_log_booking_not_pending' : 'seat_lock_log_past_expiry',
                    'sll_id' => (int) $log->sll_id,
                    'booking_id' => (int) $log->sll_booking_id,
                    'booking_code' => (string) ($booking->booking_code ?? ''),
                    'booking_status' => (string) ($booking->status ?? 'MISSING'),
                    'zone_id' => $zoneId,
                    'zone_name' => (string) ($zones->get($zoneId)?->name ?? ''),
                    'seat_id' => (int) $log->sll_seat_id,
                    'seat' => $seat ? $seat->label() : "s_id:{$log->sll_seat_id}",
                    'expires_at' => $log->expires_at,
                ];
            }
        }

        // 4c) seat.seat_booking_status = LOCKED แต่ไม่มีการจอง PENDING_PAYMENT ที่ยังไม่หมดเวลา (หรืออยู่ใน grace)
        $validPendingBookingIds = $activeBookings
            ->where('status', Booking::STATUS_PENDING_PAYMENT)
            ->keys()
            ->merge($inGraceExpiredBookings->keys())
            ->flip();

        foreach ($seats as $seat) {
            if (strtoupper((string) $seat->seat_booking_status) !== Seat::STATUS_LOCKED) {
                continue;
            }
            $seatLinks = $bookingSeatsBySeat->get($seat->s_id, collect());
            $hasValidPending = $seatLinks->contains(fn ($bs) => isset($validPendingBookingIds[$bs->bs_booking_id]));
            if (! $hasValidPending) {
                $lastLink = $seatLinks->sortByDesc('bs_booking_id')->first();
                $lastBooking = $lastLink ? $allBookings->get($lastLink->bs_booking_id) : null;
                $violations[] = [
                    'source' => 'seat_status_locked_orphan_or_expired',
                    'booking_id' => $lastBooking ? (int) $lastBooking->b_id : null,
                    'booking_code' => $lastBooking ? (string) $lastBooking->booking_code : null,
                    'zone_id' => (int) $seat->s_zone_id,
                    'zone_name' => (string) ($zones->get($seat->s_zone_id)?->name ?? ''),
                    'seat_id' => (int) $seat->s_id,
                    'seat' => $seat->label(),
                    'seat_booking_status' => (string) $seat->seat_booking_status,
                ];
            }
        }

        // 4d) Redis live hold (score > now) ที่ booking ไม่มีอยู่, ไม่ใช่ PENDING_PAYMENT, หรือหมดเวลาเกิน grace
        // หมายเหตุ: member ใน ZSET ที่ score <= now เป็น lazy cleanup ของ SeatLockService (ระบบไม่นับว่าล็อกแล้ว) จึงไม่แจ้งเป็น error
        if ($redisState['status'] === 'ok') {
            foreach ($redisState['active_seat_holds'] as $hold) {
                $owner = $hold['owner'];
                $booking = $owner !== null ? $bookingsByCode->get($owner) : null;
                $isStale = false;
                $reason = null;

                if ($owner === null || $owner === '') {
                    $isStale = true;
                    $reason = 'missing_owner';
                } elseif (str_starts_with($owner, 'REISSUE-')) {
                    // ล็อกชั่วคราว 60 วินาทีระหว่างออกตั๋วใหม่
                    continue;
                } elseif (! $booking) {
                    $isStale = true;
                    $reason = 'booking_not_found';
                } elseif ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
                    $isStale = true;
                    $reason = "booking_status_{$booking->status}";
                } elseif ($booking->expiry_time !== null && Carbon::parse($booking->expiry_time, $timezone)->lte($graceCutoff)) {
                    $isStale = true;
                    $reason = 'booking_past_expiry_grace';
                }

                if ($isStale) {
                    $seat = $seats->get($hold['seat_id']);
                    $violations[] = [
                        'source' => 'redis_seat_hold_stale',
                        'reason' => $reason,
                        'booking_id' => $booking ? (int) $booking->b_id : null,
                        'booking_code' => $owner,
                        'zone_id' => (int) $hold['zone_id'],
                        'zone_name' => (string) ($zones->get($hold['zone_id'])?->name ?? ''),
                        'seat_id' => (int) $hold['seat_id'],
                        'seat' => $seat ? $seat->label() : "s_id:{$hold['seat_id']}",
                        'redis_expires_at' => Carbon::createFromTimestamp($hold['expires_at'], $timezone)->toIso8601String(),
                    ];
                }
            }

            foreach ($redisState['active_standing_holds'] as $hold) {
                $owner = $hold['owner'];
                $booking = $bookingsByCode->get($owner);
                $isStale = false;
                $reason = null;

                if (! $booking) {
                    $isStale = true;
                    $reason = 'booking_not_found';
                } elseif ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
                    $isStale = true;
                    $reason = "booking_status_{$booking->status}";
                } elseif ($booking->expiry_time !== null && Carbon::parse($booking->expiry_time, $timezone)->lte($graceCutoff)) {
                    $isStale = true;
                    $reason = 'booking_past_expiry_grace';
                }

                if ($isStale) {
                    $violations[] = [
                        'source' => 'redis_standing_hold_stale',
                        'reason' => $reason,
                        'booking_id' => $booking ? (int) $booking->b_id : null,
                        'booking_code' => $owner,
                        'zone_id' => (int) $hold['zone_id'],
                        'zone_name' => (string) ($zones->get($hold['zone_id'])?->name ?? ''),
                        'seat' => 'STANDING x' . $hold['quantity'],
                        'redis_expires_at' => Carbon::createFromTimestamp($hold['expires_at'], $timezone)->toIso8601String(),
                    ];
                }
            }
        }

        return $this->makeCheckResult(
            4,
            'no_expired_locked_seats',
            'ไม่มีที่นั่งค้างสถานะล็อกเกินเวลาหมดอายุ (เผื่อรอบ scheduler)',
            $violations,
            [
                'in_grace_pending_bookings' => $inGraceExpiredBookings->count(),
                'redis_lazy_expired_seat_members' => $redisState['lazy_expired_seat_count'],
                'redis_lazy_expired_standing_members' => $redisState['lazy_expired_standing_count'],
            ]
        );
    }

    /**
     * ข้อ 5: สถานะที่นั่งที่ API seat-status ใช้ ตรงกับข้อมูลการจอง (ระวัง cache 5 วินาที)
     */
    private function check5SeatStatusMatchesBookings(
        Collection $zones,
        Collection $seats,
        Collection $allBookings,
        Collection $activeBookings,
        Collection $inGraceExpiredBookings,
        Collection $confirmedBookings,
        Collection $bookingSeats,
        Collection $validTicketsBySeat,
        Collection $allTickets,
        Collection $intentsByBooking,
        Collection $attemptsByIntent,
        Collection $zoneInventories,
        array $redisState,
        array $apiState,
        Carbon $now,
        Carbon $graceCutoff
    ): array {
        $violations = [];
        $confirmedIds = array_flip($confirmedBookings->keys()->all());
        $pendingIds = array_flip($activeBookings->where('status', Booking::STATUS_PENDING_PAYMENT)->keys()->all());
        $inGraceIds = array_flip($inGraceExpiredBookings->keys()->all());

        // lookup ของคู่ (booking_id:seat_id) ที่ถูก reissue ย้ายออกไปที่นั่งอื่นแล้ว
        $voidReplacedByBookingSeat = [];
        foreach ($allTickets as $t) {
            if (strtolower((string) $t->status) === Ticket::STATUS_VOID
                && $t->t_replaced_by_ticket_id !== null
                && $t->t_seat_id !== null) {
                $voidReplacedByBookingSeat[$t->t_booking_id . ':' . $t->t_seat_id] = true;
            }
        }

        // สร้างแผนที่ seat_id -> การจองที่ยืนยันแล้ว / การจองที่รอชำระเงิน
        $confirmedBookingBySeat = [];
        $pendingBookingBySeat = [];
        foreach ($bookingSeats as $bs) {
            if (isset($confirmedIds[$bs->bs_booking_id])) {
                $confirmedBookingBySeat[(int) $bs->bs_seat_id][] = $allBookings->get($bs->bs_booking_id);
            } elseif (isset($pendingIds[$bs->bs_booking_id])) {
                $pendingBookingBySeat[(int) $bs->bs_seat_id][] = $allBookings->get($bs->bs_booking_id);
            } elseif (isset($inGraceIds[$bs->bs_booking_id])) {
                $pendingBookingBySeat[(int) $bs->bs_seat_id][] = $allBookings->get($bs->bs_booking_id);
            }
        }

        // สร้าง lookup ของที่นั่งที่ถืออยู่ใน Redis
        $heldSeatIdsByZone = [];
        if ($redisState['status'] === 'ok') {
            foreach ($redisState['active_seat_holds'] as $hold) {
                $heldSeatIdsByZone[(int) $hold['zone_id']][(int) $hold['seat_id']] = true;
            }
        }

        $expectedByZone = [];

        foreach ($zones as $zone) {
            $zoneId = (int) $zone->z_id;

            // โซนยืน: ตรวจ zone_inventory.sold เทียบผลรวม standing_quantity ของ CONFIRMED booking
            if ($zone->zone_type === Zone::TYPE_STANDING) {
                $confirmedStandingQty = (int) $confirmedBookings
                    ->where('b_zone_id', $zoneId)
                    ->sum(fn ($b) => (int) $b->standing_quantity);
                $inv = $zoneInventories->get($zoneId);
                $dbSold = $inv ? (int) $inv->sold : 0;
                $dbHeld = $inv ? (int) $inv->held : 0;

                if ($dbSold !== $confirmedStandingQty) {
                    $violations[] = [
                        'source' => 'standing_inventory_sold_mismatch',
                        'zone_id' => $zoneId,
                        'zone_name' => (string) $zone->name,
                        'seat' => 'STANDING',
                        'booking_id' => null,
                        'detail' => "zone_inventory.sold={$dbSold} แต่ผลรวม CONFIRMED standing_quantity={$confirmedStandingQty}",
                    ];
                }
                if ($dbHeld > 0) {
                    $violations[] = [
                        'source' => 'standing_inventory_legacy_held_nonzero',
                        'zone_id' => $zoneId,
                        'zone_name' => (string) $zone->name,
                        'seat' => 'STANDING',
                        'booking_id' => null,
                        'detail' => "zone_inventory.held={$dbHeld} (ระบบใหม่เก็บ hold ใน Redis ปกติควรเป็น 0)",
                    ];
                }
                continue;
            }

            $zoneSeats = $seats->where('s_zone_id', $zoneId);
            $expectedOccupied = [];
            $expectedPending = [];
            $expectedAvailableCount = 0;

            foreach ($zoneSeats as $seat) {
                $seatId = (int) $seat->s_id;
                $label = $seat->label();
                $isHeldInRedis = isset($heldSeatIdsByZone[$zoneId][$seatId]);
                $displayStatus = $seat->displayStatus($isHeldInRedis);

                if ($displayStatus === Seat::DISPLAY_AVAILABLE) {
                    $expectedAvailableCount++;
                } elseif ($displayStatus === Seat::DISPLAY_LOCKED) {
                    $expectedPending[] = $label;
                } else {
                    $expectedOccupied[] = $label;
                }

                $validTickets = $validTicketsBySeat->get($seatId, collect());
                $confBookings = $confirmedBookingBySeat[$seatId] ?? [];
                $pendBookings = $pendingBookingBySeat[$seatId] ?? [];
                $dbSeatStatus = strtoupper((string) $seat->seat_booking_status);
                $isDisabled = strtoupper((string) $seat->seat_status) !== Seat::SEAT_AVAILABLE || $dbSeatStatus === Seat::STATUS_SUSPENDED;

                // ถ้าตั๋วของ booking เดิมถูก reissue ย้ายออกไปแล้ว (status = void + t_replaced_by_ticket_id) ไม่นับว่าต้อง SOLD ที่นั่งเดิม
                $hasLiveConfirmed = $validTickets->isNotEmpty();
                if (! $hasLiveConfirmed && $confBookings !== []) {
                    foreach ($confBookings as $cb) {
                        if (! isset($voidReplacedByBookingSeat[$cb->b_id . ':' . $seatId])) {
                            $hasLiveConfirmed = true;
                            break;
                        }
                    }
                }

                // 5a) มีการจอง CONFIRMED / ตั๋ว valid แต่ seat ไม่ใช่ SOLD/CheckedIn
                if ($hasLiveConfirmed && ! in_array($dbSeatStatus, [Seat::STATUS_SOLD, strtoupper(Seat::STATUS_CHECKED_IN)], true)) {
                    $firstBooking = $confBookings[0] ?? null;
                    $violations[] = [
                        'source' => 'confirmed_seat_not_marked_sold',
                        'zone_id' => $zoneId,
                        'zone_name' => (string) $zone->name,
                        'seat_id' => $seatId,
                        'seat' => $label,
                        'booking_id' => $firstBooking ? (int) $firstBooking->b_id : null,
                        'booking_code' => $firstBooking ? (string) $firstBooking->booking_code : null,
                        'display_status' => $displayStatus,
                        'seat_booking_status' => (string) $seat->seat_booking_status,
                    ];
                }

                // 5b) seat เป็น SOLD/CheckedIn แต่ไม่มี CONFIRMED booking และไม่มี valid ticket
                if (! $hasLiveConfirmed && in_array($dbSeatStatus, [Seat::STATUS_SOLD, strtoupper(Seat::STATUS_CHECKED_IN)], true)) {
                    $violations[] = [
                        'source' => 'seat_marked_sold_without_confirmed_booking_or_ticket',
                        'zone_id' => $zoneId,
                        'zone_name' => (string) $zone->name,
                        'seat_id' => $seatId,
                        'seat' => $label,
                        'booking_id' => null,
                        'seat_booking_status' => (string) $seat->seat_booking_status,
                    ];
                }

                // 5c) ไม่มี CONFIRMED, ไม่มี PENDING_PAYMENT (และไม่อยู่ใน grace) แต่ displayStatus ยังเป็น LOCKED
                if (! $hasLiveConfirmed && $pendBookings === [] && ! $isDisabled && $displayStatus === Seat::DISPLAY_LOCKED) {
                    $violations[] = [
                        'source' => 'seat_display_locked_without_active_booking',
                        'zone_id' => $zoneId,
                        'zone_name' => (string) $zone->name,
                        'seat_id' => $seatId,
                        'seat' => $label,
                        'booking_id' => null,
                        'seat_booking_status' => (string) $seat->seat_booking_status,
                        'redis_held' => $isHeldInRedis,
                    ];
                }

                // 5d) ถ้ามี Redis และมี PENDING_PAYMENT ที่กำลังชำระ (มี attempt PENDING) และยังไม่หมดเวลา แต่ displayStatus เป็น AVAILABLE
                if ($redisState['status'] === 'ok' && ! $hasLiveConfirmed && $pendBookings !== [] && ! $isDisabled && $displayStatus === Seat::DISPLAY_AVAILABLE) {
                    foreach ($pendBookings as $pb) {
                        $intent = $intentsByBooking->get($pb->b_id);
                        $hasPendingAttempt = $intent
                            ? $attemptsByIntent->get($intent->pi_id, collect())->contains('status', PaymentAttempt::STATUS_PENDING)
                            : false;
                        $isUnexpired = $pb->expiry_time === null || Carbon::parse($pb->expiry_time, config('app.timezone'))->gt($now);

                        if ($hasPendingAttempt && $isUnexpired) {
                            $violations[] = [
                                'source' => 'paying_booking_missing_redis_hold',
                                'zone_id' => $zoneId,
                                'zone_name' => (string) $zone->name,
                                'seat_id' => $seatId,
                                'seat' => $label,
                                'booking_id' => (int) $pb->b_id,
                                'booking_code' => (string) $pb->booking_code,
                                'display_status' => $displayStatus,
                                'redis_held' => false,
                            ];
                        }
                    }
                }
            }

            sort($expectedOccupied);
            sort($expectedPending);

            $expectedByZone[$zoneId] = [
                'zone_id' => $zoneId,
                'zone_name' => (string) $zone->name,
                'seats' => $expectedAvailableCount,
                'capacity' => $zoneSeats->count(),
                'occupied' => $expectedOccupied,
                'pending' => $expectedPending,
            ];
        }

        // 5e) เทียบผลจริงจาก HTTP GET /concerts/{id}/seat-status (หลังรอ cache 5 วินาที)
        if ($apiState['status'] === 'ok') {
            $apiZonesById = collect($apiState['zones'])->keyBy(fn ($z) => (int) ($z['zone_id'] ?? 0));

            foreach ($expectedByZone as $zoneId => $exp) {
                $actual = $apiZonesById->get($zoneId);
                if (! $actual) {
                    $violations[] = [
                        'source' => 'api_missing_zone',
                        'zone_id' => $zoneId,
                        'zone_name' => $exp['zone_name'],
                        'seat' => null,
                        'booking_id' => null,
                    ];
                    continue;
                }

                $actualOccupied = array_values(array_map('strval', $actual['occupied'] ?? []));
                $actualPending = array_values(array_map('strval', $actual['pending'] ?? []));
                sort($actualOccupied);
                sort($actualPending);

                $occMissing = array_values(array_diff($exp['occupied'], $actualOccupied));
                $occExtra = array_values(array_diff($actualOccupied, $exp['occupied']));
                $penMissing = array_values(array_diff($exp['pending'], $actualPending));
                $penExtra = array_values(array_diff($actualPending, $exp['pending']));

                if ($occMissing !== [] || $occExtra !== [] || $penMissing !== [] || $penExtra !== []
                    || (int) ($actual['seats'] ?? -1) !== $exp['seats']
                    || (int) ($actual['capacity'] ?? -1) !== $exp['capacity']) {
                    $violations[] = [
                        'source' => 'api_seat_status_mismatch',
                        'zone_id' => $zoneId,
                        'zone_name' => $exp['zone_name'],
                        'seat' => implode(', ', array_unique(array_merge($occMissing, $occExtra, $penMissing, $penExtra))) ?: null,
                        'booking_id' => null,
                        'expected_available' => $exp['seats'],
                        'actual_available' => (int) ($actual['seats'] ?? -1),
                        'expected_capacity' => $exp['capacity'],
                        'actual_capacity' => (int) ($actual['capacity'] ?? -1),
                        'occupied_missing_in_api' => $occMissing,
                        'occupied_extra_in_api' => $occExtra,
                        'pending_missing_in_api' => $penMissing,
                        'pending_extra_in_api' => $penExtra,
                    ];
                }
            }
        }

        return $this->makeCheckResult(
            5,
            'seat_status_matches_bookings',
            'สถานะที่นั่งที่ API seat-status ใช้ตรงกับข้อมูลการจอง',
            $violations,
            [
                'redis_status' => $redisState['status'],
                'api_status' => $apiState['status'],
            ]
        );
    }

    /**
     * ข้อ 6: ในการจองที่สำเร็จและไม่ได้ถูกยกเลิก ซึ่งสร้างในช่วงเวลาของรอบทดสอบ ต้องไม่มีที่นั่งเดียวกันซ้ำกัน
     * ไม่ว่าจะเป็นของคนละผู้ใช้หรือผู้ใช้คนเดียวกัน (การยกเลิกแล้วจองใหม่ไม่นับว่าซ้ำ)
     */
    private function check6NoDuplicateSeatsInTestWindow(
        int $concertId,
        Collection $zones,
        Collection $seats,
        Collection $allBookings,
        Collection $bookingSeats,
        Carbon $windowStart,
        Carbon $windowEnd
    ): array {
        $confirmedInWindow = $allBookings->filter(function ($b) use ($windowStart, $windowEnd) {
            return $b->status === Booking::STATUS_CONFIRMED
                && $this->isInWindow($b->booking_date, $windowStart, $windowEnd);
        });

        $grouped = [];
        foreach ($bookingSeats as $bs) {
            $booking = $confirmedInWindow->get($bs->bs_booking_id);
            if (! $booking) {
                continue;
            }
            $seat = $seats->get($bs->bs_seat_id);
            $zoneId = (int) ($bs->seat_zone_id ?? $booking->b_zone_id);
            $label = $seat ? $seat->label() : (string) $bs->seat_label_snapshot;
            $key = "{$concertId}:{$zoneId}:{$label}";

            $grouped[$key]['zone_id'] = $zoneId;
            $grouped[$key]['zone_name'] = (string) ($zones->get($zoneId)?->name ?? $booking->zone_name_snapshot);
            $grouped[$key]['seat_ids'][$bs->bs_seat_id] = (int) $bs->bs_seat_id;
            $grouped[$key]['seat'] = $label;
            $grouped[$key]['bookings'][$booking->b_id] = $booking;
        }

        $violations = [];
        foreach ($grouped as $item) {
            if (count($item['bookings']) <= 1) {
                continue;
            }
            $bList = array_values($item['bookings']);
            $userIds = array_map(fn ($b) => (int) $b->b_user_id, $bList);
            $violations[] = [
                'concert_id' => $concertId,
                'zone_id' => $item['zone_id'],
                'zone_name' => $item['zone_name'],
                'seat_ids' => array_values($item['seat_ids']),
                'seat' => $item['seat'],
                'count' => count($bList),
                'same_user' => count(array_unique($userIds)) === 1,
                'user_ids' => $userIds,
                'booking_ids' => array_map(fn ($b) => (int) $b->b_id, $bList),
                'booking_codes' => array_map(fn ($b) => (string) $b->booking_code, $bList),
                'booking_dates' => array_map(fn ($b) => (string) $b->booking_date, $bList),
            ];
        }

        return $this->makeCheckResult(
            6,
            'no_duplicate_seats_in_test_window',
            'การจองที่สำเร็จและไม่ถูกยกเลิกในช่วงทดสอบไม่มีที่นั่งซ้ำ (รวมผู้ใช้เดียวกันและคนละผู้ใช้)',
            $violations,
            [
                'confirmed_bookings_in_window' => $confirmedInWindow->count(),
            ]
        );
    }

    /**
     * อ่านสถานะล็อกใน Redis แบบอ่านอย่างเดียว (ไม่ลบหรือแก้ไข key ใด ๆ)
     */
    private function readRedisHolds(Collection $zones, bool $skip, int $nowTs): array
    {
        $base = [
            'status' => 'skipped',
            'error' => null,
            'active_seat_holds' => [],
            'seat_holds_by_owner' => [],
            'active_seat_hold_count' => 0,
            'lazy_expired_seat_count' => 0,
            'active_standing_holds' => [],
            'standing_holds_by_owner' => [],
            'active_standing_hold_count' => 0,
            'lazy_expired_standing_count' => 0,
        ];

        if ($skip) {
            return $base;
        }

        try {
            $redis = Redis::connection();
            // ทดสอบอ่านจริง (PING) เพื่อตรวจว่าเชื่อมต่อ Redis ได้
            $redis->ping();

            foreach ($zones as $zone) {
                $zoneId = (int) $zone->z_id;

                if ($zone->zone_type === Zone::TYPE_STANDING) {
                    $zKey = self::REDIS_KEY_PREFIX . 'standing:' . $zoneId;
                    $hKey = self::REDIS_KEY_PREFIX . 'standing-qty:' . $zoneId;

                    $allWithScores = $redis->zrangebyscore($zKey, '-inf', '+inf', ['withscores' => true]);
                    $qtyMap = $redis->hgetall($hKey) ?: [];

                    foreach ($this->normalizeZsetScores($allWithScores) as $owner => $score) {
                        if ($score <= $nowTs) {
                            $base['lazy_expired_standing_count']++;
                            continue;
                        }
                        $entry = [
                            'zone_id' => $zoneId,
                            'owner' => (string) $owner,
                            'quantity' => (int) ($qtyMap[$owner] ?? 0),
                            'expires_at' => (int) $score,
                        ];
                        $base['active_standing_holds'][] = $entry;
                        $base['standing_holds_by_owner'][(string) $owner][] = $entry;
                    }
                } else {
                    $zKey = self::REDIS_KEY_PREFIX . 'seat:' . $zoneId;
                    $hKey = self::REDIS_KEY_PREFIX . 'seat-owner:' . $zoneId;

                    $allWithScores = $redis->zrangebyscore($zKey, '-inf', '+inf', ['withscores' => true]);
                    $ownerMap = $redis->hgetall($hKey) ?: [];

                    foreach ($this->normalizeZsetScores($allWithScores) as $seatIdRaw => $score) {
                        if ($score <= $nowTs) {
                            $base['lazy_expired_seat_count']++;
                            continue;
                        }
                        $seatId = (int) $seatIdRaw;
                        $owner = isset($ownerMap[$seatIdRaw]) ? (string) $ownerMap[$seatIdRaw] : null;
                        $entry = [
                            'zone_id' => $zoneId,
                            'seat_id' => $seatId,
                            'owner' => $owner,
                            'expires_at' => (int) $score,
                        ];
                        $base['active_seat_holds'][] = $entry;
                        if ($owner !== null && $owner !== '') {
                            $base['seat_holds_by_owner'][$owner][] = $entry;
                        }
                    }
                }
            }

            $base['active_seat_hold_count'] = count($base['active_seat_holds']);
            $base['active_standing_hold_count'] = count($base['active_standing_holds']);
            $base['status'] = 'ok';

            return $base;
        } catch (Throwable $e) {
            $base['status'] = 'unavailable';
            $base['error'] = $e->getMessage();

            return $base;
        }
    }

    /**
     * รองรับผลลัพธ์ zrangebyscore ทั้งจาก phpredis (assoc array) และ predis (list of pairs)
     */
    private function normalizeZsetScores(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $key => $value) {
            if (is_array($value) && count($value) === 2) {
                $result[(string) $value[0]] = (float) $value[1];
            } else {
                $result[(string) $key] = (float) $value;
            }
        }

        return $result;
    }

    /**
     * เรียก API GET /concerts/{concertId}/seat-status แบบอ่านอย่างเดียว
     */
    private function fetchSeatStatusApi(string $baseUrl, int $concertId): array
    {
        $url = rtrim($baseUrl, '/') . "/concerts/{$concertId}/seat-status";
        try {
            $response = Http::acceptJson()->timeout(15)->get($url);
            if (! $response->successful()) {
                return [
                    'status' => 'error',
                    'url' => $url,
                    'zones' => [],
                    'error' => "HTTP {$response->status()}",
                ];
            }
            $json = $response->json();
            if (! is_array($json) || ! isset($json['zones']) || ! is_array($json['zones'])) {
                return [
                    'status' => 'error',
                    'url' => $url,
                    'zones' => [],
                    'error' => 'รูปแบบ JSON ไม่มีคีย์ zones',
                ];
            }

            return [
                'status' => 'ok',
                'url' => $url,
                'zones' => $json['zones'],
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'error',
                'url' => $url,
                'zones' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    private function isBookingActive(object $booking, Carbon $now): bool
    {
        if ($booking->status === Booking::STATUS_CONFIRMED) {
            return true;
        }
        if ($booking->status !== Booking::STATUS_PENDING_PAYMENT) {
            return false;
        }
        if ($booking->expiry_time === null) {
            return true;
        }

        return Carbon::parse($booking->expiry_time, config('app.timezone'))->gt($now);
    }

    private function isBookingExpiredInGrace(object $booking, Carbon $now, Carbon $graceCutoff): bool
    {
        if ($booking->status !== Booking::STATUS_PENDING_PAYMENT || $booking->expiry_time === null) {
            return false;
        }
        $expiry = Carbon::parse($booking->expiry_time, config('app.timezone'));

        return $expiry->lte($now) && $expiry->gt($graceCutoff);
    }

    private function isBookingOverdue(object $booking, Carbon $graceCutoff): bool
    {
        if ($booking->status !== Booking::STATUS_PENDING_PAYMENT || $booking->expiry_time === null) {
            return false;
        }

        return Carbon::parse($booking->expiry_time, config('app.timezone'))->lte($graceCutoff);
    }

    private function isInWindow(?string $timestamp, Carbon $start, Carbon $end): bool
    {
        if ($timestamp === null || $timestamp === '') {
            return false;
        }
        $dt = Carbon::parse($timestamp, config('app.timezone'));

        return $dt->gte($start) && $dt->lte($end);
    }

    private function resolveSeatLabel(object $bookingSeat, Collection $seats): string
    {
        $seat = $seats->get($bookingSeat->bs_seat_id);

        return $seat ? $seat->label() : (string) $bookingSeat->seat_label_snapshot;
    }

    private function makeCheckResult(int $number, string $key, string $title, array $violations, array $meta = []): array
    {
        return [
            'number' => $number,
            'key' => $key,
            'title' => $title,
            'status' => count($violations) === 0 ? 'PASS' : 'FAIL',
            'violation_count' => count($violations),
            'meta' => $meta,
            'violations' => $violations,
        ];
    }

    /**
     * บันทึกผลลง reports/ ทั้งไฟล์ JSON และ TXT (ไม่แตะฐานข้อมูล)
     */
    private function writeReportFiles(array $report, int $concertId, Carbon $now): array
    {
        $reportDirOption = (string) $this->option('report-dir');
        $reportDir = $this->isAbsolutePath($reportDirOption) ? $reportDirOption : base_path($reportDirOption);

        if (! is_dir($reportDir)) {
            mkdir($reportDir, 0775, true);
        }

        $labelRaw = trim((string) ($this->option('label') ?? ''));
        $labelPart = $labelRaw !== '' ? '_' . preg_replace('/[^a-zA-Z0-9_-]+/', '_', $labelRaw) : '';
        $timestamp = $now->format('Ymd_His');
        $baseName = "seat_audit_concert{$concertId}{$labelPart}_{$timestamp}";

        $jsonPath = rtrim($reportDir, '/\\') . DIRECTORY_SEPARATOR . $baseName . '.json';
        $txtPath = rtrim($reportDir, '/\\') . DIRECTORY_SEPARATOR . $baseName . '.txt';

        file_put_contents(
            $jsonPath,
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL
        );

        file_put_contents($txtPath, $this->formatTextReport($report));

        return ['json' => $jsonPath, 'txt' => $txtPath];
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    private function formatTextReport(array $report): string
    {
        $lines = [
            '========================================',
            'Seat Integrity Audit Report (READ-ONLY)',
            '========================================',
            "Concert     : #{$report['concert_id']} {$report['concert_name']}",
            "Window      : {$report['window']['start']} -> {$report['window']['end']}",
            "Checked At  : {$report['generated_at']}",
            "Grace       : {$report['grace_seconds']}s (cutoff: {$report['grace_cutoff']})",
            "Redis       : {$report['redis']['status']}" . ($report['redis']['error'] ? " ({$report['redis']['error']})" : ''),
            "API         : {$report['api']['status']}" . ($report['api']['url'] ? " ({$report['api']['url']})" : ''),
            "Overall     : {$report['overall_status']}",
            '',
            'Checks:',
        ];

        foreach ($report['checks'] as $check) {
            $lines[] = sprintf(
                '  [%s] %d. %s — violations: %d',
                $check['status'],
                $check['number'],
                $check['title'],
                $check['violation_count']
            );
            foreach (array_slice($check['violations'], 0, 50) as $violation) {
                $lines[] = '      - ' . json_encode($violation, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if ($check['violation_count'] > 50) {
                $remaining = $check['violation_count'] - 50;
                $lines[] = "      ... และอีก {$remaining} รายการ (ดูทั้งหมดในไฟล์ JSON)";
            }
        }

        if ($report['limitations'] !== []) {
            $lines[] = '';
            $lines[] = 'Limitations / Warnings:';
            foreach ($report['limitations'] as $note) {
                $lines[] = "  - {$note}";
            }
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function renderSummary(array $report, array $savedPaths): void
    {
        $this->line('========================================');
        $this->info("Seat Integrity Audit — Concert #{$report['concert_id']} ({$report['concert_name']})");
        $this->line("Window : {$report['window']['start']} -> {$report['window']['end']}");
        $this->line("Grace  : {$report['grace_seconds']}s | Redis: {$report['redis']['status']} | API: {$report['api']['status']}");
        $this->line('========================================');

        foreach ($report['checks'] as $check) {
            $badge = $check['status'] === 'PASS' ? '<info>PASS</info>' : '<error>FAIL</error>';
            $this->line(sprintf(
                '[%s] %d. %s (violations: %d)',
                $badge,
                $check['number'],
                $check['title'],
                $check['violation_count']
            ));
            foreach (array_slice($check['violations'], 0, 10) as $violation) {
                $this->line('    - ' . json_encode($violation, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            if ($check['violation_count'] > 10) {
                $remaining = $check['violation_count'] - 10;
                $this->line("    ... และอีก {$remaining} รายการ (ดูทั้งหมดใน {$savedPaths['json']})");
            }
        }

        if ($report['limitations'] !== []) {
            $this->newLine();
            $this->warn('ข้อจำกัด / คำเตือน:');
            foreach ($report['limitations'] as $note) {
                $this->warn("  - {$note}");
            }
        }

        $this->newLine();
        $overallLine = "Overall: {$report['overall_status']} | Report JSON: {$savedPaths['json']} | TXT: {$savedPaths['txt']}";
        if ($report['overall_status'] === 'PASS') {
            $this->info($overallLine);
        } else {
            $this->error($overallLine);
        }
    }
}
