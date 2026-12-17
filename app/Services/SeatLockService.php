<?php

/**
 * SeatLockService
 * เก็บที่นั่งและบัตรยืนที่รอชำระเงิน (ล็อกชั่วคราว 10 นาที) ไว้ใน Redis เป็นที่เก็บหลัก
 * ฐานข้อมูลไม่ต้องเขียนสถานะ LOCKED / held อีก เก็บแค่ booking, booking_seat และประวัติใน seat_lock_log
 * Author :
 * Created :
 * Updated : 11/12/2569 67160292 ธีรเมธ พลสาย
 */

/*
 * โครงสร้างข้อมูลใน Redis (แยกตามโซน):
 * - concert:hold:seat:{zoneId}          ZSET  member = รหัสที่นั่ง, score = เวลาหมดอายุ (unix timestamp)
 * - concert:hold:seat-owner:{zoneId}    HASH  รหัสที่นั่ง => รหัสการจอง (booking_code) ที่ถือล็อก
 * - concert:hold:standing:{zoneId}      ZSET  member = รหัสการจอง, score = เวลาหมดอายุ (unix timestamp)
 * - concert:hold:standing-qty:{zoneId}  HASH  รหัสการจอง => จำนวนบัตรยืนที่กันไว้
 *
 * หลักการ:
 * - ล็อกที่เลยเวลาแล้วถือว่าไม่มี (อ่านเฉพาะ score > เวลาปัจจุบัน) และถูกลบทิ้งตอนมีการจองครั้งถัดไปในโซนนั้น
 * - การจองและการคืนทำผ่าน Lua script ซึ่ง Redis ทำทั้งชุดรวดเดียว ไม่มีคำสั่งอื่นแทรก จึงไม่มีคนสองคนได้ที่นั่งเดียวกัน
 * - เจ้าของล็อกคือ booking_code: จองซ้ำด้วยเจ้าของเดิมได้ (ต่อเวลา) แต่ถ้าคนอื่นถืออยู่จะจองไม่ได้
 * - ฟังก์ชันที่อ่านอย่างเดียวจับ error แล้วคืนค่าว่าง (หน้าเว็บยังเปิดได้ถ้า Redis มีปัญหา)
 *   ส่วนฟังก์ชันที่จองจะโยน error ออกไป (Redis ใช้ไม่ได้ = ไม่รับจอง)
 */

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Throwable;

class SeatLockService
{
    private const KEY_PREFIX = 'concert:hold:';

    // key ในแต่ละโซนอยู่นานกว่าล็อกที่หมดช้าที่สุด 1 ชั่วโมง แล้วหายเองถ้าไม่มีใครจองโซนนั้นอีก
    private const KEY_TTL_MARGIN_SECONDS = 3600;

    // KEYS: seat zset, seat-owner hash | ARGV: now, expiresAt, keyTtl, owner, seatId...
    private const LUA_ACQUIRE_SEATS = <<<'LUA'
local expired = redis.call('ZRANGEBYSCORE', KEYS[1], '-inf', ARGV[1])
for _, member in ipairs(expired) do
    redis.call('HDEL', KEYS[2], member)
end
redis.call('ZREMRANGEBYSCORE', KEYS[1], '-inf', ARGV[1])

for i = 5, #ARGV do
    local holder = redis.call('HGET', KEYS[2], ARGV[i])
    if holder and holder ~= ARGV[4] then
        return 0
    end
end

for i = 5, #ARGV do
    redis.call('ZADD', KEYS[1], ARGV[2], ARGV[i])
    redis.call('HSET', KEYS[2], ARGV[i], ARGV[4])
end

local keyTtl = tonumber(ARGV[3])
for k = 1, 2 do
    if redis.call('TTL', KEYS[k]) < keyTtl then
        redis.call('EXPIRE', KEYS[k], keyTtl)
    end
end

return 1
LUA;

    // KEYS: seat zset, seat-owner hash | ARGV: owner, seatId...
    private const LUA_RELEASE_SEATS = <<<'LUA'
local released = 0
for i = 2, #ARGV do
    if redis.call('HGET', KEYS[2], ARGV[i]) == ARGV[1] then
        redis.call('HDEL', KEYS[2], ARGV[i])
        redis.call('ZREM', KEYS[1], ARGV[i])
        released = released + 1
    end
end

return released
LUA;

