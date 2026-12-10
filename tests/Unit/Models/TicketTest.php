<?php

/**
 * TicketTest
 * ทดสอบการตรวจสอบความถูกต้องของบัตร ข้อมูล snapshot การสร้าง QR และการบันทึกใช้งานบัตร
 * Author : Team 3
 * Created : 10/12/2569
 * Updated : 10/12/2569 Team 3
 */

namespace Tests\Unit\Models;

use App\Events\SalesStatsUpdated;
use App\Models\Concert;
use App\Models\CustomerOrder;
use App\Models\Ticket;
use App\Models\Zone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\Support\CreatesTestingSchema;
use Tests\TestCase;

class TicketTest extends TestCase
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
     * tearDown()
     * ล้างเวลาทดสอบที่ถูก freeze ไว้หลังจบแต่ละเคส
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * test_validate_ticket_returns_true_for_valid_unused_ticket()
     * UT-TKT-001: validateTicket() คืน true เมื่อ status=valid, is_used=false และมี zone
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_validate_ticket_returns_true_for_valid_unused_ticket(): void
    {
        $ticket = new Ticket([
            'status'  => Ticket::STATUS_VALID,
            'is_used' => false,
        ]);
        $ticket->setRelation('zone', new Zone(['name' => 'VIP']));

        $this->assertTrue($ticket->validateTicket());
    }

    /**
     * test_validate_ticket_returns_false_when_already_used()
     * UT-TKT-004: validateTicket() คืน false เมื่อบัตรถูกใช้แล้ว
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_validate_ticket_returns_false_when_already_used(): void
    {
        $ticket = new Ticket([
            'status'  => Ticket::STATUS_VALID,
            'is_used' => true,
        ]);
        $ticket->setRelation('zone', new Zone(['name' => 'VIP']));

        $this->assertFalse($ticket->validateTicket());
    }

    /**
     * test_validate_ticket_returns_false_when_status_not_valid()
     * UT-TKT-005: validateTicket() คืน false เมื่อสถานะบัตรไม่ใช่ valid
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_validate_ticket_returns_false_when_status_not_valid(): void
    {
        $ticket = new Ticket([
            'status'  => Ticket::STATUS_VOID,
            'is_used' => false,
        ]);
        $ticket->setRelation('zone', new Zone(['name' => 'VIP']));

        $this->assertFalse($ticket->validateTicket());
    }

    /**
     * test_validate_ticket_returns_false_when_zone_missing()
     * UT-TKT-006: validateTicket() คืน false เมื่อไม่มีข้อมูลโซน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_validate_ticket_returns_false_when_zone_missing(): void
    {
        $ticket = new Ticket([
            'status'  => Ticket::STATUS_VALID,
            'is_used' => false,
        ]);
        $ticket->setRelation('zone', null);

        $this->assertFalse($ticket->validateTicket());
    }

    /**
     * test_ticket_prefers_order_snapshot_for_zone_and_price()
     * UT-TKT-002: zoneName() และ unitPrice() ใช้ค่า snapshot จากคำสั่งซื้อก่อนข้อมูลโซนปัจจุบัน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_ticket_prefers_order_snapshot_for_zone_and_price(): void
    {
        $ticket = new Ticket();
        $ticket->setRelation('order', new CustomerOrder([
            'zone_name_snapshot'  => 'VIP Snapshot',
            'unit_price_snapshot' => 3500.00,
        ]));
        $ticket->setRelation('zone', new Zone([
            'name'  => 'VIP New',
            'price' => 4500.00,
        ]));

        $this->assertSame('VIP Snapshot', $ticket->zoneName());
        $this->assertSame(3500.00, $ticket->unitPrice());
    }

    /**
     * test_ticket_falls_back_when_order_is_missing()
     * UT-TKT-003: zoneName() fallback ไปที่ชื่อโซน และ unitPrice() คืน 0.0 เมื่อไม่มี order
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_ticket_falls_back_when_order_is_missing(): void
    {
        $ticket = new Ticket();
        $ticket->setRelation('order', null);
        $ticket->setRelation('zone', new Zone(['name' => 'Zone A']));

        $this->assertSame('Zone A', $ticket->zoneName());
        $this->assertSame(0.0, $ticket->unitPrice());
    }

    /**
     * test_zone_name_and_price_return_empty_when_order_and_zone_missing()
     * UT-TKT-007: zoneName() คืนค่าว่างและ unitPrice() คืน 0.0 เมื่อไม่มีทั้ง order และ zone
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_zone_name_and_price_return_empty_when_order_and_zone_missing(): void
    {
        $ticket = new Ticket();
        $ticket->setRelation('order', null);
        $ticket->setRelation('zone', null);

        $this->assertSame('', $ticket->zoneName());
        $this->assertSame(0.0, $ticket->unitPrice());
    }

    /**
     * test_generate_qr_persists_sha256_token()
     * UT-TKT-008: generateQR() สร้างแฮช SHA-256 และบันทึกลงในฐานข้อมูล
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_generate_qr_persists_sha256_token(): void
    {
        $now = Carbon::create(2026, 11, 15, 9, 0, 0);
        Carbon::setTestNow($now);

        $ticket = Ticket::create([
            't_booking_id' => 1,
            't_zone_id'    => 1,
            'ticket_code'  => 'TKT-C000001-000001',
            'qr_code'      => null,
            'status'       => Ticket::STATUS_VALID,
            'is_used'      => false,
            'slot_no'      => 1,
        ]);

        $expectedHash = hash('sha256', $ticket->t_id . 'TKT-C000001-000001' . $now->timestamp);
        $qr = $ticket->generateQR();

        $this->assertSame($expectedHash, $qr);
        $this->assertSame($expectedHash, $ticket->fresh()->qr_code);
    }

    /**
     * test_mark_as_used_updates_flag_and_emits_stats_changed()
     * UT-TKT-009: markAsUsed() อัปเดต is_used=true และแจ้งสถิติเช็กอินแบบ Realtime เมื่อมีโซน
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_mark_as_used_updates_flag_and_emits_stats_changed(): void
    {
        Event::fake();

        $concert = Concert::create([
            'c_organization_id' => 1,
            'name'              => 'Checkin Concert',
            'artist'            => 'Artist',
            'venue'             => 'Hall',
            'status'            => Concert::STATUS_ON_SALE,
            'concert_code'      => 'C0020',
        ]);

        $zone = Zone::create([
            'z_concert_id' => $concert->c_id,
            'name'         => 'Zone A',
            'zone_type'    => Zone::TYPE_STANDING,
            'price'        => 1000,
            'capacity'     => 50,
        ]);

        $ticket = Ticket::create([
            't_booking_id' => 1,
            't_zone_id'    => $zone->z_id,
            'ticket_code'  => 'TKT-C000020-000001',
            'qr_code'      => 'qr-1',
            'status'       => Ticket::STATUS_VALID,
            'is_used'      => false,
            'slot_no'      => 1,
        ]);

        $ticket->markAsUsed();

        $this->assertTrue($ticket->fresh()->is_used);
        Event::assertDispatched(SalesStatsUpdated::class);
    }

    /**
     * test_mark_as_used_skips_realtime_when_zone_missing()
     * UT-TKT-010: markAsUsed() อัปเดต is_used=true โดยไม่ส่ง SalesStatsUpdated เมื่อไม่มี t_zone_id
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_mark_as_used_skips_realtime_when_zone_missing(): void
    {
        Event::fake();

        $ticket = Ticket::create([
            't_booking_id' => 1,
            't_zone_id'    => null,
            'ticket_code'  => 'TKT-C000020-000002',
            'qr_code'      => 'qr-2',
            'status'       => Ticket::STATUS_VALID,
            'is_used'      => false,
            'slot_no'      => 1,
        ]);

        $ticket->markAsUsed();

        $this->assertTrue($ticket->fresh()->is_used);
        Event::assertNotDispatched(SalesStatsUpdated::class);
    }
}
