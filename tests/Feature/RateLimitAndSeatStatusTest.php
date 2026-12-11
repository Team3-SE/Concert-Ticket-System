<?php

/**
 * RateLimitAndSeatStatusTest
 * ทดสอบ RateLimiter ของ seat-status และ login รวมถึงการ cache/invalidation ใน getSeatStatus()
 */

namespace Tests\Feature;

use App\Http\Controllers\User\BookingController;
use App\Models\AppUser;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Concert;
use App\Models\Organization;
use App\Models\Seat;
use App\Models\Zone;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class RateLimitAndSeatStatusTest extends TestCase
{
    use CreatesTestingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_seat_status_allows_high_frequency_requests_without_rate_limit(): void
    {
        [$concert] = $this->seedConcertWithSeats();

        for ($i = 0; $i < 130; $i++) {
            $response = $this->getJson("/concerts/{$concert->c_id}/seat-status");
            $response->assertOk();
            $this->assertNull($response->headers->get('X-RateLimit-Limit'));
        }
    }

    public function test_seat_status_caches_snapshot_and_reflects_locks_and_own_locked_seats(): void
    {
        [$concert, $zone, $seat1] = $this->seedConcertWithSeats();

        $user = AppUser::create([
            'email' => 'buyer@example.test',
            'password_hash' => Hash::make('Password123!'),
            'role' => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_ACTIVE,
        ]);

        // คำขอแรกเก็บ snapshot ลง cache
        $guestFirst = $this->getJson("/concerts/{$concert->c_id}/seat-status");
        $guestFirst->assertOk()->assertJsonPath('zones.0.seats', 2)
            ->assertJsonPath('zones.0.pending', [])
            ->assertJsonPath('zones.0.occupied', []);

        $this->assertTrue(Cache::has(BookingController::seatStatusCacheKey((int) $concert->c_id)));

        // ล็อกที่นั่งผ่านโมเดล + ผูกการจองรอชำระ -> ต้องล้าง cache และแยกสิทธิ์ผู้ล็อกได้ถูกต้อง
        $booking = Booking::create([
            'booking_code' => 'BKG-TESTCACHE1',
            'b_user_id' => $user->u_id,
            'b_zone_id' => $zone->z_id,
            'booking_date' => now(),
            'total_amount' => 1000,
            'status' => Booking::STATUS_PENDING_PAYMENT,
            'expiry_time' => now()->addMinutes(10),
        ]);
        BookingSeat::create([
            'bs_booking_id' => $booking->b_id,
            'bs_seat_id' => $seat1->s_id,
            'seat_label_snapshot' => $seat1->label(),
        ]);
        $seat1->lockSeat();

        $guestAfterLock = $this->getJson("/concerts/{$concert->c_id}/seat-status");
        $guestAfterLock->assertOk()
            ->assertJsonPath('zones.0.seats', 1)
            ->assertJsonPath('zones.0.pending', ['A1'])
            ->assertJsonPath('zones.0.occupied', []);

        // ผู้ใช้ที่ล็อกเองต้องเห็น A1 อยู่ใน occupied (ไม่ใช่ pending) แม้ดึงจาก cache เดิม
        $ownerView = $this->actingAs($user)->getJson("/concerts/{$concert->c_id}/seat-status");
        $ownerView->assertOk()
            ->assertJsonPath('zones.0.seats', 1)
            ->assertJsonPath('zones.0.pending', [])
            ->assertJsonPath('zones.0.occupied', ['A1']);
    }

    public function test_login_rate_limiter_scopes_by_email_and_ip(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $response = $this->post('/auth/login', [
                'email' => "perf{$i}@example.test",
                'password' => 'wrong-password',
            ]);
            $response->assertRedirect();
            $response->assertSessionMissing('errors.throttle');
        }

        for ($i = 1; $i <= 10; $i++) {
            $response = $this->post('/auth/login', [
                'email' => 'same-user@example.test',
                'password' => 'wrong-password',
            ]);
            $response->assertRedirect();
            $response->assertSessionMissing('errors.throttle');
        }

        $throttled = $this->post('/auth/login', [
            'email' => 'same-user@example.test',
            'password' => 'wrong-password',
        ]);
        $throttled->assertRedirect();
        $throttled->assertSessionHasErrors('throttle');
    }

    /**
     * @return array{0: Concert, 1: Zone, 2: Seat, 3: Seat}
     */
    private function seedConcertWithSeats(): array
    {
        $org = Organization::create(['name' => 'Org Test']);
        $concert = Concert::create([
            'c_organization_id' => $org->org_id,
            'name' => 'Test Concert',
            'artist' => 'Test Artist',
            'venue' => 'Test Venue',
            'event_datetime' => now()->addDays(10),
            'sale_start_at' => now()->subDay(),
            'sale_end_at' => now()->addDays(9),
            'status' => Concert::STATUS_ON_SALE,
            'max_ticket_per_order' => 4,
        ]);
        $zone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name' => 'Zone A',
            'zone_type' => Zone::TYPE_SEATED,
            'price' => 1000,
            'capacity' => 2,
        ]);
        $seat1 = Seat::create([
            's_zone_id' => $zone->z_id,
            'row' => 'A',
            'number' => 1,
            'seat_booking_status' => Seat::STATUS_AVAILABLE,
            'seat_status' => Seat::SEAT_AVAILABLE,
        ]);
        $seat2 = Seat::create([
            's_zone_id' => $zone->z_id,
            'row' => 'A',
            'number' => 2,
            'seat_booking_status' => Seat::STATUS_AVAILABLE,
            'seat_status' => Seat::SEAT_AVAILABLE,
        ]);

        return [$concert, $zone, $seat1, $seat2];
    }
}
