<?php

/**
 * DashboardYearFilterTest
 * ทดสอบตัวกรองปีของหน้าแผงควบคุม Organizer: ปีสูงสุดคือปี พ.ศ. ปัจจุบัน และปีต่ำสุดคือ 2564
 * Author : 67160300 มนพัทธ์ สุธัญไพศาล
 * Created : 31/12/2569
 */

namespace Tests\Feature\Organizer;

use App\Models\AppUser;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DashboardYearFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** ขึ้นปีใหม่ 2570: ค่าเริ่มต้นเป็นเดือนและปีปัจจุบัน และเลือกปี 2570 ได้ */
    public function test_default_year_is_current_year_in_2027(): void
    {
        $this->freezeAt('2027-01-01 00:00:00');

        $this->getDashboard()
            ->assertViewHas('selectedYear', 2570)
            ->assertViewHas('selectedMonth', 1)
            ->assertViewHas('availableYears', range(2570, 2564))
            ->assertSee('data-value="2570"', false);
    }

    /** ปีที่เกินช่วงถูกปรับให้อยู่ระหว่าง 2564 ถึงปีปัจจุบัน */
    public function test_year_is_clamped_to_available_range_in_2027(): void
    {
        $this->freezeAt('2027-01-15 12:00:00');

        $this->getDashboard(['year' => 2570])->assertViewHas('selectedYear', 2570);
        $this->getDashboard(['year' => 2571])->assertViewHas('selectedYear', 2570);
        $this->getDashboard(['year' => 2564])->assertViewHas('selectedYear', 2564);
        $this->getDashboard(['year' => 2563])->assertViewHas('selectedYear', 2564);
    }

    /** ก่อนขึ้นปีใหม่: ปีสูงสุดยังเป็น 2569 */
    public function test_maximum_year_is_2569_in_2026(): void
    {
        $this->freezeAt('2026-12-31 23:59:59');

        $this->getDashboard()
            ->assertViewHas('selectedYear', 2569)
            ->assertViewHas('availableYears', range(2569, 2564))
            ->assertDontSee('data-value="2570"', false);
        $this->getDashboard(['year' => 2570])->assertViewHas('selectedYear', 2569);
    }

    /** หยุดเวลาตามเวลาไทยและ login เป็น Organizer */
    private function freezeAt(string $datetime): void
    {
        $this->travelTo(Carbon::parse($datetime, 'Asia/Bangkok'));

        $organization = Organization::query()->create(['name' => 'Organization A']);
        $this->actingAs(AppUser::query()->create([
            'email' => 'organizer-a@example.com',
            'password_hash' => bcrypt('password'),
            'role' => AppUser::ROLE_ORGANIZER,
            'account_status' => AppUser::STATUS_ACTIVE,
            'u_organization_id' => $organization->org_id,
        ]));
    }

    private function getDashboard(array $query = []): TestResponse
    {
        return $this->get(route('organizer.dashboard', $query))->assertOk();
    }
}
