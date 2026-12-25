<?php

namespace Tests\Feature;

use App\Console\Commands\VerifySeatIntegrityCommand;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VerifySeatIntegrityCommandTest extends TestCase
{
    private string $reportDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reportDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'seat_audit_test_' . uniqid();
        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        if (is_dir($this->reportDir)) {
            foreach (glob($this->reportDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->reportDir);
        }

        parent::tearDown();
    }

    private function createMinimalSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('organization', function (Blueprint $t) {
            $t->increments('org_id');
            $t->string('name');
        });
        Schema::create('app_user', function (Blueprint $t) {
            $t->increments('u_id');
            $t->string('email')->nullable();
            $t->string('role')->default('USER');
            $t->tinyInteger('account_status')->default(1);
        });
        Schema::create('concert', function (Blueprint $t) {
            $t->increments('c_id');
            $t->integer('c_organization_id');
            $t->string('name');
            $t->string('artist');
            $t->string('venue');
            $t->string('status')->default('ON_SALE');
            $t->string('concert_code')->unique();
            $t->dateTime('deleted_at')->nullable();
        });
        Schema::create('zone', function (Blueprint $t) {
            $t->increments('z_id');
            $t->integer('z_concert_id');
            $t->string('name');
            $t->string('zone_type')->default('SEATED');
            $t->decimal('price', 12, 2)->default(1000);
            $t->integer('capacity')->default(10);
        });
        Schema::create('seat', function (Blueprint $t) {
            $t->increments('s_id');
            $t->integer('s_zone_id');
            $t->string('row')->nullable();
            $t->integer('number')->nullable();
            $t->string('seat_booking_status')->default('AVAILABLE');
            $t->string('seat_status')->default('AVAILABLE');
        });
        Schema::create('zone_inventory', function (Blueprint $t) {
            $t->integer('zi_zone_id')->primary();
            $t->integer('held')->default(0);
            $t->integer('sold')->default(0);
        });
        Schema::create('booking', function (Blueprint $t) {
            $t->increments('b_id');
            $t->integer('b_user_id');
            $t->integer('b_zone_id');
            $t->dateTime('booking_date');
            $t->decimal('total_amount', 12, 2);
            $t->string('status');
            $t->dateTime('expiry_time')->nullable();
            $t->string('booking_code')->unique();
            $t->string('order_code_reserved')->unique();
            $t->decimal('zone_price_snapshot', 12, 2);
            $t->string('zone_name_snapshot');
            $t->integer('standing_quantity')->nullable();
        });
        Schema::create('booking_seat', function (Blueprint $t) {
            $t->integer('bs_booking_id');
            $t->integer('bs_seat_id');
            $t->string('seat_label_snapshot');
            $t->primary(['bs_booking_id', 'bs_seat_id']);
        });
        Schema::create('seat_lock_log', function (Blueprint $t) {
            $t->increments('sll_id');
            $t->integer('sll_booking_id');
            $t->integer('sll_seat_id');
            $t->dateTime('locked_at');
            $t->dateTime('expires_at')->nullable();
            $t->dateTime('released_at')->nullable();
            $t->dateTime('sold_at')->nullable();
        });
        Schema::create('payment_intent', function (Blueprint $t) {
            $t->increments('pi_id');
            $t->integer('pi_booking_id')->unique();
            $t->decimal('amount', 12, 2);
            $t->string('currency')->default('THB');
            $t->string('status');
            $t->string('order_code')->unique();
            $t->integer('succeeded_attempt_id')->nullable();
        });
        Schema::create('payment_attempt', function (Blueprint $t) {
            $t->increments('pa_id');
            $t->integer('pa_payment_intent_id');
            $t->integer('attempt_number');
            $t->string('method')->default('CREDIT_CARD');
            $t->decimal('amount', 12, 2);
            $t->string('currency')->default('THB');
            $t->string('status');
            $t->string('provider')->default('paymock');
            $t->dateTime('expires_at')->nullable();
            $t->dateTime('paid_at')->nullable();
        });
        Schema::create('user_order', function (Blueprint $t) {
            $t->increments('uo_id');
            $t->integer('uo_booking_id')->unique();
            $t->integer('uo_payment_attempt_id')->unique();
            $t->dateTime('order_date');
            $t->string('order_code')->unique();
            $t->integer('quantity');
        });
        Schema::create('ticket', function (Blueprint $t) {
            $t->increments('t_id');
            $t->integer('t_booking_id');
            $t->integer('t_zone_id');
            $t->integer('t_seat_id')->nullable();
            $t->string('qr_code')->unique();
            $t->boolean('is_used')->default(false);
            $t->string('ticket_code')->unique();
            $t->string('seat_label_snapshot')->nullable();
            $t->string('status')->default('valid');
            $t->dateTime('voided_at')->nullable();
            $t->integer('t_replaced_by_ticket_id')->nullable();
            $t->integer('slot_no');
        });
    }

    private function seedBaseConcert(): array
    {
        DB::table('organization')->insert(['org_id' => 1, 'name' => 'Org 1']);
        DB::table('app_user')->insert([
            ['u_id' => 1, 'email' => 'u1@test.local', 'role' => 'USER'],
            ['u_id' => 2, 'email' => 'u2@test.local', 'role' => 'USER'],
        ]);
        DB::table('concert')->insert([
            'c_id' => 10,
            'c_organization_id' => 1,
            'name' => 'Test Concert',
            'artist' => 'Artist',
            'venue' => 'Hall',
            'status' => 'ON_SALE',
            'concert_code' => 'C000010',
        ]);
        DB::table('zone')->insert([
            ['z_id' => 1, 'z_concert_id' => 10, 'name' => 'A', 'zone_type' => 'SEATED', 'price' => 1000, 'capacity' => 4],
            ['z_id' => 2, 'z_concert_id' => 10, 'name' => 'GA', 'zone_type' => 'STANDING', 'price' => 500, 'capacity' => 100],
        ]);
        DB::table('seat')->insert([
            ['s_id' => 101, 's_zone_id' => 1, 'row' => 'A', 'number' => 1, 'seat_booking_status' => 'AVAILABLE', 'seat_status' => 'AVAILABLE'],
            ['s_id' => 102, 's_zone_id' => 1, 'row' => 'A', 'number' => 2, 'seat_booking_status' => 'AVAILABLE', 'seat_status' => 'AVAILABLE'],
            ['s_id' => 103, 's_zone_id' => 1, 'row' => 'A', 'number' => 3, 'seat_booking_status' => 'AVAILABLE', 'seat_status' => 'AVAILABLE'],
            ['s_id' => 104, 's_zone_id' => 1, 'row' => 'A', 'number' => 4, 'seat_booking_status' => 'AVAILABLE', 'seat_status' => 'AVAILABLE'],
        ]);
        DB::table('zone_inventory')->insert(['zi_zone_id' => 2, 'held' => 0, 'sold' => 0]);

        return ['concert_id' => 10, 'zone_id' => 1, 'standing_zone_id' => 2];
    }

    private function createConfirmedBooking(int $bId, int $userId, array $seatIds, string $bookingDate, int $zoneId = 1, bool $markSold = true): void
    {
        $qty = count($seatIds);
        $code = "BKG-TEST-{$bId}";
        $orderCode = "ORD-C000010-0000{$bId}";

        DB::table('booking')->insert([
            'b_id' => $bId,
            'b_user_id' => $userId,
            'b_zone_id' => $zoneId,
            'booking_date' => $bookingDate,
            'total_amount' => $qty * 1000,
            'status' => 'CONFIRMED',
            'expiry_time' => now()->addMinutes(10)->toDateTimeString(),
            'booking_code' => $code,
            'order_code_reserved' => $orderCode,
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot' => 'A',
        ]);
        DB::table('payment_intent')->insert([
            'pi_id' => $bId,
            'pi_booking_id' => $bId,
            'amount' => $qty * 1000 + 30,
            'status' => 'SUCCEEDED',
            'order_code' => $orderCode,
            'succeeded_attempt_id' => $bId,
        ]);
        DB::table('payment_attempt')->insert([
            'pa_id' => $bId,
            'pa_payment_intent_id' => $bId,
            'attempt_number' => 1,
            'amount' => $qty * 1000 + 30,
            'status' => 'COMPLETED',
            'paid_at' => $bookingDate,
        ]);
        DB::table('user_order')->insert([
            'uo_id' => $bId,
            'uo_booking_id' => $bId,
            'uo_payment_attempt_id' => $bId,
            'order_date' => $bookingDate,
            'order_code' => $orderCode,
            'quantity' => $qty,
        ]);

        foreach ($seatIds as $idx => $seatId) {
            $seat = DB::table('seat')->where('s_id', $seatId)->first();
            $label = $seat->row . $seat->number;
            DB::table('booking_seat')->insert([
                'bs_booking_id' => $bId,
                'bs_seat_id' => $seatId,
                'seat_label_snapshot' => $label,
            ]);
            DB::table('seat_lock_log')->insert([
                'sll_booking_id' => $bId,
                'sll_seat_id' => $seatId,
                'locked_at' => $bookingDate,
                'expires_at' => now()->addMinutes(10)->toDateTimeString(),
                'sold_at' => $bookingDate,
            ]);
            DB::table('ticket')->insert([
                't_booking_id' => $bId,
                't_zone_id' => $zoneId,
                't_seat_id' => $seatId,
                'qr_code' => "qr-{$bId}-{$seatId}",
                'ticket_code' => "TKT-{$bId}-{$seatId}",
                'seat_label_snapshot' => $label,
                'status' => 'valid',
                'slot_no' => $idx + 1,
            ]);
            if ($markSold) {
                DB::table('seat')->where('s_id', $seatId)->update(['seat_booking_status' => 'SOLD']);
            }
        }
    }

    private function loadLatestReport(): array
    {
        $files = glob($this->reportDir . DIRECTORY_SEPARATOR . 'seat_audit_*.json');
        $this->assertNotEmpty($files, 'Expected JSON report file to be created');
        rsort($files);

        return json_decode((string) file_get_contents($files[0]), true);
    }

    public function test_clean_data_including_cancel_rebook_passes_and_is_read_only(): void
    {
        $this->seedBaseConcert();
        $start = now()->subMinutes(10)->toDateTimeString();
        $end = now()->addMinutes(1)->toDateTimeString();

        // Booking 1: CANCELLED on A1 (already released)
        DB::table('booking')->insert([
            'b_id' => 1,
            'b_user_id' => 1,
            'b_zone_id' => 1,
            'booking_date' => now()->subMinutes(8)->toDateTimeString(),
            'total_amount' => 1000,
            'status' => 'CANCELLED',
            'expiry_time' => now()->addMinutes(2)->toDateTimeString(),
            'booking_code' => 'BKG-CANCEL-1',
            'order_code_reserved' => 'ORD-C000010-000001',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot' => 'A',
        ]);
        DB::table('booking_seat')->insert(['bs_booking_id' => 1, 'bs_seat_id' => 101, 'seat_label_snapshot' => 'A1']);
        DB::table('seat_lock_log')->insert([
            'sll_booking_id' => 1,
            'sll_seat_id' => 101,
            'locked_at' => now()->subMinutes(8)->toDateTimeString(),
            'released_at' => now()->subMinutes(7)->toDateTimeString(),
        ]);

        // Booking 2: Rebooked A1 and CONFIRMED by same user (cancel+rebook must NOT count as duplicate)
        $this->createConfirmedBooking(2, 1, [101], now()->subMinutes(6)->toDateTimeString());

        // Booking 3: Active PENDING_PAYMENT expired 10s ago (within 60s grace)
        DB::table('booking')->insert([
            'b_id' => 3,
            'b_user_id' => 2,
            'b_zone_id' => 1,
            'booking_date' => now()->subMinutes(10)->toDateTimeString(),
            'total_amount' => 1000,
            'status' => 'PENDING_PAYMENT',
            'expiry_time' => now()->subSeconds(10)->toDateTimeString(),
            'booking_code' => 'BKG-GRACE-3',
            'order_code_reserved' => 'ORD-C000010-000003',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot' => 'A',
        ]);
        DB::table('booking_seat')->insert(['bs_booking_id' => 3, 'bs_seat_id' => 102, 'seat_label_snapshot' => 'A2']);

        $beforeCount = DB::table('booking')->count();

        Http::fake([
            'http://127.0.0.1:8080/concerts/10/seat-status' => Http::response([
                'zones' => [
                    ['zone_id' => 1, 'seats' => 3, 'capacity' => 4, 'occupied' => ['A1'], 'pending' => []],
                    ['zone_id' => 2, 'seats' => 100, 'capacity' => 100, 'occupied' => [], 'pending' => []],
                ],
            ], 200),
        ]);

        $exitCode = Artisan::call('perf:verify-seats', [
            'concert_id' => 10,
            'start' => $start,
            'end' => $end,
            '--grace-seconds' => 60,
            '--base-url' => 'http://127.0.0.1:8080',
            '--cache-wait' => 0,
            '--report-dir' => $this->reportDir,
            '--skip-redis' => true,
        ]);

        $report = $this->loadLatestReport();
        $this->assertSame(0, $exitCode, json_encode($report['checks'], JSON_UNESCAPED_UNICODE));
        $this->assertSame('PASS', $report['overall_status']);
        $this->assertSame($beforeCount, DB::table('booking')->count());
        $this->assertSame('PENDING_PAYMENT', DB::table('booking')->where('b_id', 3)->value('status'));
        $this->assertNotEmpty(glob($this->reportDir . DIRECTORY_SEPARATOR . 'seat_audit_*.txt'));
    }

    public function test_catches_duplicate_confirmed_and_active_bookings_diff_and_same_user(): void
    {
        $this->seedBaseConcert();
        $start = now()->subMinutes(10)->toDateTimeString();
        $end = now()->addMinutes(1)->toDateTimeString();

        // Intentional duplicate CONFIRMED on A1 across DIFFERENT users (user 1 & user 2)
        $this->createConfirmedBooking(1, 1, [101], now()->subMinutes(5)->toDateTimeString());
        // Bypass ticket unique seat by inserting booking 2 with seat 101 in booking_seat (no ticket for 101 -> also triggers check 2!)
        DB::table('booking')->insert([
            'b_id' => 2,
            'b_user_id' => 2,
            'b_zone_id' => 1,
            'booking_date' => now()->subMinutes(4)->toDateTimeString(),
            'total_amount' => 1000,
            'status' => 'CONFIRMED',
            'expiry_time' => now()->addMinutes(10)->toDateTimeString(),
            'booking_code' => 'BKG-DUP-2',
            'order_code_reserved' => 'ORD-C000010-000002',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot' => 'A',
        ]);
        DB::table('booking_seat')->insert(['bs_booking_id' => 2, 'bs_seat_id' => 101, 'seat_label_snapshot' => 'A1']);

        // Intentional duplicate CONFIRMED on A2 by SAME user (user 1 twice!)
        $this->createConfirmedBooking(3, 1, [102], now()->subMinutes(3)->toDateTimeString());
        DB::table('booking')->insert([
            'b_id' => 4,
            'b_user_id' => 1,
            'b_zone_id' => 1,
            'booking_date' => now()->subMinutes(2)->toDateTimeString(),
            'total_amount' => 1000,
            'status' => 'CONFIRMED',
            'expiry_time' => now()->addMinutes(10)->toDateTimeString(),
            'booking_code' => 'BKG-DUP-4',
            'order_code_reserved' => 'ORD-C000010-000004',
            'zone_price_snapshot' => 1000,
            'zone_name_snapshot' => 'A',
        ]);
        DB::table('booking_seat')->insert(['bs_booking_id' => 4, 'bs_seat_id' => 102, 'seat_label_snapshot' => 'A2']);
        DB::table('payment_intent')->insert([
            'pi_id' => 4, 'pi_booking_id' => 4, 'amount' => 1030, 'status' => 'SUCCEEDED',
            'order_code' => 'ORD-C000010-000004', 'succeeded_attempt_id' => 4,
        ]);
        DB::table('payment_attempt')->insert([
            'pa_id' => 4, 'pa_payment_intent_id' => 4, 'attempt_number' => 1, 'amount' => 1030,
            'status' => 'COMPLETED', 'paid_at' => now()->subMinutes(2)->toDateTimeString(),
        ]);
        DB::table('user_order')->insert([
            'uo_id' => 4, 'uo_booking_id' => 4, 'uo_payment_attempt_id' => 4,
            'order_date' => now()->subMinutes(2)->toDateTimeString(),
            'order_code' => 'ORD-C000010-000004', 'quantity' => 1,
        ]);
        DB::table('ticket')->insert([
            't_booking_id' => 4, 't_zone_id' => 1, 't_seat_id' => 102,
            'qr_code' => 'qr-dup-4', 'ticket_code' => 'TKT-DUP-4',
            'seat_label_snapshot' => 'A2', 'status' => 'valid', 'slot_no' => 1,
        ]);

        // Duplicate active seat_lock_log on A3 (both open)
        DB::table('booking')->insert([
            ['b_id' => 5, 'b_user_id' => 1, 'b_zone_id' => 1, 'booking_date' => now()->subMinute()->toDateTimeString(),
                'total_amount' => 1000, 'status' => 'PENDING_PAYMENT', 'expiry_time' => now()->addMinutes(9)->toDateTimeString(),
                'booking_code' => 'BKG-P5', 'order_code_reserved' => 'ORD-C000010-000005', 'zone_price_snapshot' => 1000, 'zone_name_snapshot' => 'A'],
            ['b_id' => 6, 'b_user_id' => 2, 'b_zone_id' => 1, 'booking_date' => now()->subMinute()->toDateTimeString(),
                'total_amount' => 1000, 'status' => 'PENDING_PAYMENT', 'expiry_time' => now()->addMinutes(9)->toDateTimeString(),
                'booking_code' => 'BKG-P6', 'order_code_reserved' => 'ORD-C000010-000006', 'zone_price_snapshot' => 1000, 'zone_name_snapshot' => 'A'],
        ]);
        DB::table('booking_seat')->insert([
            ['bs_booking_id' => 5, 'bs_seat_id' => 103, 'seat_label_snapshot' => 'A3'],
            ['bs_booking_id' => 6, 'bs_seat_id' => 103, 'seat_label_snapshot' => 'A3'],
        ]);
        DB::table('seat_lock_log')->insert([
            ['sll_booking_id' => 5, 'sll_seat_id' => 103, 'locked_at' => now()->subMinute()->toDateTimeString(), 'expires_at' => now()->addMinutes(9)->toDateTimeString()],
            ['sll_booking_id' => 6, 'sll_seat_id' => 103, 'locked_at' => now()->subMinute()->toDateTimeString(), 'expires_at' => now()->addMinutes(9)->toDateTimeString()],
        ]);

        $exitCode = Artisan::call('perf:verify-seats', [
            'concert_id' => 10,
            'start' => $start,
            'end' => $end,
            '--report-dir' => $this->reportDir,
            '--skip-redis' => true,
        ]);

        $report = $this->loadLatestReport();
        $checks = collect($report['checks'])->keyBy('number');

        $this->assertNotSame(0, $exitCode);
        $this->assertSame('FAIL', $report['overall_status']);
        $this->assertSame('FAIL', $checks[1]['status']);
        $this->assertSame('FAIL', $checks[2]['status']);
        $this->assertSame('FAIL', $checks[6]['status']);
        $this->assertSame(2, $checks[6]['violation_count']);

        $sameUserViolation = collect($checks[6]['violations'])->firstWhere('seat', 'A2');
        $diffUserViolation = collect($checks[6]['violations'])->firstWhere('seat', 'A1');
        $this->assertTrue($sameUserViolation['same_user']);
        $this->assertFalse($diffUserViolation['same_user']);
    }

    public function test_catches_cancelled_holding_expired_locks_and_seat_status_mismatches(): void
    {
        $this->seedBaseConcert();
        $start = now()->subHours(1)->toDateTimeString();
        $end = now()->addMinutes(1)->toDateTimeString();

        // Check 3: CANCELLED booking still has active seat_lock_log and seat=LOCKED
        DB::table('booking')->insert([
            'b_id' => 10, 'b_user_id' => 1, 'b_zone_id' => 1,
            'booking_date' => now()->subMinutes(20)->toDateTimeString(),
            'total_amount' => 1000, 'status' => 'CANCELLED',
            'expiry_time' => now()->subMinutes(10)->toDateTimeString(),
            'booking_code' => 'BKG-C10', 'order_code_reserved' => 'ORD-C000010-000010',
            'zone_price_snapshot' => 1000, 'zone_name_snapshot' => 'A',
        ]);
        DB::table('booking_seat')->insert(['bs_booking_id' => 10, 'bs_seat_id' => 101, 'seat_label_snapshot' => 'A1']);
        DB::table('seat_lock_log')->insert([
            'sll_booking_id' => 10, 'sll_seat_id' => 101,
            'locked_at' => now()->subMinutes(20)->toDateTimeString(),
            'expires_at' => now()->subMinutes(10)->toDateTimeString(),
        ]);
        DB::table('seat')->where('s_id', 101)->update(['seat_booking_status' => 'LOCKED']);

        // Check 4: PENDING_PAYMENT expired 5 minutes ago (past 60s grace)
        DB::table('booking')->insert([
            'b_id' => 11, 'b_user_id' => 2, 'b_zone_id' => 1,
            'booking_date' => now()->subMinutes(15)->toDateTimeString(),
            'total_amount' => 1000, 'status' => 'PENDING_PAYMENT',
            'expiry_time' => now()->subMinutes(5)->toDateTimeString(),
            'booking_code' => 'BKG-EXP11', 'order_code_reserved' => 'ORD-C000010-000011',
            'zone_price_snapshot' => 1000, 'zone_name_snapshot' => 'A',
        ]);
        DB::table('booking_seat')->insert(['bs_booking_id' => 11, 'bs_seat_id' => 102, 'seat_label_snapshot' => 'A2']);

        // Check 5: CONFIRMED on A3 but seat still AVAILABLE; A4 is SOLD with no booking
        $this->createConfirmedBooking(12, 1, [103], now()->subMinutes(3)->toDateTimeString(), 1, false);
        DB::table('seat')->where('s_id', 104)->update(['seat_booking_status' => 'SOLD']);
        // Standing zone inventory mismatch
        DB::table('zone_inventory')->where('zi_zone_id', 2)->update(['sold' => 5, 'held' => 2]);

        Http::fake([
            'http://127.0.0.1:8080/concerts/10/seat-status' => Http::response([
                'zones' => [
                    ['zone_id' => 1, 'seats' => 4, 'capacity' => 4, 'occupied' => [], 'pending' => []],
                    ['zone_id' => 2, 'seats' => 95, 'capacity' => 100, 'occupied' => [], 'pending' => []],
                ],
            ], 200),
        ]);

        $exitCode = Artisan::call('perf:verify-seats', [
            'concert_id' => 10,
            'start' => $start,
            'end' => $end,
            '--grace-seconds' => 60,
            '--base-url' => 'http://127.0.0.1:8080',
            '--cache-wait' => 0,
            '--report-dir' => $this->reportDir,
            '--skip-redis' => true,
        ]);

        $report = $this->loadLatestReport();
        $checks = collect($report['checks'])->keyBy('number');

        $this->assertNotSame(0, $exitCode);
        $this->assertSame('FAIL', $checks[3]['status']);
        $this->assertSame('FAIL', $checks[4]['status']);
        $this->assertSame('FAIL', $checks[5]['status']);
        $sources5 = collect($checks[5]['violations'])->pluck('source')->all();
        $this->assertContains('confirmed_seat_not_marked_sold', $sources5);
        $this->assertContains('seat_marked_sold_without_confirmed_booking_or_ticket', $sources5);
        $this->assertContains('standing_inventory_sold_mismatch', $sources5);
        $this->assertContains('standing_inventory_legacy_held_nonzero', $sources5);
        $this->assertContains('api_seat_status_mismatch', $sources5);
    }
}
