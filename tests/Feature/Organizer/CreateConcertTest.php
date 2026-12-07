<?php

/**
 * CreateConcertTest
 * ทดสอบการเปิดหน้าสร้างคอนเสิร์ตและการบันทึกข้อมูลคอนเสิร์ตฝั่ง Organizer
 * Author : 67160308 สิรวิชญ์ สุภาผล
 * Created : 07/12/2569
 * Updated : 07/12/2569 67160308 สิรวิชญ์ สุภาผล
 */

namespace Tests\Feature\Organizer;

use App\Models\AppUser;
use App\Models\Concert;
use App\Models\Organization;
use App\Models\Seat;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        $this->assertSame(Concert::STATUS_SCHEDULED, $concert->status);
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
