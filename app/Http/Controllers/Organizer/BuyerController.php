<?php

/**
 * BuyerController
 * หน้ารายการผู้ซื้อตั๋วของ Organizer: เลือกคอนเสิร์ต ค้นหา กรองโซน/สถานะ แบ่งหน้า และออกตั๋วใหม่
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 10/12/2569 67160141 พรไพลิน ศรีภา
 * Updated : 11/12/2569 67160304 ลลนา ด่านประสิทธิ์ (ย้ายตรรกะออกตั๋วใหม่ไป TicketReissueService, เปลี่ยนข้ามโซนได้ทุกโซน)
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\ReissueTicketRequest;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\Ticket;
use App\Models\Zone;
use App\Services\BuyerListService;
use App\Services\SeatMapService;
use App\Services\TicketReissueService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BuyerController extends Controller
{
    // ความยาวคำค้นหาสูงสุด (เท่ากับหน้าจัดการคอนเสิร์ต)
    private const MAX_SEARCH_LENGTH = 120;

    /**
     * __construct($buyers)
     * รับ Service ที่ดึงข้อมูลรายการผู้ซื้อตั๋ว
     *
     * @param BuyerListService $buyers ข้อมูลรายการผู้ซื้อตั๋ว
     * @param TicketReissueService $reissueService Service ออกตั๋วใหม่
     */
    public function __construct(
        private readonly BuyerListService $buyers,
        private readonly TicketReissueService $reissueService
    ) {
    }

    /**
     * index($request)
     * แสดงตารางผู้ซื้อของคอนเสิร์ตที่เลือก (?concert_id=) ถ้าไม่ส่งจะใช้คอนเสิร์ตแรกใน dropdown
     * คอนเสิร์ตขององค์กรอื่น หรือที่ยังไม่เปิดขาย ได้ 404
     *
     * @param Request $request concert_id, q, zone_id, status, page
     * @return View organizer.buyers.index
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'concert_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:' . self::MAX_SEARCH_LENGTH],
            'zone_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(BuyerListService::STATUS_LABELS))],
        ]);
        $filters = [
            'q' => trim((string) ($validated['q'] ?? '')),
            'zone_id' => (string) ($validated['zone_id'] ?? ''),
            'status' => (string) ($validated['status'] ?? ''),
        ];

        $organizationId = $this->getOrganizationId();
        $concerts = $this->buyers->concertsForPicker($organizationId);
        $concertId = (int) ($validated['concert_id'] ?? ($concerts[0]['id'] ?? 0));
        $selectedConcert = collect($concerts)->firstWhere('id', $concertId);

        if (isset($validated['concert_id']) && ! $selectedConcert) {
            abort(404, 'ไม่พบคอนเสิร์ตนี้ในองค์กรของคุณ หรือยังไม่เปิดขาย');
        }

        $concert = $selectedConcert
            ? Concert::query()->where('c_organization_id', $organizationId)->findOrFail($concertId)
            : null;

        return view('organizer.buyers.index', [
            'concerts' => $concerts,
            'selectedConcert' => $selectedConcert,
            'zones' => $concert ? $this->buyers->zones($concert) : [],
            'zoneColors' => $concert ? $this->buyers->zoneColors($concert) : [],
            'statusOptions' => BuyerListService::STATUS_LABELS,
            'statusBadges' => BuyerListService::STATUS_BADGES,
            'filters' => $filters,
            'rows' => $concert
                ? $this->buyers->paginate($concert, $filters)
                : new LengthAwarePaginator([], 0, BuyerListService::PER_PAGE),
        ]);
    }

    /**
     * seatMap($request, $ticketId)
     * ส่งข้อมูลผู้ซื้อและผังที่นั่งของตั๋วที่ผู้จัดในองค์กรเป็นเจ้าของ
     *
     * @param Request $request zone_id (optional)
     * @param int $ticketId รหัสตั๋ว
     * @return JsonResponse ข้อมูลสำหรับ popup ออกตั๋วใหม่
     */
    public function seatMap(Request $request, int $ticketId): JsonResponse
    {
        $validated = $request->validate(['zone_id' => ['nullable', 'integer']]);
        $organizationId = $this->getOrganizationId();

        $ticket = $this->queryOwnedTickets($organizationId)
            ->with(['booking.customer', 'booking.customerOrder', 'booking.zone.concert', 'zone', 'seat'])
            ->findOrFail($ticketId);
        $booking = $ticket->booking;
        $concert = $booking->zone->concert;
        $this->reissueService->assertReissuable($ticket, $booking, $concert);
        abort_unless($ticket->zone && (int) $ticket->zone->z_concert_id === (int) $concert->c_id, 404, 'ไม่พบโซนของตั๋วใบนี้ในคอนเสิร์ต');

        if ($booking->isStanding()) {
            abort_unless($ticket->zone->isStanding(), 404, 'โซนของตั๋วไม่ตรงกับการจอง');

            return response()->json([
                'ticket' => $this->buildTicketDetails($ticket, $booking, $ticket->zone),
                'buyer' => $this->buildBuyerDetails($booking),
                'payment_status' => ['value' => $booking->paymentStatus(), 'label' => $booking->paymentStatusLabel()],
                'zone_id' => (int) $ticket->t_zone_id,
                'zones' => [],
                'seat_map' => null,
            ]);
        }

        // เลือกที่นั่งใหม่ได้ทุกโซนที่นั่งของคอนเสิร์ต (ไม่เทียบราคา)
        $zones = $this->querySeatedZones($concert)->get();
        $zoneId = (int) ($validated['zone_id'] ?? $ticket->t_zone_id);
        $selectedZone = $zones->firstWhere('z_id', $zoneId);
        abort_unless($selectedZone, 404, 'ไม่พบโซนนี้ในคอนเสิร์ต');

        return response()->json([
            'ticket' => $this->buildTicketDetails($ticket, $booking, $ticket->zone),
            'buyer' => $this->buildBuyerDetails($booking),
            'payment_status' => ['value' => $booking->paymentStatus(), 'label' => $booking->paymentStatusLabel()],
            'zone_id' => (int) $selectedZone->z_id,
            'zones' => $zones->map(fn (Zone $zone) => [
                'id' => (int) $zone->z_id,
                'name' => (string) $zone->name,
                'color' => $zone->color ?: SeatMapService::DEFAULT_ZONE_COLOR,
                'can_move' => true,
            ])->values(),
            'seat_map' => SeatMapService::forZone(
                $selectedZone,
                (int) $selectedZone->z_id === (int) $ticket->t_zone_id ? (int) $ticket->t_seat_id : null
            ),
        ]);
    }

    /**
     * reissue($request, $ticketId)
     * ยกเลิกตั๋วเดิมและออกตั๋วใหม่ที่ที่นั่งใหม่ (เปลี่ยนข้ามโซนได้) โดยให้ TicketReissueService ทำใน transaction
     *
     * @param ReissueTicketRequest $request seat_id ที่นั่งใหม่
     * @param int $ticketId รหัสตั๋วเดิม
     * @return JsonResponse { ok, ticketCode, seatLabel } หรือ 422 พร้อมข้อความเมื่อออกตั๋วใหม่ไม่ได้
     */
    public function reissue(ReissueTicketRequest $request, int $ticketId): JsonResponse
    {
        $ticket = $this->queryOwnedTickets($this->getOrganizationId())->findOrFail($ticketId);

        $newTicket = $this->reissueService->reissue(
            $ticket,
            (int) $request->validated('seat_id'),
            Auth::user(),
            $request->ip()
        );

        return response()->json([
            'ok' => true,
            'ticketCode' => $newTicket->ticket_code,
            'seatLabel' => $newTicket->seat_label_snapshot,
        ]);
    }

    /**
     * getOrganizationId()
     * รหัสองค์กรของผู้จัดที่เข้าสู่ระบบ
     *
     * @return int รหัสองค์กร
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 403 เมื่อบัญชียังไม่ได้ผูกกับองค์กร
     */
    private function getOrganizationId(): int
    {
        $organizationId = Auth::user()->u_organization_id;
        abort_if(! $organizationId, 403, 'บัญชีผู้จัดยังไม่ได้ผูกกับองค์กร');

        return (int) $organizationId;
    }

    /**
     * queryOwnedTickets($organizationId)
     * ตั๋วของคอนเสิร์ตที่องค์กรนี้เป็นเจ้าของ
     *
     * @param int $organizationId รหัสองค์กร
     * @return Builder query ของ ticket
     */
    private function queryOwnedTickets(int $organizationId): Builder
    {
        return Ticket::query()->whereHas('booking.zone.concert', fn (Builder $query) => $query
            ->where('concert.c_organization_id', $organizationId));
    }

    /**
     * querySeatedZones($concert)
     * โซนที่นั่งทั้งหมดของคอนเสิร์ต (ไม่รวมโซนยืน)
     *
     * @param Concert $concert คอนเสิร์ต
     * @return Builder query ของ zone
     */
    private function querySeatedZones(Concert $concert): Builder
    {
        return Zone::query()
            ->where('z_concert_id', $concert->c_id)
            ->where('zone_type', Zone::TYPE_SEATED)
            ->orderBy('z_id');
    }

    /**
     * buildTicketDetails($ticket, $booking, $zone)
     * ข้อมูลตั๋วที่แสดงใน popup ออกตั๋วใหม่
     *
     * @param Ticket $ticket ตั๋ว
     * @param Booking $booking การจองของตั๋ว
     * @param Zone $zone โซนของตั๋ว
     * @return array ข้อมูลตั๋ว
     */
    private function buildTicketDetails(Ticket $ticket, Booking $booking, Zone $zone): array
    {
        return [
            'id' => (int) $ticket->t_id,
            'order_code' => (string) ($booking->customerOrder?->order_code ?: $booking->order_code_reserved),
            'ticket_code' => (string) $ticket->ticket_code,
            'zone_name' => (string) ($zone->name ?: $booking->zone_name_snapshot),
            'zone_color' => $zone->color ?: SeatMapService::DEFAULT_ZONE_COLOR,
            'seat_label' => $ticket->seat_label_snapshot,
            'is_standing' => $booking->isStanding(),
        ];
    }

    /**
     * buildBuyerDetails($booking)
     * ชื่อและเบอร์โทรผู้ซื้อที่แสดงใน popup (ใช้ข้อมูล ณ เวลาที่ซื้อก่อน)
     *
     * @param Booking $booking การจอง
     * @return array name, phone
     */
    private function buildBuyerDetails(Booking $booking): array
    {
        $order = $booking->customerOrder;
        $customer = $booking->customer;
        $name = trim((string) ($order?->user_firstname_snapshot ?? $customer?->first_name) . ' '
            . (string) ($order?->user_lastname_snapshot ?? $customer?->last_name));

        return [
            'name' => $name !== '' ? BuyerListService::NAME_PREFIX . $name : '-',
            'phone' => (string) ($order?->user_phone_snapshot ?: $customer?->phone ?: '-'),
        ];
    }
}
