<?php

namespace Database\Seeders;

use App\Models\Concert;
use App\Services\PublicCodeGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    private array $ticketSequences = [];

    public function run(): void
    {
        $this->truncateSchema();

        DB::transaction(function (): void {
            $now = now();

            $northstar = DB::table('organization')->insertGetId([
                'name' => 'Northstar Live Co.',
                'created_at' => $now,
            ]);
            $cityStage = DB::table('organization')->insertGetId([
                'name' => 'City Stage Events',
                'created_at' => $now,
            ]);

            $adminId = $this->createUser('admin@v360.test', 'ADMIN', 'admin', null, null, 'System', 'Admin');
            $organizerId = $this->createUser('organizer@v360.test', 'ORGANIZER', 'northstar-organizer', $northstar, null, 'Narin', 'Organizer');
            $cityOrganizerId = $this->createUser('city@v360.test', 'ORGANIZER', 'city-organizer', $cityStage, null, 'Mali', 'Organizer');
            $staffOneId = $this->createUser('staff1@v360.test', 'STAFF', 'gate-staff-1', $northstar, $organizerId, 'Siri', 'Staff');
            $staffTwoId = $this->createUser('staff2@v360.test', 'STAFF', 'gate-staff-2', $cityStage, $cityOrganizerId, 'Kiet', 'Staff');
            $userOneId = $this->createUser('user1@example.com', 'USER', null, null, null, 'Suda', 'Saengdao', '0812345001');
            $userTwoId = $this->createUser('user2@example.com', 'USER', null, null, null, 'Wichai', 'Rungrueang', '0812345002');
            $userThreeId = $this->createUser('user3@example.com', 'USER', null, null, null, 'Pimchanok', 'Srisuk', '0812345003');

            $demoConcertId = $this->createConcert(
                $northstar,
                'v3.6 Demo Concert',
                'Test Artist',
                'Bangkok Test Hall',
                'C000036',
                'ON_SALE',
                $now->copy()->addDays(9)
            );
            $cityConcertId = $this->createConcert(
                $cityStage,
                'Acoustic Garden Live',
                'Mali & The Moon',
                'Riverside Arts Hall',
                'C000037',
                'ON_SALE',
                $now->copy()->addDays(20)
            );
            $upcomingConcertId = $this->createConcert(
                $northstar,
                'New Year Countdown Sessions',
                'City Lights Collective',
                'Central Garden Stage',
                'C000038',
                'SCHEDULED',
                $now->copy()->addDays(40)
            );
            $completedConcertId = $this->createConcert(
                $cityStage,
                'Winter Echoes',
                'The Quiet Signals',
                'Old Town Theatre',
                'C000039',
                'COMPLETED',
                $now->copy()->subDays(5)
            );

            $vipZoneId = $this->createSeatedZone($demoConcertId, 'VIP', 3600, 'A', 1, 3, 4, '#F59E0B');
            $standardZoneId = $this->createSeatedZone($demoConcertId, 'Standard', 1800, 'D', 1, 4, 6, '#3B82F6');
            $standingZoneId = $this->createStandingZone($demoConcertId, 'Standing', 900, 300, '#10B981');
            $acousticZoneId = $this->createSeatedZone($cityConcertId, 'Reserved', 2200, 'A', 1, 3, 6, '#8B5CF6');
            $countdownZoneId = $this->createStandingZone($upcomingConcertId, 'General Admission', 1200, 1000, '#EC4899');
            $completedZoneId = $this->createSeatedZone($completedConcertId, 'Main Floor', 1500, 'A', 1, 3, 6, '#64748B');

            DB::table('staff_concert')->insert([
                ['sc_staff_id' => $staffOneId, 'sc_concert_id' => $demoConcertId, 'status' => 1],
                ['sc_staff_id' => $staffOneId, 'sc_concert_id' => $cityConcertId, 'status' => 1],
                ['sc_staff_id' => $staffTwoId, 'sc_concert_id' => $completedConcertId, 'status' => 1],
            ]);

            $vipSeats = $this->seatIds($vipZoneId, 2);
            $paidBookingId = $this->createBooking($userOneId, $vipZoneId, $vipSeats, 2, 'CONFIRMED', $now->copy()->subHours(3));
            $paidAttemptId = $this->createPayment($paidBookingId, 'SUCCEEDED', [
                ['method' => 'CREDIT_CARD', 'status' => 'COMPLETED', 'transaction' => 'txn_demo_card_001'],
            ], $now->copy()->subHours(3));
            $this->createOrderAndTickets($paidBookingId, $paidAttemptId, $vipSeats, $staffOneId, true);
            $this->recordWebhook($paidAttemptId, 'payment_intent.succeeded', 'txn_demo_card_001');

            $heldSeats = $this->seatIds($standardZoneId, 2);
            $pendingBookingId = $this->createBooking($userTwoId, $standardZoneId, $heldSeats, 2, 'PENDING_PAYMENT', $now->copy()->subMinutes(4));
            $pendingAttemptId = $this->createPayment($pendingBookingId, 'REQUIRES_PAYMENT_METHOD', [
                ['method' => 'PROMPTPAY', 'status' => 'PENDING', 'transaction' => null],
            ], $now->copy()->subMinutes(4));
            $this->recordWebhook($pendingAttemptId, 'payment_intent.processing', null, false);

            $standingBookingId = $this->createBooking($userTwoId, $standingZoneId, [], 3, 'CONFIRMED', $now->copy()->subDays(1));
            $standingAttemptId = $this->createPayment($standingBookingId, 'SUCCEEDED', [
                ['method' => 'CREDIT_CARD', 'status' => 'FAILED', 'transaction' => 'txn_demo_retry_failed', 'failure' => 'CARD_DECLINED'],
                ['method' => 'PROMPTPAY', 'status' => 'COMPLETED', 'transaction' => 'txn_demo_retry_success'],
            ], $now->copy()->subDays(1));
            $this->createOrderAndTickets($standingBookingId, $standingAttemptId, [], $staffOneId, false, 3);
            $this->recordWebhook($standingAttemptId, 'payment_intent.succeeded', 'txn_demo_retry_success');

            $cancelledSeat = $this->seatIds($vipZoneId, 1, 3);
            $cancelledBookingId = $this->createBooking($userThreeId, $vipZoneId, $cancelledSeat, 1, 'CANCELLED', $now->copy()->subDays(2));
            $cancelledAttemptId = $this->createPayment($cancelledBookingId, 'CANCELLED', [
                ['method' => 'CREDIT_CARD', 'status' => 'FAILED', 'transaction' => 'txn_demo_cancelled', 'failure' => 'PAYMENT_CANCELLED'],
            ], $now->copy()->subDays(2));
            $this->recordWebhook($cancelledAttemptId, 'payment_intent.canceled', 'txn_demo_cancelled');

            $expiredBookingId = $this->createBooking($userThreeId, $countdownZoneId, [], 2, 'EXPIRED', $now->copy()->subDays(1));
            $expiredAttemptId = $this->createPayment($expiredBookingId, 'CANCELLED', [
                ['method' => 'PROMPTPAY', 'status' => 'EXPIRED', 'transaction' => null, 'failure' => 'PAYMENT_WINDOW_EXPIRED'],
            ], $now->copy()->subDays(1));
            $this->recordWebhook($expiredAttemptId, 'payment_intent.canceled', null);

            $completedSeats = $this->seatIds($completedZoneId, 1);
            $historyBookingId = $this->createBooking($userOneId, $completedZoneId, $completedSeats, 1, 'CONFIRMED', $now->copy()->subDays(6));
            $historyAttemptId = $this->createPayment($historyBookingId, 'SUCCEEDED', [
                ['method' => 'PROMPTPAY', 'status' => 'COMPLETED', 'transaction' => 'txn_demo_history_001'],
            ], $now->copy()->subDays(6));
            $this->createOrderAndTickets($historyBookingId, $historyAttemptId, $completedSeats, $staffTwoId, true);
            $this->recordWebhook($historyAttemptId, 'payment_intent.succeeded', 'txn_demo_history_001');

            $anomalyId = DB::table('system_anomaly')->insertGetId([
                'sa_booking_id' => $pendingBookingId,
                'sa_managed_by_admin_id' => null,
                'type' => 'SEAT_HOARDING_ABUSE',
                'message' => 'Demo alert: payment is still pending while seats are held.',
                'status' => 'UNRESOLVED',
                'anomaly_code' => $this->nextCodeForBooking('ERR', $pendingBookingId),
                'detected_at' => $now->copy()->subMinutes(2),
                'sa_caused_by_user_id' => $userTwoId,
            ]);
            DB::table('anomaly_attachment')->insert([
                'aa_anomaly_id' => $anomalyId,
                'file_path' => 'demo/anomalies/pending-payment.txt',
                'created_at' => $now->copy()->subMinutes(2),
            ]);
            DB::table('system_anomaly')->insert([
                'sa_booking_id' => $cancelledBookingId,
                'sa_managed_by_admin_id' => $adminId,
                'type' => 'PAYMENT_AMOUNT_MISMATCH',
                'message' => 'Demo alert: a mismatched payment was reviewed and resolved.',
                'status' => 'RESOLVED',
                'resolved_at' => $now->copy()->subDays(2)->addMinutes(10),
                'acked_at' => $now->copy()->subDays(2)->addMinutes(2),
                'resolve_reason' => 'Demo record closed after the provider event was reconciled.',
                'anomaly_code' => $this->nextCodeForBooking('ERR', $cancelledBookingId),
                'detected_at' => $now->copy()->subDays(2),
                'sa_caused_by_user_id' => $userThreeId,
            ]);

            foreach ([
                [$adminId, 'Authentication', ['action' => 'demo_admin_login']],
                [$organizerId, 'ConcertManagement', ['action' => 'demo_concert_created', 'concert_id' => $demoConcertId]],
                [$userOneId, 'BookingAndPaymentTransaction', ['action' => 'demo_order_paid', 'booking_id' => $paidBookingId]],
                [$staffOneId, 'TicketValidationAndReissue', ['action' => 'demo_ticket_checked_in']],
                [$adminId, 'SystemAnomalyAndFraud', ['action' => 'demo_anomaly_reviewed']],
            ] as [$userId, $type, $metadata]) {
                DB::table('audit_log')->insert([
                    'al_user_id' => $userId,
                    'type' => $type,
                    'created_at' => $now->copy()->subMinutes(random_int(1, 500)),
                    'ip_address' => '192.0.2.' . random_int(1, 254),
                    'metadata_details' => json_encode($metadata),
                ]);
            }
        });

        $this->command?->info('Seeded v3.6.0 demo data for concerts, accounts, bookings, payments, tickets, and audit records.');
    }

    private function truncateSchema(): void
    {
        $tables = [
            'ticket_validation_log',
            'ticket',
            'staff_concert',
            'seat_lock_log',
            'user_order',
            'payment_webhook_receipt',
            'payment_attempt',
            'payment_intent',
            'booking_seat',
            'seat',
            'zone_inventory',
            'zone',
            'audit_log',
            'anomaly_attachment',
            'system_anomaly',
            'booking',
            'concert',
            'app_user',
            'organization',
        ];

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                }
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function createUser(
        string $email,
        string $role,
        ?string $username,
        ?int $organizationId,
        ?int $createdBy,
        string $firstName,
        string $lastName,
        ?string $phone = null
    ): int {
        return (int) DB::table('app_user')->insertGetId([
            'email' => $email,
            'password_hash' => Hash::make('Password123!'),
            'role' => $role,
            'account_status' => 1,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone,
            'username' => $username,
            'u_created_by_app_user_id' => $createdBy,
            'u_organization_id' => $organizationId,
        ]);
    }

    private function createConcert(
        int $organizationId,
        string $name,
        string $artist,
        string $venue,
        string $code,
        string $status,
        $eventDate
    ): int {
        return (int) DB::table('concert')->insertGetId([
            'c_organization_id' => $organizationId,
            'name' => $name,
            'artist' => $artist,
            'venue' => $venue,
            'event_datetime' => $eventDate,
            'description' => 'Fictional demo event for testing the v3.6.0 ticketing workflow.',
            'phone' => '0200000000',
            'email' => 'support@v360.test',
            'sale_start_datetime' => now()->copy()->subDays(30),
            'sale_end_datetime' => $eventDate->copy()->subDay(),
            'max_ticket_per_order' => 6,
            'status' => $status,
            'concert_code' => $code,
        ]);
    }

    private function createSeatedZone(
        int $concertId,
        string $name,
        float $price,
        string $firstRow,
        int $firstSeat,
        int $rowCount,
        int $seatsPerRow,
        string $color
    ): int {
        $zoneId = (int) DB::table('zone')->insertGetId([
            'z_concert_id' => $concertId,
            'name' => $name,
            'zone_type' => 'SEATED',
            'price' => $price,
            'capacity' => $rowCount * $seatsPerRow,
            'total_rows' => $rowCount,
            'seats_per_row' => $seatsPerRow,
            'seat_number_start' => $firstSeat,
            'row_alphabet_start' => $firstRow,
            'color' => $color,
        ]);

        $seats = [];
        for ($rowOffset = 0; $rowOffset < $rowCount; $rowOffset++) {
            for ($number = $firstSeat; $number < $firstSeat + $seatsPerRow; $number++) {
                $seats[] = [
                    's_zone_id' => $zoneId,
                    'row' => chr(ord($firstRow) + $rowOffset),
                    'number' => $number,
                    'seat_booking_status' => 'AVAILABLE',
                    'seat_status' => 'AVAILABLE',
                ];
            }
        }
        DB::table('seat')->insert($seats);

        return $zoneId;
    }

    private function createStandingZone(int $concertId, string $name, float $price, int $capacity, string $color): int
    {
        $zoneId = (int) DB::table('zone')->insertGetId([
            'z_concert_id' => $concertId,
            'name' => $name,
            'zone_type' => 'STANDING',
            'price' => $price,
            'capacity' => $capacity,
            'color' => $color,
        ]);
        DB::table('zone_inventory')->insert(['zi_zone_id' => $zoneId, 'held' => 0, 'sold' => 0]);

        return $zoneId;
    }

    private function seatIds(int $zoneId, int $quantity, int $startNumber = 1): array
    {
        return DB::table('seat')
            ->where('s_zone_id', $zoneId)
            ->where('number', '>=', $startNumber)
            ->orderBy('row')
            ->orderBy('number')
            ->limit($quantity)
            ->pluck('s_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function createBooking(
        int $userId,
        int $zoneId,
        array $seatIds,
        int $quantity,
        string $status,
        $bookedAt
    ): int {
        $zone = DB::table('zone')->where('z_id', $zoneId)->first();
        $concert = Concert::query()->findOrFail($zone->z_concert_id);
        $isStanding = $zone->zone_type === 'STANDING';
        $publicCodes = app(PublicCodeGenerator::class);
        $bookingId = (int) DB::table('booking')->insertGetId([
            'b_user_id' => $userId,
            'b_zone_id' => $zoneId,
            'booking_date' => $bookedAt,
            'total_amount' => $zone->price * $quantity,
            'status' => $status,
            'expiry_time' => $status === 'PENDING_PAYMENT' ? now()->addMinutes(11) : ($status === 'EXPIRED' ? $bookedAt->copy()->addMinutes(15) : null),
            'booking_code' => $publicCodes->next('BKK', $concert),
            'order_code_reserved' => $publicCodes->next('ORD', $concert),
            'zone_price_snapshot' => $zone->price,
            'zone_name_snapshot' => $zone->name,
            'standing_quantity' => $isStanding ? $quantity : null,
        ]);

        foreach ($seatIds as $seatId) {
            $seat = DB::table('seat')->where('s_id', $seatId)->first();
            DB::table('booking_seat')->insert([
                'bs_booking_id' => $bookingId,
                'bs_seat_id' => $seatId,
                'seat_label_snapshot' => $seat->row . $seat->number,
            ]);
            DB::table('seat')->where('s_id', $seatId)->update([
                'seat_booking_status' => $status === 'CONFIRMED'
                    ? 'SOLD'
                    : ($status === 'PENDING_PAYMENT' ? 'LOCKED' : 'AVAILABLE'),
            ]);

            DB::table('seat_lock_log')->insert([
                'sll_booking_id' => $bookingId,
                'sll_seat_id' => $seatId,
                'locked_at' => $bookedAt,
                'expires_at' => $bookedAt->copy()->addMinutes(15),
                'released_at' => in_array($status, ['CANCELLED', 'EXPIRED'], true) ? $bookedAt->copy()->addMinutes(15) : null,
                'sold_at' => $status === 'CONFIRMED' ? $bookedAt->copy()->addMinutes(5) : null,
            ]);
        }

        if ($isStanding && $status === 'PENDING_PAYMENT') {
            DB::table('zone_inventory')->where('zi_zone_id', $zoneId)->increment('held', $quantity);
        }
        if ($isStanding && $status === 'CONFIRMED') {
            DB::table('zone_inventory')->where('zi_zone_id', $zoneId)->increment('sold', $quantity);
        }

        return $bookingId;
    }

    private function createPayment(int $bookingId, string $intentStatus, array $attempts, $createdAt): int
    {
        $booking = DB::table('booking')->where('b_id', $bookingId)->first();
        $intentId = (int) DB::table('payment_intent')->insertGetId([
            'pi_booking_id' => $bookingId,
            'amount' => $booking->total_amount,
            'currency' => 'THB',
            'status' => $intentStatus,
            'order_code' => $booking->order_code_reserved,
            'provider_payment_intent_id' => 'pi_demo_' . strtolower(Str::random(12)),
            'metadata' => json_encode(['demo' => true]),
            'created_at' => $createdAt,
        ]);

        $successfulAttemptId = null;
        foreach ($attempts as $index => $attempt) {
            $attemptId = (int) DB::table('payment_attempt')->insertGetId([
                'pa_payment_intent_id' => $intentId,
                'attempt_number' => $index + 1,
                'method' => $attempt['method'],
                'amount' => $booking->total_amount,
                'currency' => 'THB',
                'status' => $attempt['status'],
                'provider' => 'paymock',
                'provider_transaction_id' => $attempt['transaction'],
                'idempotency_key' => 'idem_demo_' . strtolower(Str::random(20)),
                'failure_code' => $attempt['failure'] ?? null,
                'gateway_snapshot' => json_encode(['demo' => true, 'outcome' => $attempt['status']]),
                'expires_at' => $attempt['status'] === 'PENDING' ? now()->addMinutes(10) : null,
                'paid_at' => $attempt['status'] === 'COMPLETED' ? $createdAt->copy()->addMinutes(5) : null,
                'created_at' => $createdAt->copy()->addMinutes($index),
            ]);
            if ($attempt['status'] === 'COMPLETED') {
                $successfulAttemptId = $attemptId;
            }
        }

        if ($successfulAttemptId !== null) {
            DB::table('payment_intent')->where('pi_id', $intentId)->update(['succeeded_attempt_id' => $successfulAttemptId]);
        }

        return $successfulAttemptId ?? $attemptId;
    }

    private function createOrderAndTickets(
        int $bookingId,
        int $attemptId,
        array $seatIds,
        int $staffId,
        bool $checkInFirstTicket,
        ?int $standingQuantity = null
    ): void {
        $booking = DB::table('booking')->where('b_id', $bookingId)->first();
        $zone = DB::table('zone')->where('z_id', $booking->b_zone_id)->first();
        $concert = DB::table('concert')->where('c_id', $zone->z_concert_id)->first();
        $organization = DB::table('organization')->where('org_id', $concert->c_organization_id)->first();
        $user = DB::table('app_user')->where('u_id', $booking->b_user_id)->first();
        $quantity = $standingQuantity ?? count($seatIds);

        DB::table('user_order')->insert([
            'uo_booking_id' => $bookingId,
            'uo_payment_attempt_id' => $attemptId,
            'order_date' => $booking->booking_date,
            'order_code' => $booking->order_code_reserved,
            'concert_name_snapshot' => $concert->name,
            'artist_snapshot' => $concert->artist,
            'venue_snapshot' => $concert->venue,
            'event_datetime_snapshot' => $concert->event_datetime,
            'organization_name_snapshot' => $organization->name,
            'user_firstname_snapshot' => $user->first_name,
            'user_lastname_snapshot' => $user->last_name,
            'user_phone_snapshot' => $user->phone,
            'user_email_snapshot' => $user->email,
            'zone_name_snapshot' => $booking->zone_name_snapshot,
            'unit_price_snapshot' => $booking->zone_price_snapshot,
            'total_amount_snapshot' => $booking->total_amount,
            'quantity' => $quantity,
        ]);

        for ($slot = 1; $slot <= $quantity; $slot++) {
            $seatId = $seatIds[$slot - 1] ?? null;
            $seat = $seatId === null ? null : DB::table('seat')->where('s_id', $seatId)->first();
            $checkedIn = $checkInFirstTicket && $slot === 1;
            $ticketId = (int) DB::table('ticket')->insertGetId([
                't_booking_id' => $bookingId,
                't_zone_id' => $booking->b_zone_id,
                't_seat_id' => $seatId,
                'qr_code' => hash('sha256', Str::uuid() . config('app.key')),
                'is_used' => $checkedIn ? 1 : 0,
                'ticket_code' => $this->ticketCode($concert->concert_code),
                'seat_label_snapshot' => $seat === null ? 'Standing ' . $slot : $seat->row . $seat->number,
                'status' => 'valid',
                'slot_no' => $slot,
            ]);

            if ($checkedIn) {
                DB::table('seat')->where('s_id', $seatId)->update(['seat_booking_status' => 'CheckedIn']);
                DB::table('ticket_validation_log')->insert([
                    'tvl_ticket_id' => $ticketId,
                    'tvl_staff_id' => $staffId,
                    'validation_time' => now()->subHours(1),
                    'result' => 1,
                ]);
            }
        }
    }

    private function recordWebhook(int $attemptId, string $eventType, ?string $transactionId, bool $processed = true): void
    {
        DB::table('payment_webhook_receipt')->insert([
            'event_id' => 'evt_demo_' . strtolower(Str::random(20)),
            'event_type' => $eventType,
            'pwr_attempt_id' => $attemptId,
            'provider_transaction_id' => $transactionId,
            'received_at' => now()->subMinutes(1),
            'processed_at' => $processed ? now() : null,
        ]);
    }

    private function ticketCode(string $concertCode): string
    {
        $concertCode = Concert::normalizePublicCode($concertCode);
        $this->ticketSequences[$concertCode] = ($this->ticketSequences[$concertCode] ?? 0) + 1;

        return 'TKT-' . $concertCode . '-' . str_pad((string) $this->ticketSequences[$concertCode], 6, '0', STR_PAD_LEFT);
    }

    private function nextCodeForBooking(string $type, int $bookingId): string
    {
        $concertId = DB::table('booking')
            ->join('zone', 'zone.z_id', '=', 'booking.b_zone_id')
            ->where('booking.b_id', $bookingId)
            ->value('zone.z_concert_id');

        return app(PublicCodeGenerator::class)->next($type, Concert::query()->findOrFail($concertId));
    }
}
