<?php

/**
 * BuyerController
 * หน้ารายการผู้ซื้อตั๋วของ Organizer: เลือกคอนเสิร์ต ค้นหา กรองโซน/สถานะ แบ่งหน้า และออกตั๋วใหม่
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\Zone;
use App\Services\BuyerListService;
use App\Services\SeatMapService;
use App\Services\TicketCodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BuyerController extends Controller
{
    /* ความยาวคำค้นหาสูงสุด (เท่ากับหน้าจัดการคอนเสิร์ต) */
    private const MAX_SEARCH_LENGTH = 120;

    public function __construct(private readonly BuyerListService $buyers)
    {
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

        $organizationId = Auth::user()->u_organization_id;

        abort_if(! $organizationId, 403, 'บัญชีผู้จัดยังไม่ได้ผูกกับองค์กร');

        $concerts = $this->buyers->concertsForPicker((int) $organizationId);
        $concertId = (int) ($validated['concert_id'] ?? ($concerts[0]['id'] ?? 0));
        $selectedConcert = collect($concerts)->firstWhere('id', $concertId);

        if ($concertId && ! $selectedConcert) {
            abort(404);
        }

        $concert = $selectedConcert
            ? Concert::query()->where('c_organization_id', $organizationId)->findOrFail($concertId)
            : null;

        return view('organizer.buyers.index', [
            'concerts' => $concerts,
            'selectedConcert' => $selectedConcert,
            'zones' => $concert ? $this->buyers->zones($concert) : [],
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
        $organizationId = $this->organizationId();

        $ticket = $this->ownedTickets($organizationId)
            ->with(['booking.customer', 'booking.customerOrder', 'booking.zone.concert', 'zone', 'seat'])
            ->findOrFail($ticketId);
        $booking = $ticket->booking;
        $concert = $booking->zone->concert;
        $this->assertReissuable($ticket, $booking, $concert);
        abort_unless($ticket->zone && (int) $ticket->zone->z_concert_id === (int) $concert->c_id, 404);

        if ($booking->isStanding()) {
            abort_unless($ticket->zone->isStanding(), 404);

            return response()->json([
                'ticket' => $this->ticketDetails($ticket, $booking, $ticket->zone),
                'buyer' => $this->buyerDetails($booking),
                'payment_status' => ['value' => $booking->paymentStatus(), 'label' => $booking->paymentStatusLabel()],
                'zone_id' => (int) $ticket->t_zone_id,
                'zones' => [],
                'seat_map' => null,
            ]);
        }

        $zones = $this->eligibleSeatedZones($booking, $concert);
        $zoneId = (int) ($validated['zone_id'] ?? $ticket->t_zone_id);
        $selectedZone = $zones->firstWhere('z_id', $zoneId);
        abort_unless($selectedZone, 422, 'เลือกโซนที่ราคาเท่ากับตั๋วเดิมเท่านั้น');

        return response()->json([
            'ticket' => $this->ticketDetails($ticket, $booking, $ticket->zone),
            'buyer' => $this->buyerDetails($booking),
            'payment_status' => ['value' => $booking->paymentStatus(), 'label' => $booking->paymentStatusLabel()],
            'zone_id' => (int) $selectedZone->z_id,
            'zones' => $zones->map(fn (Zone $zone) => [
                'id' => (int) $zone->z_id,
                'name' => (string) $zone->name,
                'color' => $zone->color ?: SeatMapService::DEFAULT_ZONE_COLOR,
            ])->values(),
            'seat_map' => SeatMapService::forZone(
                $selectedZone,
                (int) $selectedZone->z_id === (int) $ticket->t_zone_id ? (int) $ticket->t_seat_id : null
            ),
        ]);
    }

    /**
     * reissue($request, $ticketId)
     * ยกเลิกตั๋วเดิมและออกตั๋วใหม่ โดยเปลี่ยนที่นั่งได้เฉพาะโซนราคาเท่าเดิม
     *
     * @param Request $request seat_id (ไม่มีเมื่อเป็นตั๋วโซนยืน)
     * @param int $ticketId รหัสตั๋วเดิม
     * @return JsonResponse ตั๋วใหม่ที่ออกสำเร็จ
     */
    public function reissue(Request $request, int $ticketId): JsonResponse
    {
        $validated = $request->validate(['seat_id' => ['nullable', 'integer']]);
        $organizationId = $this->organizationId();

        $replacement = DB::transaction(function () use ($ticketId, $organizationId, $validated, $request) {
            $ticket = $this->ownedTickets($organizationId)
                ->lockForUpdate()
                ->findOrFail($ticketId);
            $booking = Booking::query()->whereKey($ticket->t_booking_id)->lockForUpdate()->firstOrFail();
            $purchaseZone = Zone::query()->whereKey($booking->b_zone_id)->firstOrFail();
            $concert = Concert::query()->whereKey($purchaseZone->z_concert_id)->lockForUpdate()->firstOrFail();
            $this->assertReissuable($ticket, $booking, $concert);
            $currentZone = Zone::query()->whereKey($ticket->t_zone_id)->firstOrFail();
            abort_unless(
                (int) $currentZone->z_concert_id === (int) $concert->c_id
                    && ($booking->isStanding()
                        ? $currentZone->isStanding()
                        : $currentZone->zone_type === Zone::TYPE_SEATED
                            && (string) $currentZone->price === (string) $booking->zone_price_snapshot),
                404
            );

            if ($booking->isStanding()) {
                if (($validated['seat_id'] ?? null) !== null) {
                    throw ValidationException::withMessages(['seat_id' => 'ตั๋วโซนยืนไม่ต้องเลือกที่นั่ง']);
                }

                $zone = Zone::query()
                    ->whereKey($ticket->t_zone_id)
                    ->where('z_concert_id', $concert->c_id)
                    ->where('zone_type', Zone::TYPE_STANDING)
                    ->firstOrFail();
                $seat = null;
                $seatLabel = 'บัตรยืน';
            } else {
                if (empty($validated['seat_id'])) {
                    throw ValidationException::withMessages(['seat_id' => 'กรุณาเลือกที่นั่งใหม่']);
                }

                $eligibleZones = $this->eligibleSeatedZones($booking, $concert);
                $seat = Seat::query()
                    ->whereKey($validated['seat_id'])
                    ->first();

                if (! $seat || ! $eligibleZones->contains('z_id', (int) $seat->s_zone_id)) {
                    throw ValidationException::withMessages(['seat_id' => 'ที่นั่งนี้ไม่อยู่ในโซนที่สามารถเปลี่ยนได้']);
                }

                $seatIds = collect([$ticket->t_seat_id, $seat->s_id])
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->sort()
                    ->all();
                $lockedSeats = Seat::query()
                    ->whereIn('s_id', $seatIds)
                    ->orderBy('s_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('s_id');
                $seat = $lockedSeats->get((int) $seat->s_id);
                $oldSeat = $ticket->t_seat_id === null ? null : $lockedSeats->get((int) $ticket->t_seat_id);

                if (! $seat || ! $oldSeat || (int) $oldSeat->s_zone_id !== (int) $ticket->t_zone_id) {
                    throw ValidationException::withMessages(['seat_id' => 'ไม่พบข้อมูลที่นั่ง กรุณาโหลดผังใหม่']);
                }

                if (
                    strtoupper((string) $seat->seat_status) !== Seat::SEAT_AVAILABLE
                    || ((int) $seat->s_id !== (int) $ticket->t_seat_id && $seat->displayStatus() !== Seat::DISPLAY_AVAILABLE)
                    || Ticket::query()->where('t_seat_id', $seat->s_id)
                        ->where('status', Ticket::STATUS_VALID)
                        ->where('t_id', '!=', $ticket->t_id)
                        ->exists()
                ) {
                    throw ValidationException::withMessages(['seat_id' => 'ที่นั่งนี้ถูกเลือกไปแล้ว กรุณาเลือกที่นั่งอื่น']);
                }

                $zone = $eligibleZones->firstWhere('z_id', (int) $seat->s_zone_id);
                $seatLabel = $seat->label();
            }

            $ticketCodes = TicketCodeGenerator::nextCodes($concert, 1);
            $oldSeatId = $ticket->t_seat_id === null ? null : (int) $ticket->t_seat_id;
            $newSeatId = $seat?->s_id === null ? null : (int) $seat->s_id;

            $ticket->update([
                'status' => Ticket::STATUS_VOID,
                'voided_at' => now(),
                'updated_at' => now(),
            ]);

            $newTicket = Ticket::query()->create([
                't_booking_id' => $booking->b_id,
                't_zone_id' => $zone->z_id,
                't_seat_id' => $newSeatId,
                'qr_code' => TicketCodeGenerator::makeQrCode($booking->b_id . ':' . $ticketCodes[0]),
                'is_used' => false,
                'ticket_code' => $ticketCodes[0],
                'seat_label_snapshot' => $seatLabel,
                'status' => Ticket::STATUS_VALID,
                't_replaced_by_ticket_id' => null,
                'slot_no' => $ticket->slot_no,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ticket->update(['t_replaced_by_ticket_id' => $newTicket->t_id]);

            if ($oldSeatId !== null && $newSeatId !== $oldSeatId) {
                DB::table('booking_seat')
                    ->where('bs_booking_id', $booking->b_id)
                    ->where('bs_seat_id', $oldSeatId)
                    ->delete();
                DB::table('booking_seat')->updateOrInsert([
                    'bs_booking_id' => $booking->b_id,
                    'bs_seat_id' => $newSeatId,
                ], [
                        'seat_label_snapshot' => $seatLabel,
                    ]);

                $oldSeat->unlockSeat();
                $seat->confirmSeat();
            }

            AuditLog::record(AuditLog::TYPE_TICKET_VALIDATION_AND_REISSUE, [
                'action' => 'ticket_reissued',
                'old_ticket_id' => (int) $ticket->t_id,
                'old_ticket_code' => (string) $ticket->ticket_code,
                'new_ticket_id' => (int) $newTicket->t_id,
                'new_ticket_code' => (string) $newTicket->ticket_code,
                'old_seat_id' => $oldSeatId,
                'new_seat_id' => $newSeatId,
                'old_zone_id' => (int) $ticket->t_zone_id,
                'new_zone_id' => (int) $zone->z_id,
            ], (int) Auth::id(), $request->ip());

            return ['ticketCode' => $newTicket->ticket_code, 'seatLabel' => $seatLabel];
        });

        return response()->json(['ok' => true] + $replacement);
    }

    private function organizationId(): int
    {
        $organizationId = Auth::user()->u_organization_id;
        abort_if(! $organizationId, 403, 'บัญชีผู้จัดยังไม่ได้ผูกกับองค์กร');

        return (int) $organizationId;
    }

    private function ownedTickets(int $organizationId): Builder
    {
        return Ticket::query()->whereHas('booking.zone.concert', fn (Builder $query) => $query
            ->where('concert.c_organization_id', $organizationId));
    }

    private function assertReissuable(Ticket $ticket, Booking $booking, Concert $concert): void
    {
        abort_unless(
            $ticket->status === Ticket::STATUS_VALID
                && ! $ticket->is_used
                && $booking->paymentStatus() === Booking::PAYMENT_PAID
                && $concert->displayStatus() !== Concert::DISPLAY_COMPLETED,
            422,
            'ตั๋วนี้ไม่สามารถออกใหม่ได้'
        );
    }

    private function eligibleSeatedZones(Booking $booking, Concert $concert): Collection
    {
        return Zone::query()
            ->where('z_concert_id', $concert->c_id)
            ->where('zone_type', Zone::TYPE_SEATED)
            ->where('price', $booking->zone_price_snapshot)
            ->orderBy('z_id')
            ->get();
    }

    private function ticketDetails(Ticket $ticket, Booking $booking, Zone $zone): array
    {
        return [
            'id' => (int) $ticket->t_id,
            'order_code' => (string) ($booking->customerOrder?->order_code ?: $booking->order_code_reserved),
            'ticket_code' => (string) $ticket->ticket_code,
            'zone_name' => (string) ($zone->name ?: $booking->zone_name_snapshot),
            'seat_label' => $ticket->seat_label_snapshot,
            'is_standing' => $booking->isStanding(),
        ];
    }

    private function buyerDetails(Booking $booking): array
    {
        $order = $booking->customerOrder;
        $customer = $booking->customer;
        $name = trim((string) ($order?->user_firstname_snapshot ?? $customer?->first_name) . ' '
            . (string) ($order?->user_lastname_snapshot ?? $customer?->last_name));

        return [
            'name' => $name !== '' ? $name : '-',
            'phone' => (string) ($order?->user_phone_snapshot ?: $customer?->phone ?: '-'),
        ];
    }
}
