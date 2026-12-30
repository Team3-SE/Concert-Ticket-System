<?php

/**
 * TicketCodeGenerator
 * ออกเลขตั๋ว TKT-{รหัสคอนเสิร์ต 7 ตัว}-{ลำดับ 6 หลัก} เช่น TKT-C000024-000187 และค่า qr_code ของตั๋ว
 * ใช้ร่วมกันระหว่างการออกตั๋วหลังชำระเงิน (User/TicketController) และการออกตั๋วใหม่ฝั่ง Organizer
 * ย้ายมาจาก TicketController::findLastTicketSequence()
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 31/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Services;

use App\Models\Concert;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

class TicketCodeGenerator
{
    /* ลำดับสูงสุดของเลขตั๋วต่อคอนเสิร์ต (6 หลัก) */
    public const MAX_SEQUENCE = 999999;

    /**
     * nextCodes($concert, $count)
     * ออกเลขตั๋วถัดไปของคอนเสิร์ตจำนวน $count เลข ต้องเรียกภายใน DB::transaction
     * (ล็อกแถวคอนเสิร์ตด้วย lockForUpdate ให้ก่อน เพื่อไม่ให้สองรายการได้เลขซ้ำกัน)
     *
     * @param Concert $concert คอนเสิร์ตของตั๋ว
     * @param int $count จำนวนเลขที่ต้องการ
     * @return array<int, string> เลขตั๋วเรียงตามลำดับ
     */
    public static function nextCodes(Concert $concert, int $count): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('TicketCodeGenerator::nextCodes() must run inside DB::transaction().');
        }

        Concert::query()->whereKey($concert->getKey())->lockForUpdate()->value('c_id');

        $concertCode = $concert->publicCode();   // C0024 -> C000024 (Concert::publicCode)
        $lastSequence = self::findLastSequence($concertCode);

        if ($lastSequence + $count > self::MAX_SEQUENCE) {
            throw new RuntimeException("Ticket sequence is exhausted for concert {$concertCode}.");
        }

        return array_map(
            fn (int $sequence) => sprintf('TKT-%s-%06d', $concertCode, $sequence),
            $count > 0 ? range($lastSequence + 1, $lastSequence + $count) : []
        );
    }

    /**
     * makeQrCode($seed)
     * สร้างค่า qr_code แบบสุ่มที่เดาไม่ได้ (sha256 ของ seed + UUID) ตั๋วใหม่จึงได้ QR ไม่ซ้ำกับใบเดิม
     *
     * @param string $seed ข้อมูลประกอบ เช่น รหัสคำสั่งซื้อ + รหัสที่นั่ง
     * @return string ค่า qr_code 64 ตัวอักษร
     */
    public static function makeQrCode(string $seed): string
    {
        return hash('sha256', $seed . Str::uuid());
    }

    /**
     * findLastSequence($concertCode)
     * หาเลขลำดับตั๋วล่าสุดของคอนเสิร์ต (รวมตั๋วที่ถูก void แล้ว เพื่อไม่ให้เลขซ้ำ)
     *
     * @param string $concertCode รหัสคอนเสิร์ต 7 ตัว เช่น C000024
     * @return int เลขลำดับล่าสุด (ยังไม่มีตั๋ว = 0)
     */
    private static function findLastSequence(string $concertCode): int
    {
        $prefix = "TKT-{$concertCode}-";

        // อ่านเฉพาะเลขสูงสุดจาก UNIQUE index (ลำดับมี 6 หลักเท่ากันเสมอ เรียงตามตัวอักษรจึงเท่ากับเรียงตามตัวเลข)
        // lockForUpdate = อ่านค่าล่าสุดที่ commit แล้ว ไม่ใช่ snapshot เก่าของ transaction ที่รอล็อกคอนเสิร์ตอยู่
        $lastCode = Ticket::query()
            ->whereBetween('ticket_code', [$prefix . '000000', $prefix . self::MAX_SEQUENCE])
            ->where('ticket_code', 'like', $prefix . '______')
            ->orderByDesc('ticket_code')
            ->lockForUpdate()
            ->value('ticket_code');

        return $lastCode === null ? 0 : (int) substr((string) $lastCode, -6);
    }
}
