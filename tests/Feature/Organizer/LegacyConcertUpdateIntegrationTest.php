<?php

/**
 * LegacyConcertUpdateIntegrationTest
 * ทดสอบสิทธิ์ของหน้าแก้ไขคอนเสิร์ต (/manage-images, /manage/...): ใช้ได้เฉพาะ Organizer ขององค์กรเจ้าของคอนเสิร์ต
 * Author : 67160300 มนพัทธ์ สุธัญไพศาล
 * Created : 31/12/2569
 */

namespace Tests\Feature\Organizer;

use App\Models\AppUser;
use App\Models\Concert;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegacyConcertUpdateIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const POSTER_PATH = 'concerts/old-poster.png';

    private Organization $organization;

    private AppUser $organizer;

    private Concert $concert;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        Storage::disk('public')->put(self::POSTER_PATH, 'poster');

        $this->organization = Organization::query()->create(['name' => 'Organization A']);
        $this->organizer = $this->createUser('organizer-a@example.com', AppUser::ROLE_ORGANIZER, $this->organization);
        $this->concert = $this->createConcert($this->organization, 'C000001', 'Concert A');
    }

    /** ยังไม่ login: ทุก route พากลับหน้าแรกพร้อมเปิดหน้าต่าง login และข้อมูลไม่เปลี่ยน */
    public function test_guest_cannot_update_concert(): void
    {
        foreach ($this->sendAllRequests() as $response) {
            $response->assertRedirect('/')
                ->assertSessionHas('open_modal', 'login')
                ->assertSessionHasErrors(['auth' => 'กรุณาเข้าสู่ระบบก่อนเข้าใช้งาน']);
        }

        $this->assertConcertUnchanged();
    }

    /** role อื่น: พากลับหน้าแรกของ role ตัวเอง และข้อมูลไม่เปลี่ยน */
    public function test_other_roles_cannot_update_concert(): void
    {
        $users = [
            $this->createUser('user@example.com', AppUser::ROLE_CUSTOMER),
            $this->createUser('staff@example.com', AppUser::ROLE_STAFF, $this->organization),
            $this->createUser('admin@example.com', AppUser::ROLE_ADMIN),
        ];

        foreach ($users as $user) {
            $this->actingAs($user);
            foreach ($this->sendAllRequests() as $response) {
                $response->assertRedirect($user->homeUrl());
            }
        }

        $this->assertConcertUnchanged();
    }

    /** Organizer องค์กรอื่น: แก้ อัปโหลด และลบรูปไม่ได้ (404) และหน้าแก้ไขไม่แสดงคอนเสิร์ตขององค์กรอื่น */
    public function test_other_organization_cannot_update_concert(): void
    {
        $otherOrganization = Organization::query()->create(['name' => 'Organization B']);
        $otherOrganizer = $this->createUser('organizer-b@example.com', AppUser::ROLE_ORGANIZER, $otherOrganization);
        $this->actingAs($otherOrganizer);

        $this->get('/manage-images?concert='.$this->concert->c_id)->assertOk()->assertDontSee('Concert A');

        $this->createConcert($otherOrganization, 'C000002', 'Concert B');
        $this->get('/manage-images?concert='.$this->concert->c_id)
            ->assertOk()->assertSee('Concert B')->assertDontSee('Concert A')->assertDontSee('Organization A');

        $this->put($this->updateUrl(), $this->validPayload())->assertNotFound();
        $this->post($this->imageUrl(), ['image' => UploadedFile::fake()->image('new.png')])->assertNotFound();
        $this->delete($this->imageUrl())->assertNotFound();

        $this->assertConcertUnchanged();
    }

    /** หน้า /organizer/concerts/{id}/edit ของคอนเสิร์ตองค์กรอื่นต้องได้ 404 */
    public function test_organizer_cannot_open_edit_page_of_other_organization(): void
    {
        $otherOrganization = Organization::query()->create(['name' => 'Organization B']);

        $this->actingAs($this->createUser('organizer-b@example.com', AppUser::ROLE_ORGANIZER, $otherOrganization))
            ->get(route('organizer.concerts.edit', $this->concert->c_id))
            ->assertNotFound();
    }

    public function test_owner_can_update_concert(): void
    {
        $this->actingAs($this->organizer);

        $this->get('/manage-images?concert='.$this->concert->c_id)->assertOk()->assertSee('Concert A');
        $this->put($this->updateUrl(), $this->validPayload())
            ->assertRedirect(route('manage.images', ['concert' => $this->concert->c_id]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('Changed name', $this->concert->fresh()->name);
    }

    /** เจ้าของย้ายคอนเสิร์ตไปเป็นขององค์กรอื่นไม่ได้ */
    public function test_owner_cannot_move_concert_to_other_organization(): void
    {
        $otherOrganization = Organization::query()->create(['name' => 'Organization B']);

        $this->actingAs($this->organizer)
            ->put($this->updateUrl(), ['c_organization_id' => $otherOrganization->org_id] + $this->validPayload())
            ->assertSessionHasErrors('c_organization_id');

        $this->assertConcertUnchanged();
    }

    public function test_poster_can_be_deleted(): void
    {
        $this->actingAs($this->organizer)
            ->delete($this->imageUrl())
            ->assertRedirect()
            ->assertSessionHas('success', 'ลบรูปสำเร็จ!');

        $this->assertNull($this->concert->fresh()->poster_path);
        Storage::disk('public')->assertMissing(self::POSTER_PATH);
    }

    /**
     * sendAllRequests()
     * ส่งคำขอไปทุก route ของหน้าแก้ไขคอนเสิร์ต
     *
     * @return array ผลลัพธ์ของแต่ละคำขอ
     */
    private function sendAllRequests(): array
    {
        return [
            $this->get('/manage-images?concert='.$this->concert->c_id),
            $this->put($this->updateUrl(), $this->validPayload()),
            $this->post($this->imageUrl(), ['image' => UploadedFile::fake()->image('new.png')]),
            $this->delete($this->imageUrl()),
        ];
    }

    private function assertConcertUnchanged(): void
    {
        $concert = $this->concert->fresh();

        $this->assertSame('Concert A', $concert->name);
        $this->assertSame($this->organization->org_id, $concert->c_organization_id);
        $this->assertSame(self::POSTER_PATH, $concert->poster_path);
        Storage::disk('public')->assertExists(self::POSTER_PATH);
    }

    private function updateUrl(): string
    {
        return '/manage/concerts/'.$this->concert->c_id;
    }

    private function imageUrl(): string
    {
        return '/manage/images/'.$this->concert->c_id.'/poster';
    }

    private function validPayload(): array
    {
        return [
            'c_organization_id' => $this->organization->org_id,
            'concert_code' => 'C000001',
            'name' => 'Changed name',
            'artist' => 'Artist',
            'venue' => 'Venue',
            'event_datetime' => now()->addDays(30)->format('Y-m-d H:i:s'),
            'status' => Concert::STATUS_UNPUBLISHED,
        ];
    }

    private function createConcert(Organization $organization, string $code, string $name): Concert
    {
        return Concert::query()->create([
            'c_organization_id' => $organization->org_id,
            'concert_code' => $code,
            'name' => $name,
            'artist' => 'Artist',
            'venue' => 'Venue',
            'event_datetime' => now()->addDays(30),
            'status' => Concert::STATUS_UNPUBLISHED,
            'poster_path' => self::POSTER_PATH,
        ]);
    }

    private function createUser(string $email, string $role, ?Organization $organization = null): AppUser
    {
        return AppUser::query()->create([
            'email' => $email,
            'password_hash' => bcrypt('password'),
            'role' => $role,
            'account_status' => AppUser::STATUS_ACTIVE,
            'u_organization_id' => $organization?->org_id,
        ]);
    }
}