    // KEYS: standing zset, standing-qty hash | ARGV: now, expiresAt, keyTtl, owner, quantity, limit
    private const LUA_ACQUIRE_STANDING = <<<'LUA'
local expired = redis.call('ZRANGEBYSCORE', KEYS[1], '-inf', ARGV[1])
for _, member in ipairs(expired) do
    redis.call('HDEL', KEYS[2], member)
end
redis.call('ZREMRANGEBYSCORE', KEYS[1], '-inf', ARGV[1])

local held = 0
local entries = redis.call('HGETALL', KEYS[2])
for i = 1, #entries, 2 do
    if entries[i] ~= ARGV[4] then
        held = held + tonumber(entries[i + 1])
    end
end

if held + tonumber(ARGV[5]) > tonumber(ARGV[6]) then
    return 0
end

redis.call('ZADD', KEYS[1], ARGV[2], ARGV[4])
redis.call('HSET', KEYS[2], ARGV[4], ARGV[5])

local keyTtl = tonumber(ARGV[3])
for k = 1, 2 do
    if redis.call('TTL', KEYS[k]) < keyTtl then
        redis.call('EXPIRE', KEYS[k], keyTtl)
    end
end

return 1
LUA;

    // KEYS: standing zset, standing-qty hash | ARGV: owner
    private const LUA_RELEASE_STANDING = <<<'LUA'
redis.call('ZREM', KEYS[1], ARGV[1])

return redis.call('HDEL', KEYS[2], ARGV[1])
LUA;

    // KEYS: seat zset, seat-owner hash | ARGV: now, owner, seatId... -> 1 ถ้าเจ้าของนี้ถือทุกที่นั่งและยังไม่หมดเวลา
    private const LUA_SEATS_HELD_BY = <<<'LUA'
for i = 3, #ARGV do
    if redis.call('HGET', KEYS[2], ARGV[i]) ~= ARGV[2] then
        return 0
    end
    local score = redis.call('ZSCORE', KEYS[1], ARGV[i])
    if not score or tonumber(score) <= tonumber(ARGV[1]) then
        return 0
    end
end

return 1
LUA;

    // KEYS: standing zset, standing-qty hash | ARGV: now, owner -> 1 ถ้าเจ้าของนี้ยังกันบัตรไว้และยังไม่หมดเวลา
    private const LUA_STANDING_HELD_BY = <<<'LUA'
local score = redis.call('ZSCORE', KEYS[1], ARGV[2])
if not score or tonumber(score) <= tonumber(ARGV[1]) then
    return 0
end
if redis.call('HEXISTS', KEYS[2], ARGV[2]) == 0 then
    return 0
end

return 1
LUA;

    // KEYS: standing zset, standing-qty hash | ARGV: now
    private const LUA_HELD_STANDING = <<<'LUA'
local owners = redis.call('ZRANGEBYSCORE', KEYS[1], '(' .. ARGV[1], '+inf')
local total = 0
for _, owner in ipairs(owners) do
    local quantity = redis.call('HGET', KEYS[2], owner)
    if quantity then
        total = total + tonumber(quantity)
    end
end

return total
LUA;

    /**
     * acquireSeats($zoneId, $seatIds, $owner, $expiresAt)
     * ล็อกที่นั่งทั้งหมดที่ระบุพร้อมกัน ได้ครบทุกที่หรือไม่ได้เลย (ที่นั่งที่เจ้าของเดิมถืออยู่จะถูกต่อเวลา)
     *
     * @param int $zoneId รหัสโซนของที่นั่ง
     * @param array $seatIds รหัสที่นั่ง
     * @param string $owner เจ้าของล็อก (booking_code)
     * @param CarbonInterface $expiresAt เวลาที่ล็อกหมดอายุ
     * @return bool true ถ้าล็อกได้ครบทุกที่นั่ง
     */
    public function acquireSeats(int $zoneId, array $seatIds, string $owner, CarbonInterface $expiresAt): bool
    {
        $seatIds = $this->normalizeIds($seatIds);
        if ($seatIds === []) {
            return true;
        }

        [$now, $expires, $keyTtl] = $this->timing($expiresAt);

        return (int) $this->redis()->eval(
            self::LUA_ACQUIRE_SEATS,
            2,
            $this->key('seat', $zoneId),
            $this->key('seat-owner', $zoneId),
            $now,
            $expires,
            $keyTtl,
            $owner,
            ...$seatIds
        ) === 1;
    }

