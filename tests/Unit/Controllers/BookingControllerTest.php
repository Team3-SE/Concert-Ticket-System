<?php

/**
 * BookingControllerTest
 * ทดสอบการตรวจสอบความปลอดภัยผู้ใช้และการจำกัดการจอง 1 โซนต่อ 1 คำขอใน BookingController
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Controllers;

use App\Http\Controllers\User\BookingController;
use App\Models\AppUser;
use App\Services\SeatLockService;
use Mockery;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class BookingControllerTest extends TestCase
{
    use CreatesTestingSchema;

    /**
     * setUp()
     * เตรียมฐานข้อมูลจำลองใน RAM ก่อนทดสอบ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();
    }

    /**
     * test_validate_booking_security_allows_active_user()
     * UT-BOOK-009: อนุญาตผู้ใช้สถานะ ACTIVE ให้ดำเนินการจองได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_validate_booking_security_allows_active_user(): void
    {
        $user = AppUser::create([
            'email'          => 'active@example.test',
            'role'           => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_ACTIVE,
        ]);

        $controller = new BookingController(Mockery::mock(SeatLockService::class));

        $this->assertTrue($controller->validateBookingSecurity($user->u_id, null, null));
    }

    /**
     * test_validate_booking_security_blocks_banned_user()
     * UT-BOOK-018: ปฏิเสธผู้ใช้ที่ถูกระงับบัญชี (STATUS_BANNED)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_validate_booking_security_blocks_banned_user(): void
    {
        $user = AppUser::create([
            'email'          => 'banned@example.test',
            'role'           => AppUser::ROLE_CUSTOMER,
            'account_status' => AppUser::STATUS_BANNED,
        ]);

        $controller = new BookingController(Mockery::mock(SeatLockService::class));

        $this->assertFalse($controller->validateBookingSecurity($user->u_id, null, null));
    }

    /**
     * test_validate_booking_security_blocks_missing_user()
     * UT-BOOK-019: ปฏิเสธเมื่อไม่พบบัญชีผู้ใช้ในฐานข้อมูล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_validate_booking_security_blocks_missing_user(): void
    {
        $controller = new BookingController(Mockery::mock(SeatLockService::class));

        $this->assertFalse($controller->validateBookingSecurity(999999, null, null));
    }

    /**
     * test_single_zone_constraint_and_standing_sum()
     * UT-BOOK-010: ปฏิเสธด้วย HTTP 422 เมื่อเลือกทั้งโซนนั่งและโซนยืนพร้อมกัน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_single_zone_constraint_and_standing_sum(): void
    {
        $controller = new BookingController(Mockery::mock(SeatLockService::class));
        $standing = $this->invokeSumStandingQuantities($controller, [
            ['zone_id' => 5, 'quantity' => 1],
        ]);

        $this->expectHttp422(fn () => $this->invokeAssertSingleZoneRequest($controller, [10], $standing));
    }

    /**
     * test_assert_single_zone_rejects_multiple_standing_zones()
     * UT-BOOK-024: ปฏิเสธด้วย HTTP 422 เมื่อเลือกบัตรยืนมากกว่า 1 โซน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_assert_single_zone_rejects_multiple_standing_zones(): void
    {
        $controller = new BookingController(Mockery::mock(SeatLockService::class));
        $standing = $this->invokeSumStandingQuantities($controller, [
            ['zone_id' => 5, 'quantity' => 1],
            ['zone_id' => 6, 'quantity' => 1],
        ]);

        $this->expectHttp422(fn () => $this->invokeAssertSingleZoneRequest($controller, [], $standing));
    }

    /**
     * test_assert_single_zone_rejects_empty_selection()
     * UT-BOOK-025: ปฏิเสธด้วย HTTP 422 เมื่อไม่มีทั้งที่นั่งและบัตรยืน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_assert_single_zone_rejects_empty_selection(): void
    {
        $controller = new BookingController(Mockery::mock(SeatLockService::class));

        $this->expectHttp422(fn () => $this->invokeAssertSingleZoneRequest($controller, [], []));
    }

    /**
     * test_valid_single_zone_standing_request_passes()
     * UT-BOOK-017: รวมจำนวนบัตรยืนในโซนเดียวกันแล้วผ่านการตรวจเมื่อมีโซนเดียว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_valid_single_zone_standing_request_passes(): void
    {
        $controller = new BookingController(Mockery::mock(SeatLockService::class));
        $standing = $this->invokeSumStandingQuantities($controller, [
            ['zone_id' => 5, 'quantity' => 2],
            ['zone_id' => 5, 'quantity' => 1],
        ]);

        $this->assertSame([5 => 3], $standing);

        $this->invokeAssertSingleZoneRequest($controller, [], $standing);
        $this->assertTrue(true);
    }

    /**
     * invokeSumStandingQuantities($controller, $items)
     * เรียกเมธอด private sumStandingQuantities() ผ่าน ReflectionMethod
     *
     * @param BookingController $controller อินสแตนซ์ controller
     * @param array<int, array<string, int>> $items รายการบัตรยืน
     * @return array<int, int> ยอดรวมตามรหัสโซน
     */
    private function invokeSumStandingQuantities(BookingController $controller, array $items): array
    {
        $method = new ReflectionMethod($controller, 'sumStandingQuantities');
        $method->setAccessible(true);

        return $method->invoke($controller, $items);
    }

    /**
     * invokeAssertSingleZoneRequest($controller, $seatIds, $standingQuantities)
     * เรียกเมธอด private assertSingleZoneRequest() ผ่าน ReflectionMethod
     *
     * @param BookingController $controller อินสแตนซ์ controller
     * @param array<int, int> $seatIds รหัสที่นั่ง
     * @param array<int, int> $standingQuantities ยอดบัตรยืนตามโซน
     * @return void ไม่มีค่าส่งกลับ
     */
    private function invokeAssertSingleZoneRequest(BookingController $controller, array $seatIds, array $standingQuantities): void
    {
        $method = new ReflectionMethod($controller, 'assertSingleZoneRequest');
        $method->setAccessible(true);
        $method->invoke($controller, $seatIds, $standingQuantities);
    }

    /**
     * expectHttp422($callback)
     * ยืนยันว่า callback โยน HttpException ที่มีรหัสสถานะ 422
     *
     * @param callable $callback ฟังก์ชันที่จะเรียกทดสอบ
     * @return void ไม่มีค่าส่งกลับ
     */
    private function expectHttp422(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected HttpException(422) was not thrown.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
    }
}
