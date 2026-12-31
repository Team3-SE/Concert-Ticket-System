<?php

/**
 * BuyerListService
 * query ของหน้ารายการผู้ซื้อตั๋ว: คอนเสิร์ตใน dropdown, โซน และตาราง 1 แถวต่อตั๋ว (การจองที่ยังไม่ออกตั๋ว = 1 แถว "ยังไม่ออกตั๋ว")
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 25/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Services;

use App\Models\Booking;
use App\Models\Concert;
use App\Models\Ticket;
use App\Models\Zone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class BuyerListService
{
    /* จำนวนแถวต่อหน้า */
    public const PER_PAGE = 10;

    /* ข้อความสถานะการชำระเงิน (ค่าใน ?status= → ข้อความตาม Figma) ใช้ทั้งตัวกรองและป้ายในตาราง */
    public const STATUS_LABELS = [
        Booking::PAYMENT_PENDING => 'รอชำระเงิน',
        Booking::PAYMENT_PAID    => 'ชำระแล้ว',
        Booking::PAYMENT_FAILED  => 'ล้มเหลว',
        Booking::PAYMENT_EXPIRED => 'หมดอายุ',
    ];

    /* สีป้ายสถานะ (ค่าใน ?status= → คลาส .bo-badge--*) */
    public const STATUS_BADGES = [
        Booking::PAYMENT_PENDING => 'warning',
        Booking::PAYMENT_PAID    => 'success',
        Booking::PAYMENT_FAILED  => 'danger',
        Booking::PAYMENT_EXPIRED => 'muted',
    ];

    /* คำนำหน้าชื่อผู้ซื้อ (ตาม Figma) */
    public const NAME_PREFIX = 'คุณ';

    /* ข้อความที่นั่งของการจองโซนยืน */
    private const STANDING_TEXT = 'โซนยืน';

    /* สถานะคอนเสิร์ตที่ยังไม่เปิดขาย จึงไม่แสดงใน dropdown */
    private const NOT_ON_SALE_YET = [Concert::STATUS_UNPUBLISHED, Concert::STATUS_SCHEDULED];

    /**
     * concertsForPicker($organizationId)
     * คอนเสิร์ตขององค์กรที่เปิดขายแล้วและยังไม่ถึงเวลาแสดง (เรียงงานล่าสุดก่อน) สำหรับ dropdown "เลือกคอนเสิร์ต"
     * คอนเสิร์ตที่แสดงจบแล้วไม่แสดง เหมือนหน้าตรวจสอบสิทธิ์เข้างาน
     *
     * @param int $organizationId รหัสองค์กร
     * @return array [['id', 'name', 'artist'], ...]
     */
    public function concertsForPicker(int $organizationId): array
    {
        return Concert::query()
            ->where('c_organization_id', $organizationId)
            ->orderByDesc('event_datetime')
            ->get()
            ->reject(fn (Concert $concert) => $concert->hasEnded()
                || in_array($concert->displayStatus(), self::NOT_ON_SALE_YET, true))
            ->map(fn (Concert $concert) => [
                'id' => (int) $concert->c_id,
                'name' => (string) $concert->name,
                'artist' => (string) $concert->artist,
            ])
            ->values()
            ->all();
    }

    /**
     * zones($concert)
     * โซนของคอนเสิร์ตสำหรับตัวกรองโซน
     *
     * @param Concert $concert คอนเสิร์ตที่เลือก
     * @return array [zone_id => ชื่อโซน]
     */
    public function zones(Concert $concert): array
    {
        return Zone::query()->where('z_concert_id', $concert->c_id)->orderBy('z_id')->pluck('name', 'z_id')->all();
    }

    /**
     * zoneColors($concert)
     * สีของแต่ละโซนสำหรับตัวกรองโซน (โซนที่ไม่ได้ตั้งสีใช้สีเริ่มต้นเดียวกับผังที่นั่ง)
     *
     * @param Concert $concert คอนเสิร์ตที่เลือก
     * @return array [zone_id => '#RRGGBB']
     */
    public function zoneColors(Concert $concert): array
    {
        return Zone::query()->where('z_concert_id', $concert->c_id)->pluck('color', 'z_id')
            ->map(fn ($color) => $color ?: SeatMapService::DEFAULT_ZONE_COLOR)
            ->all();
    }

    /**
     * paginate($concert, $filters)
     * ตารางผู้ซื้อของคอนเสิร์ต พร้อมค้นหา (Order ID, Ticket ID, ชื่อ, เลขที่นั่ง) กรองโซน/สถานะ และแบ่งหน้า
     *
     * @param Concert $concert คอนเสิร์ตที่เลือก
     * @param array $filters ['q' => string, 'zone_id' => string, 'status' => string]
     * @return LengthAwarePaginator แถวตามรูปแบบที่ organizer/buyers/index.blade.php ใช้
     */
    public function paginate(Concert $concert, array $filters): LengthAwarePaginator
    {
        // ใช้ alias "booking" เพื่อให้ scope wherePaymentStatus และ paymentStatus() ของ Booking ใช้กับผลลัพธ์ได้ตรง ๆ
        $query = Booking::query()->fromSub($this->buildRowsQuery((int) $concert->c_id), 'booking');

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(fn ($match) => $match
                ->where('order_code', 'like', $like)
                ->orWhere('ticket_code', 'like', $like)
                // ตารางแสดงชื่อพร้อมคำนำหน้า จึงต้องค้นแบบมี "คุณ" นำหน้าได้ด้วย
                ->orWhereRaw('CONCAT(?, buyer_name) LIKE ?', [self::NAME_PREFIX, $like])
                ->orWhere('seat_text', 'like', $like));
        }
        if (($filters['zone_id'] ?? '') !== '') {
            $query->where('zone_id', (int) $filters['zone_id']);
        }
        if (($filters['status'] ?? '') !== '') {
            $query->wherePaymentStatus($filters['status']);
        }

        $isCompleted = $concert->displayStatus() === Concert::DISPLAY_COMPLETED;

        $query->orderByDesc('booking_date')->orderBy('order_code')->orderBy('slot_no');
        $rows = $query->paginate(self::PER_PAGE);
        // เลขหน้าเกินหน้าสุดท้าย: แสดงหน้าสุดท้ายแทนตารางว่าง
        if ($rows->currentPage() > $rows->lastPage()) {
            $rows = $query->paginate(self::PER_PAGE, ['*'], 'page', $rows->lastPage());
        }

        return $rows
            ->withQueryString()
            ->through(fn (Booking $row) => $this->presentRow($row, $isCompleted));
    }

    /**
     * buildRowsQuery($concertId)
     * รวม 2 ชุดข้อมูล: ตั๋วที่ใช้งานได้ (1 แถวต่อตั๋ว) + การจองที่ยังไม่มีตั๋ว (1 แถวต่อการจอง)
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @return \Illuminate\Database\Query\Builder query ของแถวทั้งหมด
     */
    private function buildRowsQuery(int $concertId): \Illuminate\Database\Query\Builder
    {
        // Order ID เกิดตอนกดจอง (order_code_reserved) หลังจ่ายเงินมีค่าเท่ากับ user_order.order_code
        $orderCode = 'COALESCE(b.order_code_reserved, uo.order_code)';
        // ชื่อจาก snapshot ตอนจ่ายเงิน ถ้ายังไม่มี order ใช้ชื่อในบัญชีผู้จอง
        $buyerName = "TRIM(CONCAT(COALESCE(uo.user_firstname_snapshot, u.first_name, ''), ' ', COALESCE(uo.user_lastname_snapshot, u.last_name, '')))";
        $zoneName = 'COALESCE(b.zone_name_snapshot, z.name)';
        $isStanding = 'COALESCE(b.standing_quantity, 0) > 0';
        $base = fn () => DB::table('booking as b')
            ->join('zone as z', 'z.z_id', '=', 'b.b_zone_id')
            ->leftJoin('app_user as u', 'u.u_id', '=', 'b.b_user_id')
            ->leftJoin('user_order as uo', 'uo.uo_booking_id', '=', 'b.b_id')
            ->where('z.z_concert_id', $concertId);

        $tickets = $base()
            ->join('ticket as t', 't.t_booking_id', '=', 'b.b_id')
            ->join('zone as ticket_zone', 'ticket_zone.z_id', '=', 't.t_zone_id')
            ->where('t.status', Ticket::STATUS_VALID)
            ->selectRaw("t.t_id AS ticket_id, {$orderCode} AS order_code, t.ticket_code, {$buyerName} AS buyer_name")
            ->selectRaw("CONCAT(ticket_zone.name, ' : ', IF({$isStanding}, ?, COALESCE(t.seat_label_snapshot, '-'))) AS seat_text", [self::STANDING_TEXT])
            ->selectRaw('ticket_zone.z_id AS zone_id, b.booking_date, b.status, b.expiry_time, t.is_used, t.slot_no')
            ->selectRaw("{$isStanding} AS is_standing");

        $bookingsWithoutTicket = $base()
            ->whereNotExists(fn ($ticket) => $ticket->from('ticket')
                ->whereColumn('ticket.t_booking_id', 'b.b_id')
                ->where('ticket.status', Ticket::STATUS_VALID))
            ->selectRaw("NULL AS ticket_id, {$orderCode} AS order_code, NULL AS ticket_code, {$buyerName} AS buyer_name")
            // ที่นั่งใช้ subquery GROUP_CONCAT ห้าม join booking_seat ตรง ๆ เพราะแถวจะคูณกัน
            ->selectRaw("CONCAT({$zoneName}, ' : ', IF({$isStanding}, ?, COALESCE((SELECT GROUP_CONCAT(bs.seat_label_snapshot ORDER BY bs.seat_label_snapshot SEPARATOR ', ') FROM booking_seat bs WHERE bs.bs_booking_id = b.b_id), '-'))) AS seat_text", [self::STANDING_TEXT])
            ->selectRaw('z.z_id AS zone_id, b.booking_date, b.status, b.expiry_time, 0 AS is_used, 0 AS slot_no')
            ->selectRaw("{$isStanding} AS is_standing");

        return $tickets->unionAll($bookingsWithoutTicket);
    }

    /**
     * presentRow($row, $isCompleted)
     * แปลงแถวจาก query เป็นข้อมูลที่ view ใช้
     *
     * @param Booking $row แถวจาก buildRowsQuery (ผ่าน alias booking)
     * @param bool $isCompleted คอนเสิร์ตจบแล้วหรือไม่ (จบแล้ว = ออกตั๋วใหม่ไม่ได้)
     * @return array แถวของตาราง
     */
    private function presentRow(Booking $row, bool $isCompleted): array
    {
        $status = $row->paymentStatus();
        $bookedAt = $row->booking_date;

        return [
            'ticket_id' => $row->ticket_id !== null ? (int) $row->ticket_id : null,
            'order_code' => (string) $row->order_code,
            'ticket_code' => $row->ticket_code,
            'buyer_name' => $row->buyer_name !== '' ? self::NAME_PREFIX . $row->buyer_name : '-',
            'seat_text' => (string) $row->seat_text,
            'booked_at' => $bookedAt ? $bookedAt->thDateShort() . ' (' . $bookedAt->format('H:i') . ')' : '-',
            'status' => $status,
            'is_standing' => (bool) $row->is_standing,
            // ตั๋วโซนยืนไม่มีที่นั่งให้เปลี่ยน จึงออกตั๋วใหม่ไม่ได้
            'can_reissue' => $status === Booking::PAYMENT_PAID && $row->ticket_id !== null && ! $row->is_standing && ! $row->is_used && ! $isCompleted,
        ];
    }
}
