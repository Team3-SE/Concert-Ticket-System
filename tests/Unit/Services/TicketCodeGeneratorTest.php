<?php

/**
 * TicketCodeGeneratorTest
 * ทดสอบการออกเลขตั๋วของคอนเสิร์ต
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Services;

use App\Models\Concert;
use App\Models\Ticket;
use App\Services\TicketCodeGenerator;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class TicketCodeGeneratorTest extends TestCase
{
    use CreatesTestingSchema;

    private Concert $concert;

    /**
     * setUp()
     * เตรียมข้อมูลก่อนทดสอบแต่ละเคส
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTestingSchema();
        $this->concert = Concert::create(['c_organization_id' => 1, 'name' => 'A', 'artist' => 'A', 'venue' => 'A', 'event_datetime' => now()->addDay(), 'status' => Concert::STATUS_ON_SALE, 'concert_code' => 'C0024']);
    }

    /**
     * test_first_code_starts_at_000001()
     * UT-TKT-011: ตั๋วใบแรกของคอนเสิร์ตได้เลข 000001 โดยไม่นับตั๋วของคอนเสิร์ตอื่น (Min) (BVA)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_first_code_starts_at_000001(): void
    {
        $this->ticket('TKT-C000025-000009', Ticket::STATUS_VALID);
        $this->assertSame(['TKT-C000024-000001'], $this->next(1));
    }

    /**
     * test_continues_after_latest_code_including_void()
     * UT-TKT-012: เลขตั๋วถัดไปนับรวมตั๋วที่ถูกยกเลิกแล้ว (Min+1 = 000002) (BVA)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_continues_after_latest_code_including_void(): void
    {
        $this->ticket('TKT-C000024-000001', Ticket::STATUS_VOID);
        $this->assertSame(['TKT-C000024-000002'], $this->next(1));
    }

    /**
     * test_returns_consecutive_codes_for_requested_count()
     * UT-TKT-013: ขอหลายเลขพร้อมกันได้เลขเรียงต่อเนื่อง และขอ 0 เลขได้รายการว่าง
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_returns_consecutive_codes_for_requested_count(): void
    {
        $this->ticket('TKT-C000024-000005', Ticket::STATUS_VALID);
        $this->assertSame(['TKT-C000024-000006', 'TKT-C000024-000007', 'TKT-C000024-000008'], $this->next(3));
        $this->assertSame([], $this->next(0));
    }

    /**
     * test_returns_sequence_999998()
     * UT-TKT-014: ออกเลขตั๋ว 999998 ได้ (Max-1) (3-value BVA)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_returns_sequence_999998(): void
    {
        $this->ticket('TKT-C000024-999997', Ticket::STATUS_VALID);
        $this->assertSame(['TKT-C000024-999998'], $this->next(1));
    }

    /**
     * test_accepts_max_sequence_999999()
     * UT-TKT-015: ออกเลขตั๋วสุดท้าย 999999 ได้ (Max) (3-value BVA)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_accepts_max_sequence_999999(): void
    {
        $this->ticket('TKT-C000024-999998', Ticket::STATUS_VALID);
        $this->assertSame(['TKT-C000024-999999'], $this->next(1));
    }

    /**
     * test_throws_when_sequence_is_exhausted()
     * UT-TKT-016: เมื่อเลขตั๋วเต็มแล้วระบบไม่ออกเลขใหม่ (Max+1) (3-value BVA)
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_throws_when_sequence_is_exhausted(): void
    {
        $this->ticket('TKT-C000024-999999', Ticket::STATUS_VALID);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ticket sequence is exhausted for concert C000024.');
        $this->next(1);
    }

    /**
     * test_requires_transaction()
     * UT-TKT-017: การขอเลขตั๋วนอก transaction ถูกปฏิเสธ เพื่อป้องกันเลขซ้ำ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_requires_transaction(): void
    {
        $this->expectException(LogicException::class);
        TicketCodeGenerator::nextCodes($this->concert, 1);
    }

    /**
     * next($count)
     * ขอเลขตั๋วภายใน transaction
     *
     * @param int $count จำนวนเลขที่ขอ
     * @return array ผลลัพธ์ที่ใช้ตรวจ
     */
    private function next(int $count): array
    {
        return DB::transaction(fn () => TicketCodeGenerator::nextCodes($this->concert, $count));
    }

    /**
     * ticket($code, $status)
     * สร้างตั๋วที่ใช้เลขนั้นแล้ว
     *
     * @param string $code เลขตั๋ว
     * @param string $status สถานะ
     * @return void ไม่มีค่าส่งกลับ
     */
    private function ticket(string $code, string $status): void
    {
        Ticket::create(['t_booking_id' => 1, 't_zone_id' => 1, 'ticket_code' => $code, 'qr_code' => $code, 'status' => $status, 'slot_no' => 1]);
    }
}