    /**
     * releaseSeats($zoneId, $seatIds, $owner)
     * ปล่อยล็อกที่นั่งเฉพาะที่เจ้าของนี้ถืออยู่ (ที่นั่งที่คนอื่นถือจะไม่ถูกแตะ)
     *
     * @param int $zoneId รหัสโซนของที่นั่ง
     * @param array $seatIds รหัสที่นั่ง
     * @param string $owner เจ้าของล็อก (booking_code)
     * @return void ไม่มีค่าส่งกลับ
     */
    public function releaseSeats(int $zoneId, array $seatIds, string $owner): void
    {
        $seatIds = $this->normalizeIds($seatIds);
        if ($seatIds === []) {
            return;
        }

        $this->redis()->eval(
            self::LUA_RELEASE_SEATS,
            2,
            $this->key('seat', $zoneId),
            $this->key('seat-owner', $zoneId),
            $owner,
            ...$seatIds
        );
    }

    /**
     * heldSeatIds($zoneId)
     * รหัสที่นั่งของโซนที่ถูกล็อกรอชำระเงินอยู่ตอนนี้ (Redis ใช้ไม่ได้ = ถือว่าไม่มีที่นั่งถูกล็อก)
     *
     * @param int $zoneId รหัสโซน
     * @return array รหัสที่นั่ง (int)
     */
    public function heldSeatIds(int $zoneId): array
    {
        try {
            $members = $this->redis()->zrangebyscore($this->key('seat', $zoneId), '(' . now()->getTimestamp(), '+inf');

            return array_map('intval', is_array($members) ? $members : []);
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * acquireStanding($zoneId, $owner, $quantity, $expiresAt, $limit)
     * กันบัตรยืนของการจองนี้ ถ้ารวมกับที่คนอื่นกันไว้แล้วไม่เกิน $limit (ความจุ - ขายแล้ว)
     * เรียกซ้ำด้วยเจ้าของเดิมได้ (ปรับจำนวนและต่อเวลา)
     *
     * @param int $zoneId รหัสโซนยืน
     * @param string $owner เจ้าของ (booking_code)
     * @param int $quantity จำนวนบัตร
     * @param CarbonInterface $expiresAt เวลาที่หมดอายุ
     * @param int $limit จำนวนสูงสุดที่กันได้ทั้งโซน (ความจุ - ขายแล้ว)
     * @return bool true ถ้ากันได้
     */
    public function acquireStanding(int $zoneId, string $owner, int $quantity, CarbonInterface $expiresAt, int $limit): bool
    {
        if ($quantity < 1) {
            return false;
        }

        [$now, $expires, $keyTtl] = $this->timing($expiresAt);

        return (int) $this->redis()->eval(
            self::LUA_ACQUIRE_STANDING,
            2,
            $this->key('standing', $zoneId),
            $this->key('standing-qty', $zoneId),
            $now,
            $expires,
            $keyTtl,
            $owner,
            $quantity,
            max(0, $limit)
        ) === 1;
    }

    /**
     * releaseStanding($zoneId, $owner)
     * คืนบัตรยืนที่การจองนี้กันไว้
     *
     * @param int $zoneId รหัสโซนยืน
     * @param string $owner เจ้าของ (booking_code)
     * @return void ไม่มีค่าส่งกลับ
     */
    public function releaseStanding(int $zoneId, string $owner): void
    {
        $this->redis()->eval(
            self::LUA_RELEASE_STANDING,
            2,
            $this->key('standing', $zoneId),
            $this->key('standing-qty', $zoneId),
            $owner
        );
    }

    /**
     * heldStandingQuantity($zoneId)
     * จำนวนบัตรยืนของโซนที่ถูกกันไว้รอชำระเงินอยู่ตอนนี้ (Redis ใช้ไม่ได้ = 0)
     *
     * @param int $zoneId รหัสโซนยืน
     * @return int จำนวนบัตร
     */
    public function heldStandingQuantity(int $zoneId): int
    {
        try {
            return (int) $this->redis()->eval(
                self::LUA_HELD_STANDING,
                2,
                $this->key('standing', $zoneId),
                $this->key('standing-qty', $zoneId),
                now()->getTimestamp()
            );
        } catch (Throwable $exception) {
            report($exception);

            return 0;
        }
    }

    /**
     * isHoldingSeats($zoneId, $seatIds, $owner)
     * ตรวจว่าเจ้าของนี้ยังถือล็อกทุกที่นั่งที่ระบุอยู่และยังไม่หมดเวลา
     * Redis ใช้ไม่ได้จะโยน error ออกไป (ผู้เรียกต้องไม่ถือว่าล็อกหลุด)
     *
     * @param int $zoneId รหัสโซนของที่นั่ง
     * @param array $seatIds รหัสที่นั่ง
     * @param string $owner เจ้าของล็อก (booking_code)
     * @return bool true ถ้ายังถือครบทุกที่นั่ง
     */
    public function isHoldingSeats(int $zoneId, array $seatIds, string $owner): bool
    {
        $seatIds = $this->normalizeIds($seatIds);
        if ($seatIds === []) {
            return false;
        }

        return $this->assertIntResult($this->redis()->eval(
            self::LUA_SEATS_HELD_BY,
            2,
            $this->key('seat', $zoneId),
            $this->key('seat-owner', $zoneId),
            now()->getTimestamp(),
            $owner,
            ...$seatIds
        )) === 1;
    }

    /**
     * isHoldingStanding($zoneId, $owner)
     * ตรวจว่าเจ้าของนี้ยังกันบัตรยืนไว้อยู่และยังไม่หมดเวลา
     * Redis ใช้ไม่ได้จะโยน error ออกไป (ผู้เรียกต้องไม่ถือว่าล็อกหลุด)
     *
     * @param int $zoneId รหัสโซนยืน
     * @param string $owner เจ้าของ (booking_code)
     * @return bool true ถ้ายังกันไว้อยู่
     */
    public function isHoldingStanding(int $zoneId, string $owner): bool
    {
        return $this->assertIntResult($this->redis()->eval(
            self::LUA_STANDING_HELD_BY,
            2,
            $this->key('standing', $zoneId),
            $this->key('standing-qty', $zoneId),
            now()->getTimestamp(),
            $owner
        )) === 1;
    }

    /**
     * assertIntResult($result)
     * ผลจาก Lua ต้องเป็นตัวเลข ถ้าได้ false/null แปลว่า Redis ทำคำสั่งไม่สำเร็จ ให้โยน error (ไม่ตีความว่าล็อกหลุด)
     *
     * @param mixed $result ผลจาก eval
     * @return int ผลที่เป็นตัวเลข
     * @throws RuntimeException เมื่อ Redis ทำคำสั่งไม่สำเร็จ
     */
    private function assertIntResult(mixed $result): int
    {
        if (! is_int($result)) {
            throw new RuntimeException('Redis ตรวจสถานะล็อกที่นั่งไม่สำเร็จ');
        }

        return $result;
    }

    /**
     * timing($expiresAt)
     * เวลาปัจจุบัน เวลาหมดอายุ (อย่างน้อยอีก 1 วินาที) และอายุของ key โซน เป็นวินาที
     *
     * @param CarbonInterface $expiresAt เวลาที่ล็อกหมดอายุ
     * @return array [now, expiresAt, keyTtl]
     */
    private function timing(CarbonInterface $expiresAt): array
    {
        $now = now()->getTimestamp();
        $expires = max($expiresAt->getTimestamp(), $now + 1);

        return [$now, $expires, $expires - $now + self::KEY_TTL_MARGIN_SECONDS];
    }

    /**
     * normalizeIds($ids)
     * แปลงรหัสเป็น int ตัดค่าซ้ำและค่าที่ไม่ถูกต้อง แล้วเรียงจากน้อยไปมาก
     *
     * @param array $ids รหัสที่ได้รับ
     * @return array รหัสที่ใช้ได้
     */
    private function normalizeIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0)));
        sort($ids);

        return $ids;
    }

    /**
     * key($type, $zoneId)
     * ชื่อ key ใน Redis ของโซน
     *
     * @param string $type seat | seat-owner | standing | standing-qty
     * @param int $zoneId รหัสโซน
     * @return string ชื่อ key
     */
    private function key(string $type, int $zoneId): string
    {
        return self::KEY_PREFIX . $type . ':' . $zoneId;
    }

    /**
     * redis()
     * การเชื่อมต่อ Redis หลักของแอป (connection default ใน config/database.php)
     *
     * @return Connection การเชื่อมต่อ Redis
     */
    private function redis(): Connection
    {
        return Redis::connection();
    }
}
