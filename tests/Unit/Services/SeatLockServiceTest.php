<?php

/**
 * SeatLockServiceTest
 * ทดสอบการล็อกที่นั่งและกันบัตรยืนใน Redis (ต้องมี Redis ตอนรัน ใช้รหัสโซนสุ่มและคืนล็อกเอง)
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Services\SeatLockService;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Tests\TestCase;

class SeatLockServiceTest extends TestCase
{
    private int $zoneId;
    private SeatLockService $locks;

    /**
     * setUp()
     * เตรียมข้อมูลก่อนทดสอบแต่ละเคส
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->zoneId = random_int(900000000, 999999999);
        $this->locks = new SeatLockService();
    }

    /**
     * test_acquires_unique_sorted_seats_with_lock_ttl()
     * UT-LOCK-001: ระบบเรียงและตัดรหัสที่นั่งซ้ำก่อนล็อก พร้อมผูกเจ้าของและระยะเวลาล็อกตามค่าที่กำหนด
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquires_unique_sorted_seats_with_lock_ttl(): void
    {
        $expiresAt = now()->addMinutes(10);
        $this->assertTrue($this->locks->acquireSeats($this->zoneId, [9, 2, 9], 'owner-1', $expiresAt));
        $this->assertSame([2, 9], $this->held());
        foreach ([2, 9] as $seatId) {
            $this->assertSame($expiresAt->getTimestamp(), (int) Redis::connection()->zscore("concert:hold:seat:{$this->zoneId}", (string) $seatId));
        }
        $this->assertTrue($this->locks->isHoldingSeats($this->zoneId, [2, 9], 'owner-1'));
        $this->locks->releaseSeats($this->zoneId, [2, 9], 'owner-1');
    }

    /**
     * test_acquires_no_seat_when_one_seat_is_unavailable()
     * UT-LOCK-002: เมื่อมีที่นั่งใดที่นั่งหนึ่งถูกคนอื่นล็อกอยู่ ระบบไม่ล็อกที่นั่งใดเลยและแจ้งว่าล็อกไม่สำเร็จ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquires_no_seat_when_one_seat_is_unavailable(): void
    {
        $this->assertTrue($this->locks->acquireSeats($this->zoneId, [9], 'owner-2', now()->addMinutes(10)));
        $this->assertFalse($this->locks->acquireSeats($this->zoneId, [2, 9], 'owner-1', now()->addMinutes(10)));
        $this->assertSame([9], $this->held());
        $this->assertTrue($this->locks->isHoldingSeats($this->zoneId, [9], 'owner-2'));
        $this->locks->releaseSeats($this->zoneId, [9], 'owner-2');
    }

    /**
     * test_rethrows_redis_exception_when_acquiring()
     * UT-LOCK-003: เมื่อ Redis เกิดข้อผิดพลาดขณะล็อกที่นั่ง ระบบส่งข้อผิดพลาดเดิมกลับ ไม่ถือว่าล็อกสำเร็จ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_rethrows_redis_exception_when_acquiring(): void
    {
        Redis::shouldReceive('connection')->once()->andThrow(new RuntimeException('Redis down'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Redis down');
        $this->locks->acquireSeats($this->zoneId, [2, 9], 'owner-1', now()->addMinutes(10));
    }

    /**
     * test_releases_unique_locks_only_for_owner()
     * UT-LOCK-004: การคืนล็อกตัดรหัสที่นั่งซ้ำ และคืนได้เฉพาะเจ้าของล็อก
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_releases_unique_locks_only_for_owner(): void
    {
        $this->locks->acquireSeats($this->zoneId, [2, 9], 'owner-1', now()->addMinutes(10));
        $this->locks->releaseSeats($this->zoneId, [2, 2, 9], 'owner-2');
        $this->assertSame([2, 9], $this->held());
        $this->locks->releaseSeats($this->zoneId, [2, 2, 9], 'owner-1');
        $this->assertSame([], $this->held());
    }

    /**
     * test_acquire_empty_seats_is_noop()
     * UT-LOCK-005: acquireSeats() คืนค่า true โดยไม่เรียก Redis เมื่อส่งรายการที่นั่งว่าง (ขอบเขต n=0)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquire_empty_seats_is_noop(): void
    {
        Redis::shouldReceive('connection')->never();
        $this->assertTrue($this->locks->acquireSeats($this->zoneId, [], 'owner-1', now()->addMinutes(10)));
    }

    /**
     * test_release_empty_seats_is_noop()
     * UT-LOCK-007: releaseSeats() ไม่เรียก Redis เมื่อส่งรายการที่นั่งว่าง (ขอบเขต n=0)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_empty_seats_is_noop(): void
    {
        Redis::shouldReceive('connection')->never();
        $this->locks->releaseSeats($this->zoneId, [], 'owner-1');
        $this->assertTrue(true);
    }

    /**
     * test_acquire_single_seat()
     * UT-LOCK-006: acquireSeats() ล็อกที่นั่ง 1 รายการได้ (ขอบเขต n=1)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquire_single_seat(): void
    {
        $this->assertTrue($this->locks->acquireSeats($this->zoneId, [5], 'owner-1', now()->addMinutes(10)));
        $this->assertSame([5], $this->held());
        $this->locks->releaseSeats($this->zoneId, [5], 'owner-1');
    }

    /**
     * test_release_single_seat()
     * UT-LOCK-008: releaseSeats() คืนล็อกที่นั่ง 1 รายการได้ (ขอบเขต n=1)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_single_seat(): void
    {
        $this->locks->acquireSeats($this->zoneId, [5], 'owner-1', now()->addMinutes(10));
        $this->locks->releaseSeats($this->zoneId, [5], 'owner-1');
        $this->assertSame([], $this->held());
    }

    /**
     * test_acquire_standing_rejects_zero_quantity_without_redis()
     * UT-LOCK-013: การกันบัตรยืนจำนวน 0 ใบไม่สำเร็จและไม่เรียก Redis
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquire_standing_rejects_zero_quantity_without_redis(): void
    {
        Redis::shouldReceive('connection')->never();
        $this->assertFalse($this->locks->acquireStanding($this->zoneId, 'owner-1', 0, now()->addMinutes(10), 10));
    }

    /**
     * test_acquire_standing_below_limit()
     * UT-LOCK-014: เมื่อเหลือบัตรยืน 10 ใบและคนอื่นกันไว้ 6 ใบ ขอกันเพิ่ม 3 ใบได้ (Max-1: 6 + 3 = 9) (3-value BVA)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquire_standing_below_limit(): void
    {
        $this->assertStanding(3, true, 9);
    }

    /**
     * test_acquire_standing_at_limit()
     * UT-LOCK-015: เมื่อเหลือบัตรยืน 10 ใบและคนอื่นกันไว้ 6 ใบ ขอกันเพิ่ม 4 ใบได้ (Max: 6 + 4 = 10) (3-value BVA)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquire_standing_at_limit(): void
    {
        $this->assertStanding(4, true, 10);
    }

    /**
     * test_acquire_standing_over_limit()
     * UT-LOCK-016: เมื่อเหลือบัตรยืน 10 ใบและคนอื่นกันไว้ 6 ใบ ขอกันเพิ่ม 5 ใบไม่ได้ (Max+1: 6 + 5 = 11) (3-value BVA)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquire_standing_over_limit(): void
    {
        $this->assertStanding(5, false, 6);
    }

    /**
     * test_release_standing_returns_only_owner_quantity()
     * UT-LOCK-017: การคืนบัตรยืนคืนเฉพาะจำนวนของเจ้าของนั้น ไม่กระทบคนอื่น
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_standing_returns_only_owner_quantity(): void
    {
        $this->locks->acquireStanding($this->zoneId, 'owner-1', 2, now()->addMinutes(10), 10);
        $this->locks->acquireStanding($this->zoneId, 'owner-2', 3, now()->addMinutes(10), 10);
        $this->locks->releaseStanding($this->zoneId, 'owner-1');
        $this->assertSame(3, $this->locks->heldStandingQuantity($this->zoneId));
        $this->locks->releaseStanding($this->zoneId, 'owner-2');
        $this->assertSame(0, $this->locks->heldStandingQuantity($this->zoneId));
    }

    /**
     * test_held_seat_ids_is_empty_when_redis_is_down()
     * UT-LOCK-018: เมื่อ Redis ใช้งานไม่ได้ การอ่านที่นั่งที่ถูกล็อกคืนรายการว่างโดยไม่โยน error
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_held_seat_ids_is_empty_when_redis_is_down(): void
    {
        Redis::shouldReceive('connection')->once()->andThrow(new RuntimeException('Redis down'));
        $this->assertSame([], $this->locks->heldSeatIds($this->zoneId));
    }

    /**
     * test_held_standing_quantity_is_zero_when_redis_is_down()
     * UT-LOCK-019: เมื่อ Redis ใช้งานไม่ได้ การอ่านจำนวนบัตรยืนที่ถูกกันคืนค่า 0 โดยไม่โยน error
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_held_standing_quantity_is_zero_when_redis_is_down(): void
    {
        Redis::shouldReceive('connection')->once()->andThrow(new RuntimeException('Redis down'));
        $this->assertSame(0, $this->locks->heldStandingQuantity($this->zoneId));
    }

    /**
     * assertStanding($quantity, $expected, $heldAfter)
     * ให้คนอื่นกันไว้ 6 จาก 10 ใบ แล้วตรวจผลการกันเพิ่ม
     *
     * @param int $quantity จำนวนที่ขอกัน
     * @param bool $expected ผลที่คาดหวัง
     * @param int $heldAfter จำนวนที่ถูกกันทั้งโซนหลังทดสอบ
     * @return void ไม่มีค่าส่งกลับ
     */
    private function assertStanding(int $quantity, bool $expected, int $heldAfter): void
    {
        $this->assertTrue($this->locks->acquireStanding($this->zoneId, 'owner-2', 6, now()->addMinutes(10), 10));
        $this->assertSame($expected, $this->locks->acquireStanding($this->zoneId, 'owner-1', $quantity, now()->addMinutes(10), 10));
        $this->assertSame($heldAfter, $this->locks->heldStandingQuantity($this->zoneId));
        $this->locks->releaseStanding($this->zoneId, 'owner-1');
        $this->locks->releaseStanding($this->zoneId, 'owner-2');
    }

    /**
     * held()
     * รหัสที่นั่งที่ถูกล็อกในโซนทดสอบ เรียงจากน้อยไปมาก
     *
     * @return array ผลลัพธ์ที่ใช้ตรวจ
     */
    private function held(): array
    {
        $ids = $this->locks->heldSeatIds($this->zoneId);
        sort($ids);

        return $ids;
    }
}
