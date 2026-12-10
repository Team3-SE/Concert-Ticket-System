<?php

/**
 * SeatLockServiceTest
 * ทดสอบการล็อกและการคืนล็อกที่นั่งบน Redis รวมถึงการ rollback และ BVA ของอาเรย์ว่าง
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Services\SeatLockService;
use Illuminate\Support\Facades\Cache;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class SeatLockServiceTest extends TestCase
{
    /**
     * test_acquires_unique_sorted_seats_with_lock_ttl()
     * UT-LOCK-001: เรียงและตัดรหัสที่นั่งซ้ำก่อนล็อกบน Redis ด้วย TTL 600 วินาที
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquires_unique_sorted_seats_with_lock_ttl(): void
    {
        $store = Mockery::mock();
        $lock2 = Mockery::mock();
        $lock9 = Mockery::mock();

        Cache::shouldReceive('store')->with('redis')->once()->andReturn($store);

        $store->shouldReceive('lock')->once()->ordered()->with('concert:seat-lock:2', 600, 'owner-1')->andReturn($lock2);
        $lock2->shouldReceive('get')->once()->andReturn(true);

        $store->shouldReceive('lock')->once()->ordered()->with('concert:seat-lock:9', 600, 'owner-1')->andReturn($lock9);
        $lock9->shouldReceive('get')->once()->andReturn(true);

        $result = (new SeatLockService())->acquireSeats([9, 2, 9], 'owner-1');

        $this->assertTrue($result);
    }

    /**
     * test_releases_partial_locks_when_a_seat_is_unavailable()
     * UT-LOCK-002: คืนล็อกที่นั่งที่ได้มาก่อนหน้าเมื่อมีที่นั่งถัดไปล็อกไม่ได้
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_releases_partial_locks_when_a_seat_is_unavailable(): void
    {
        $store = Mockery::mock();
        $lock2 = Mockery::mock();
        $lock9 = Mockery::mock();
        $restore2 = Mockery::mock();

        Cache::shouldReceive('store')->with('redis')->times(2)->andReturn($store);

        $store->shouldReceive('lock')->once()->with('concert:seat-lock:2', 600, 'owner-1')->andReturn($lock2);
        $lock2->shouldReceive('get')->once()->andReturn(true);

        $store->shouldReceive('lock')->once()->with('concert:seat-lock:9', 600, 'owner-1')->andReturn($lock9);
        $lock9->shouldReceive('get')->once()->andReturn(false);

        $store->shouldReceive('restoreLock')->once()->with('concert:seat-lock:2', 'owner-1')->andReturn($restore2);
        $restore2->shouldReceive('release')->once();

        $result = (new SeatLockService())->acquireSeats([2, 9], 'owner-1');

        $this->assertFalse($result);
    }

    /**
     * test_releases_partial_locks_and_rethrows_store_exception()
     * UT-LOCK-003: พยายามปล่อยล็อกที่ได้มาก่อนหน้าและส่งต่อ RuntimeException เดิมเมื่อ Redis ขัดข้อง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_releases_partial_locks_and_rethrows_store_exception(): void
    {
        $store = Mockery::mock();
        $lock2 = Mockery::mock();
        $lock9 = Mockery::mock();

        Cache::shouldReceive('store')->with('redis')->times(2)->andReturn($store);

        $store->shouldReceive('lock')->once()->with('concert:seat-lock:2', 600, 'owner-1')->andReturn($lock2);
        $lock2->shouldReceive('get')->once()->andReturn(true);

        $store->shouldReceive('lock')->once()->with('concert:seat-lock:9', 600, 'owner-1')->andReturn($lock9);
        $lock9->shouldReceive('get')->once()->andThrow(new RuntimeException('Redis down'));

        $store->shouldReceive('restoreLock')->once()->with('concert:seat-lock:2', 'owner-1')->andThrow(new RuntimeException('Release failed'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Redis down');

        (new SeatLockService())->acquireSeats([2, 9], 'owner-1');
    }

    /**
     * test_releases_unique_locks_for_owner()
     * UT-LOCK-004: releaseSeats() ตัดรหัสที่นั่งซ้ำออกแล้วคืนล็อกแต่ละที่นั่ง 1 ครั้ง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_releases_unique_locks_for_owner(): void
    {
        $store = Mockery::mock();
        $restore2 = Mockery::mock();
        $restore9 = Mockery::mock();

        Cache::shouldReceive('store')->with('redis')->once()->andReturn($store);

        $store->shouldReceive('restoreLock')->once()->with('concert:seat-lock:2', 'owner-1')->andReturn($restore2);
        $restore2->shouldReceive('release')->once();

        $store->shouldReceive('restoreLock')->once()->with('concert:seat-lock:9', 'owner-1')->andReturn($restore9);
        $restore9->shouldReceive('release')->once();

        (new SeatLockService())->releaseSeats([2, 2, 9], 'owner-1');
        $this->assertTrue(true);
    }

    /**
     * test_acquire_empty_seats_is_noop()
     * UT-LOCK-005: acquireSeats([]) คืน true โดยไม่เรียก lock()
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquire_empty_seats_is_noop(): void
    {
        $store = Mockery::mock();
        Cache::shouldReceive('store')->with('redis')->once()->andReturn($store);
        $store->shouldNotReceive('lock');

        $this->assertTrue((new SeatLockService())->acquireSeats([], 'owner-1'));
    }

    /**
     * test_release_empty_seats_is_noop()
     * UT-LOCK-007: releaseSeats([]) ไม่เรียก restoreLock()
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_empty_seats_is_noop(): void
    {
        $store = Mockery::mock();
        Cache::shouldReceive('store')->with('redis')->once()->andReturn($store);
        $store->shouldNotReceive('restoreLock');

        (new SeatLockService())->releaseSeats([], 'owner-1');
        $this->assertTrue(true);
    }

    /**
     * test_acquire_single_seat_calls_redis_once()
     * UT-LOCK-006: acquireSeats([5]) เรียกล็อก Redis 1 ครั้งด้วย TTL 600
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_acquire_single_seat_calls_redis_once(): void
    {
        $store = Mockery::mock();
        $lock5 = Mockery::mock();

        Cache::shouldReceive('store')->with('redis')->once()->andReturn($store);
        $store->shouldReceive('lock')->once()->with('concert:seat-lock:5', 600, 'owner-1')->andReturn($lock5);
        $lock5->shouldReceive('get')->once()->andReturn(true);

        $this->assertTrue((new SeatLockService())->acquireSeats([5], 'owner-1'));
    }

    /**
     * test_release_single_seat_calls_redis_once()
     * UT-LOCK-008: releaseSeats([5]) เรียก restoreLock 1 ครั้ง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_release_single_seat_calls_redis_once(): void
    {
        $store = Mockery::mock();
        $restore5 = Mockery::mock();

        Cache::shouldReceive('store')->with('redis')->once()->andReturn($store);
        $store->shouldReceive('restoreLock')->once()->with('concert:seat-lock:5', 'owner-1')->andReturn($restore5);
        $restore5->shouldReceive('release')->once();

        (new SeatLockService())->releaseSeats([5], 'owner-1');
        $this->assertTrue(true);
    }
}
