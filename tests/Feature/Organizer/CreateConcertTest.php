<?php

/**
 * CreateConcertTest
 * ทดสอบการเปิดหน้าสร้างคอนเสิร์ตและการบันทึกข้อมูลคอนเสิร์ตฝั่ง Organizer
 * Author : 67160308 สิรวิชญ์ สุภาผล
 * Created : 07/12/2569
 * Updated : 16/12/2569 67160298 พิชัย ทองพงษ์พันธ์
 */

namespace Tests\Feature\Organizer;

use App\Models\AppUser;
use App\Models\Concert;
use App\Models\Organization;
use App\Models\Seat;
use App\Models\Zone;
use App\Services\ConcertCreationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class CreateConcertTest extends TestCase
{
    use RefreshDatabase;

    private const POSTER_WIDTH = 500;

    private const POSTER_HEIGHT = 750;

    private const SEAT_MAP_SIZE = 400;

    /**
     * test_organizer_can_view_create_concert_page()
     * ทดสอบว่า Organizer สามารถเปิดหน้าสร้างคอนเสิร์ตได้และแสดงผลสำเร็จ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_organizer_can_view_create_concert_page(): void
    {
        $organizer = $this->createOrganizerUser();

        $response = $this->actingAs($organizer)->get(route('organizer.concerts.create'));

        $response->assertOk();
        $response->assertViewIs('organizer.concerts.create');
    }

    /**
     * ตรวจสอบว่าข้อความ validation สอดคล้องกับขนาดไฟล์จาก config
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_store_concert_validation_message_uses_configured_poster_limit(): void
    {
        Storage::fake('public');
        $originalLimit = config('concert.poster.max_size_mb');
        config(['concert.poster.max_size_mb' => 1]);
        $organizer = $this->createOrganizerUser();
        $payload = $this->validConcertPayload();
        $payload['poster'] = UploadedFile::fake()
            ->image('poster.jpg', self::POSTER_WIDTH, self::POSTER_HEIGHT)
            ->size(2048);

        try {
            $this->actingAs($organizer)
                ->post(route('organizer.concerts.store'), $payload)
                ->assertSessionHasErrors('poster');

            $this->assertSame(
                'ขนาดไฟล์โปสเตอร์ต้องไม่เกิน 1 MB',
                session('errors')->getBag('default')->first('poster')
            );
        } finally {
            config(['concert.poster.max_size_mb' => $originalLimit]);
        }
    }

    /**
     * ตรวจสอบว่า error ภายในไม่ถูกส่งกลับไปแสดงให้ผู้ใช้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_store_concert_does_not_expose_internal_exception_message(): void
    {
        Storage::fake('public');
        $this->mock(ConcertCreationService::class)
            ->shouldReceive('createConcert')
            ->once()
            ->andThrow(new RuntimeException('internal database details'));
        $organizer = $this->createOrganizerUser();

        $this->actingAs($organizer)
            ->post(route('organizer.concerts.store'), $this->validConcertPayload())
            ->assertSessionHasErrors('concert');

        $this->assertSame(
            'ไม่สามารถสร้างคอนเสิร์ตได้ กรุณาลองใหม่อีกครั้ง',
            session('errors')->getBag('default')->first('concert')
        );
    }

    public function test_unimplemented_full_form_update_route_is_not_registered(): void
    {
        $this->assertFalse(Route::has('organizer.concerts.update'));
    }

    public function test_organizer_edit_route_keeps_owned_concert_management_flow(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $this->actingAs($organizer)
            ->post(route('organizer.concerts.store'), $this->validConcertPayload())
            ->assertRedirect(route('organizer.concerts.index'));

        $concert = Concert::query()->first();
        $this->assertNotNull($concert);

        $this->actingAs($organizer)
            ->get(route('organizer.concerts.edit', $concert->c_id))
            ->assertRedirect(route('manage.images', ['concert' => $concert->c_id]));

        $otherOrganization = Organization::query()->create(['name' => 'Other Organizer']);
        $otherOrganizer = AppUser::query()->create([
            'email' => 'other-organizer@example.com',
            'password_hash' => bcrypt('password'),
            'role' => AppUser::ROLE_ORGANIZER,
            'account_status' => AppUser::STATUS_ACTIVE,
            'u_organization_id' => $otherOrganization->org_id,
        ]);

        $this->actingAs($otherOrganizer)
            ->get(route('organizer.concerts.edit', $concert->c_id))
            ->assertNotFound();
    }

    /**
     * test_organizer_can_create_concert_with_seated_and_standing_zones()
     * ทดสอบการสร้างคอนเสิร์ตพร้อมโซนนั่งและโซนยืน รวมถึงการสร้างแถวที่นั่งและคลังโซนยืน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_organizer_can_create_concert_with_seated_and_standing_zones(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();

        $zonesPayload = [
            [
                'name' => 'VIP',
                'zone_type' => Zone::TYPE_SEATED,
                'price' => 6500,
                'color' => '#1D4ED8',
                'capacity' => 2,
                'total_rows' => 1,
                'seats_per_row' => 3,
                'seat_number_start' => 1,
                'row_alphabet_start' => 'A',
                'pattern_type' => Zone::PATTERN_ALPHA_SEQUENCE,
                'custom_items' => [],
                'matrix_rows' => [
                    [
                        'row' => 'A',
                        'seats' => [
                            ['number' => 1, 'status' => Seat::SEAT_AVAILABLE],
                            ['number' => 2, 'status' => Seat::SEAT_UNAVAILABLE],
                            ['number' => 3, 'status' => Seat::SEAT_AVAILABLE],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Zone AL',
                'zone_type' => Zone::TYPE_STANDING,
                'price' => 4500,
                'color' => '#F47B1F',
                'capacity' => 500,
            ],
        ];

        $response = $this->actingAs($organizer)->post(route('organizer.concerts.store'), [
            'name' => 'Team 3 Live Concert',
            'artist' => 'Team 3 Band',
            'venue' => 'Impact Arena',
            'event_date' => now()->addDays(14)->format('Y-m-d'),
            'event_time' => '19:00',
            'phone' => '0812345678',
            'description' => '<p>รายละเอียดคอนเสิร์ตทดสอบ</p>',
            'poster' => UploadedFile::fake()->image('poster.jpg', self::POSTER_WIDTH, self::POSTER_HEIGHT),
            'seat_map' => UploadedFile::fake()->image('seat-map.png', self::SEAT_MAP_SIZE, self::SEAT_MAP_SIZE),
            'zones_json' => json_encode($zonesPayload, JSON_THROW_ON_ERROR),
            'sale_mode' => 'scheduled',
            'sale_start_date' => now()->addDay()->format('Y-m-d'),
            'sale_start_time' => '10:00',
            'sale_end_date' => now()->addDays(13)->format('Y-m-d'),
            'sale_end_time' => '18:00',
            'max_ticket_per_order' => 4,
        ]);

        $response->assertRedirect(route('organizer.concerts.index'));

        $concert = Concert::query()->first();
        $this->assertNotNull($concert);
        $concertImageDirectory = "concerts/{$concert->c_id}/";
        $this->assertStringStartsWith($concertImageDirectory, $concert->poster_path);
        $this->assertStringStartsWith($concertImageDirectory, $concert->seat_map_image_path);
        Storage::disk('public')->assertExists($concert->poster_path);
        Storage::disk('public')->assertExists($concert->seat_map_image_path);
        $this->assertSame(Concert::STATUS_ON_SALE, $concert->status);
        $this->assertSame(Concert::STATUS_SCHEDULED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
        $this->assertCount(2, $concert->zones);

        $seatedZone = $concert->zones->firstWhere('name', 'VIP');
        $this->assertNotNull($seatedZone);
        $this->assertSame(2, $seatedZone->capacity);
        $this->assertDatabaseHas('seat', [
            's_zone_id' => $seatedZone->z_id,
            'row' => 'A',
            'number' => 2,
            'seat_status' => Seat::SEAT_UNAVAILABLE,
        ]);

        $standingZone = $concert->zones->firstWhere('name', 'Zone AL');
        $this->assertNotNull($standingZone);
        $this->assertDatabaseHas('zone_inventory', [
            'zi_zone_id' => $standingZone->z_id,
            'held' => 0,
            'sold' => 0,
        ]);
    }

    public function test_uploaded_concert_images_are_removed_when_creation_transaction_rolls_back(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $payload = $this->validConcertPayload();
        $duplicateSeatZone = [
            'name' => 'Duplicate Seat Zone',
            'zone_type' => Zone::TYPE_SEATED,
            'pattern_type' => Zone::PATTERN_ALPHA_SEQUENCE,
            'prefix' => null,
            'price' => 1500,
            'capacity' => 2,
            'total_rows' => 1,
            'seats_per_row' => 2,
            'seat_number_start' => 1,
            'row_alphabet_start' => 'A',
            'color' => '#1D4ED8',
            'custom_items' => [],
            'matrix_rows' => [
                [
                    'row' => 'A',
                    'seats' => [
                        ['number' => 1, 'status' => Seat::SEAT_AVAILABLE],
                        ['number' => 1, 'status' => Seat::SEAT_AVAILABLE],
                    ],
                ],
            ],
        ];

        try {
            app(ConcertCreationService::class)->createConcert(
                (int) $organizer->u_organization_id,
                $payload,
                [$duplicateSeatZone],
                $payload['poster'],
                $payload['seat_map']
            );
            $this->fail('Expected duplicate seat insertion to roll back concert creation.');
        } catch (RuntimeException) {
            // The service translates database failures to RuntimeException.
        }

        $this->assertDatabaseCount('concert', 0);
        $this->assertDatabaseCount('zone', 0);
        $this->assertDatabaseCount('seat', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('concerts'));
    }

    /**
     * test_store_concert_requires_at_least_one_contact_channel()
     * ทดสอบว่าต้องระบุช่องทางติดต่ออย่างน้อย 1 ช่องทาง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_store_concert_requires_at_least_one_contact_channel(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();

        $response = $this->actingAs($organizer)->post(route('organizer.concerts.store'), [
            'name' => 'No Contact Concert',
            'artist' => 'Artist',
            'venue' => 'Hall 1',
            'event_date' => now()->addDays(10)->format('Y-m-d'),
            'event_time' => '18:00',
            'description' => '<p>รายละเอียด</p>',
            'poster' => UploadedFile::fake()->image('poster.jpg', self::POSTER_WIDTH, self::POSTER_HEIGHT),
            'seat_map' => UploadedFile::fake()->image('seat-map.png', self::SEAT_MAP_SIZE, self::SEAT_MAP_SIZE),
            'zones_json' => json_encode([
                [
                    'name' => 'Zone A',
                    'zone_type' => Zone::TYPE_STANDING,
                    'price' => 1500,
                    'color' => '#1D4ED8',
                    'capacity' => 100,
                ],
            ], JSON_THROW_ON_ERROR),
            'sale_mode' => 'unpublished',
            'sale_end_date' => now()->addDays(9)->format('Y-m-d'),
            'sale_end_time' => '18:00',
            'max_ticket_per_order' => 2,
        ]);

        $response->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('concert', 0);
    }

    public function test_store_concert_rejects_event_datetime_at_or_before_now(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $now = Carbon::parse('2026-12-10 12:00:00', config('app.timezone'));
        Carbon::setTestNow($now);

        try {
            $atNowPayload = $this->validConcertPayload();
            $atNowPayload['event_date'] = $now->format('Y-m-d');
            $atNowPayload['event_time'] = $now->format('H:i');
            $atNowPayload['sale_end_date'] = $now->format('Y-m-d');
            $atNowPayload['sale_end_time'] = $now->format('H:i');

            $this->actingAs($organizer)
                ->post(route('organizer.concerts.store'), $atNowPayload)
                ->assertSessionHasErrors('event_date');

            $pastEvent = $now->copy()->subMinute();
            $pastPayload = $this->validConcertPayload();
            $pastPayload['event_date'] = $pastEvent->format('Y-m-d');
            $pastPayload['event_time'] = $pastEvent->format('H:i');
            $pastSaleEnd = $pastEvent->copy()->subMinute();
            $pastPayload['sale_end_date'] = $pastSaleEnd->format('Y-m-d');
            $pastPayload['sale_end_time'] = $pastSaleEnd->format('H:i');

            $this->actingAs($organizer)
                ->post(route('organizer.concerts.store'), $pastPayload)
                ->assertSessionHasErrors('event_date');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_store_concert_rejects_scheduled_sale_start_before_now(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $now = Carbon::parse('2026-12-10 12:00:00', config('app.timezone'));
        Carbon::setTestNow($now);

        try {
            $saleStart = $now->copy()->subMinute();
            $saleEnd = $now->copy()->addHour();
            $payload = $this->validConcertPayload();
            $payload['sale_mode'] = 'scheduled';
            $payload['sale_start_date'] = $saleStart->format('Y-m-d');
            $payload['sale_start_time'] = $saleStart->format('H:i');
            $payload['sale_end_date'] = $saleEnd->format('Y-m-d');
            $payload['sale_end_time'] = $saleEnd->format('H:i');

            $this->actingAs($organizer)
                ->post(route('organizer.concerts.store'), $payload)
                ->assertSessionHasErrors('sale_start_date');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_store_concert_accepts_sale_start_now_and_event_one_minute_later(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $now = Carbon::parse('2026-12-10 12:00:00', config('app.timezone'));
        Carbon::setTestNow($now);

        try {
            $event = $now->copy()->addMinute();
            $payload = $this->validConcertPayload();
            $payload['sale_mode'] = 'scheduled';
            $payload['sale_start_date'] = $now->format('Y-m-d');
            $payload['sale_start_time'] = $now->format('H:i');
            $payload['sale_end_date'] = $event->format('Y-m-d');
            $payload['sale_end_time'] = $event->format('H:i');
            $payload['event_date'] = $event->format('Y-m-d');
            $payload['event_time'] = $event->format('H:i');

            $this->actingAs($organizer)
                ->post(route('organizer.concerts.store'), $payload)
                ->assertRedirect(route('organizer.concerts.index'));

            $concert = Concert::query()->firstOrFail();
            $this->assertSame(Concert::STATUS_ON_SALE, $concert->status);
            $this->assertTrue($concert->canBook());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_store_concert_accepts_26_unique_row_labels(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $payload = $this->validConcertPayload();
        $payload['zones_json'] = json_encode([
            $this->seatedZonePayload(range('A', 'Z'), Zone::PATTERN_ALPHA_SEQUENCE, 40),
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($organizer)
            ->post(route('organizer.concerts.store'), $payload)
            ->assertRedirect(route('organizer.concerts.index'));

        $this->assertDatabaseCount('seat', 1040);
    }

    public function test_store_concert_rejects_more_than_26_rows(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $payload = $this->validConcertPayload();
        $payload['zones_json'] = json_encode([
            $this->seatedZonePayload(array_merge(range('A', 'Z'), ['AA']), Zone::PATTERN_ALPHA_SEQUENCE),
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($organizer)
            ->post(route('organizer.concerts.store'), $payload)
            ->assertSessionHasErrors('zones');

        $message = session('errors')->getBag('default')->first('zones');
        $this->assertStringContainsString('ไม่เกิน 26 แถว', $message);
        $this->assertDatabaseCount('concert', 0);
    }

    public function test_store_concert_rejects_case_insensitive_duplicate_custom_row_labels(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $payload = $this->validConcertPayload();
        $payload['zones_json'] = json_encode([
            $this->seatedZonePayload(['VIP', 'vip'], Zone::PATTERN_CUSTOM_FULL),
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($organizer)
            ->post(route('organizer.concerts.store'), $payload)
            ->assertSessionHasErrors('zones');

        $message = session('errors')->getBag('default')->first('zones');
        $this->assertStringContainsString('แถวที่ 2', $message);
        $this->assertStringContainsString('แถวที่ 1', $message);
        $this->assertDatabaseCount('concert', 0);
    }

    /**
     * ตรวจสอบชื่อแถวที่เทียบเท่ากันตาม accent-insensitive collation ของ MySQL
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_store_concert_rejects_row_labels_equivalent_under_database_collation(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('ต้องใช้ MySQL เพื่อทดสอบ collation ของ unique index');
        }

        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $payload = $this->validConcertPayload();
        $payload['zones_json'] = json_encode([
            $this->seatedZonePayload(['cafe', 'café'], Zone::PATTERN_CUSTOM_FULL),
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($organizer)
            ->post(route('organizer.concerts.store'), $payload)
            ->assertSessionHasErrors('zones');

        $this->assertDatabaseCount('concert', 0);
    }

    /**
     * ตรวจสอบว่าชื่อแถวไม่ยาวเกินขนาดคอลัมน์ฐานข้อมูล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_store_concert_rejects_row_label_longer_than_database_column(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $payload = $this->validConcertPayload();
        $payload['zones_json'] = json_encode([
            $this->seatedZonePayload([str_repeat('A', 51)], Zone::PATTERN_CUSTOM_FULL),
        ], JSON_THROW_ON_ERROR);

        $this->actingAs($organizer)
            ->post(route('organizer.concerts.store'), $payload)
            ->assertSessionHasErrors('zones');

        $this->assertDatabaseCount('concert', 0);
    }

    public function test_store_concert_rejects_non_integer_and_out_of_range_standing_capacity(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();

        foreach ([2.5, 'not-a-number', 0, 100001] as $capacity) {
            $payload = $this->validConcertPayload();
            $zones = json_decode($payload['zones_json'], true, 512, JSON_THROW_ON_ERROR);
            $zones[0]['capacity'] = $capacity;
            $payload['zones_json'] = json_encode($zones, JSON_THROW_ON_ERROR);

            $this->actingAs($organizer)
                ->post(route('organizer.concerts.store'), $payload)
                ->assertSessionHasErrors('zones');
        }

        $this->assertDatabaseCount('concert', 0);
    }

    public function test_store_concert_rejects_invalid_seat_start_row_width_and_seat_numbers(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $invalidValues = [
            ['field' => 'seat_number_start', 'value' => 1.5],
            ['field' => 'seat_number_start', 'value' => null],
            ['field' => 'seat_number_start', 'value' => 2147483648],
            ['field' => 'seats_per_row', 'value' => 1.5],
            ['field' => 'seats_per_row', 'value' => null],
            ['field' => 'seats_per_row', 'value' => 41],
            ['field' => 'seat_number', 'value' => 1.5],
            ['field' => 'seat_number', 'value' => 2147483648],
        ];

        foreach ($invalidValues as $invalidValue) {
            $zone = $this->seatedZonePayload(['A'], Zone::PATTERN_ALPHA_SEQUENCE);
            if ($invalidValue['field'] === 'seat_number') {
                $zone['matrix_rows'][0]['seats'][0]['number'] = $invalidValue['value'];
            } else {
                $zone[$invalidValue['field']] = $invalidValue['value'];
            }

            $payload = $this->validConcertPayload();
            $payload['zones_json'] = json_encode([$zone], JSON_THROW_ON_ERROR);

            $this->actingAs($organizer)
                ->post(route('organizer.concerts.store'), $payload)
                ->assertSessionHasErrors('zones');
        }

        $this->assertDatabaseCount('concert', 0);
    }

    public function test_store_concert_rejects_seat_matrix_metadata_and_capacity_mismatches(): void
    {
        Storage::fake('public');
        $organizer = $this->createOrganizerUser();
        $invalidZones = [];

        $zone = $this->seatedZonePayload(['A'], Zone::PATTERN_ALPHA_SEQUENCE);
        $zone['seats_per_row'] = 2;
        $invalidZones[] = $zone;

        $zone = $this->seatedZonePayload(['A'], Zone::PATTERN_ALPHA_SEQUENCE);
        $zone['seat_number_start'] = 2;
        $invalidZones[] = $zone;

        $zone = $this->seatedZonePayload(['A'], Zone::PATTERN_ALPHA_SEQUENCE);
        $zone['capacity'] = 2;
        $invalidZones[] = $zone;

        $zone = $this->seatedZonePayload(['A'], Zone::PATTERN_ALPHA_SEQUENCE);
        $zone['capacity'] = 1.5;
        $invalidZones[] = $zone;

        $zone = $this->seatedZonePayload(['A', 'B'], Zone::PATTERN_ALPHA_SEQUENCE);
        unset($zone['seats_per_row']);
        $zone['matrix_rows'][1]['seats'][] = ['number' => 2, 'status' => Seat::SEAT_AVAILABLE];
        $zone['capacity'] = 3;
        $invalidZones[] = $zone;

        foreach ($invalidZones as $zone) {
            $payload = $this->validConcertPayload();
            $payload['zones_json'] = json_encode([$zone], JSON_THROW_ON_ERROR);

            $this->actingAs($organizer)
                ->post(route('organizer.concerts.store'), $payload)
                ->assertSessionHasErrors('zones');
        }

        $this->assertDatabaseCount('concert', 0);
    }

    /**
     * validConcertPayload()
     * สร้างข้อมูลพื้นฐานที่ผ่าน validation สำหรับทดสอบการบันทึกคอนเสิร์ต
     *
     * @return array<string, mixed> ข้อมูลคำขอสำหรับสร้างคอนเสิร์ต
     */
    private function validConcertPayload(): array
    {
        $now = now(config('app.timezone'));

        return [
            'name' => 'Validation Test Concert',
            'artist' => 'Test Artist',
            'venue' => 'Test Venue',
            'event_date' => $now->copy()->addDays(14)->format('Y-m-d'),
            'event_time' => '19:00',
            'phone' => '0812345678',
            'description' => '<p>รายละเอียดคอนเสิร์ตทดสอบ</p>',
            'poster' => UploadedFile::fake()->image('poster.jpg', self::POSTER_WIDTH, self::POSTER_HEIGHT),
            'seat_map' => UploadedFile::fake()->image('seat-map.png', self::SEAT_MAP_SIZE, self::SEAT_MAP_SIZE),
            'zones_json' => json_encode([
                [
                    'name' => 'Zone A',
                    'zone_type' => Zone::TYPE_STANDING,
                    'price' => 1500,
                    'color' => '#1D4ED8',
                    'capacity' => 100,
                ],
            ], JSON_THROW_ON_ERROR),
            'sale_mode' => 'unpublished',
            'sale_end_date' => $now->copy()->addDays(13)->format('Y-m-d'),
            'sale_end_time' => '18:00',
            'max_ticket_per_order' => 2,
        ];
    }

    /**
     * seatedZonePayload($rowLabels, $patternType)
     * สร้างข้อมูลโซนนั่งจากชื่อแถวสำหรับทดสอบการตรวจสอบแถวและที่นั่ง
     *
     * @param  array<int, string>  $rowLabels  รายชื่อแถว
     * @param  string $patternType  รูปแบบการตั้งชื่อแถว
     * @param  int $seatsPerRow  จำนวนที่นั่งต่อแถว
     * @return array<string, mixed> ข้อมูลโซนนั่ง
     */
    private function seatedZonePayload(array $rowLabels, string $patternType, int $seatsPerRow = 1): array
    {
        return [
            'name' => 'Seat Zone',
            'zone_type' => Zone::TYPE_SEATED,
            'price' => 1500,
            'color' => '#1D4ED8',
            'capacity' => count($rowLabels) * $seatsPerRow,
            'total_rows' => count($rowLabels),
            'seats_per_row' => $seatsPerRow,
            'seat_number_start' => 1,
            'row_alphabet_start' => 'A',
            'pattern_type' => $patternType,
            'prefix' => null,
            'custom_items' => $patternType === Zone::PATTERN_CUSTOM_FULL ? $rowLabels : [],
            'matrix_rows' => array_map(
                static fn (string $rowLabel): array => [
                    'row' => $rowLabel,
                    'seats' => array_map(
                        static fn (int $seatNumber): array => [
                            'number' => $seatNumber,
                            'status' => Seat::SEAT_AVAILABLE,
                        ],
                        range(1, $seatsPerRow)
                    ),
                ],
                $rowLabels
            ),
        ];
    }

    /**
     * createOrganizerUser()
     * สร้างบัญชีผู้จัดงานและองค์กรจำลองสำหรับการทดสอบ
     *
     * @return AppUser บัญชีผู้ใช้บทบาท Organizer
     */
    private function createOrganizerUser(): AppUser
    {
        $organization = Organization::query()->create([
            'name' => 'Team 3 Organizer',
        ]);

        return AppUser::query()->create([
            'email' => 'organizer@example.com',
            'password_hash' => bcrypt('password'),
            'role' => AppUser::ROLE_ORGANIZER,
            'account_status' => AppUser::STATUS_ACTIVE,
            'u_organization_id' => $organization->org_id,
        ]);
    }
}
