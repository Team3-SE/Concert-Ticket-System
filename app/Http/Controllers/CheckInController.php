<?php

/**
 * CheckInController
 * ตรวจสอบสิทธิ์เข้างาน ใช้ร่วมกันระหว่าง Organizer และ Staff
 * Author : 67160279 กนกพล แซ่ตั๊น
 * Created : 27/10/2569
 * Updated : 31/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Booking;
use App\Models\Concert;
use App\Models\StaffConcert;
use App\Models\Ticket;
use App\Models\TicketValidationLog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CheckInController extends Controller
{
    private const HISTORY_PER_PAGE = 10;

    /**
     * organizer()
     * แสดงหน้าตรวจสอบสิทธิ์เข้างานของ Organizer
     */
    public function organizer(Request $request): View
    {
        return $this->showCheckInPage($request, 'organizer.check-in');
    }

    /**
     * staff()
     * แสดงหน้าตรวจสอบสิทธิ์เข้างานของ Staff
     */
    public function staff(Request $request): View
    {
        return $this->showCheckInPage($request, 'staff.check-in');
    }

    /**
     * scan()
     * ตรวจสอบบัตรและบันทึกผลการสแกนแบบป้องกันการใช้บัตรซ้ำ
     */
    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'concert_id' => ['required', 'integer'],
            'ticket_code' => ['required', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $concert = $this->availableConcerts($user)
            ->where('c_id', (int) $validated['concert_id'])
            ->firstOrFail();

        $scan = DB::transaction(function () use ($validated, $concert, $user): ?array {
            $ticket = Ticket::query()
                ->with(['booking.customer', 'booking.zone', 'zone', 'seat'])
                ->where(function (Builder $query) use ($validated) {
                    $query->where('ticket_code', $validated['ticket_code'])
                        ->orWhere('qr_code', $validated['ticket_code']);
                })
                ->whereHas('zone', fn (Builder $query) => $query->where('z_concert_id', $concert->c_id))
                ->lockForUpdate()
                ->first();

            if (! $ticket) {
                return null;
            }

            $isValid = $ticket->status === Ticket::STATUS_VALID
                && ! $ticket->is_used
                && $ticket->booking?->status === Booking::STATUS_CONFIRMED;

            if ($isValid) {
                $ticket->markAsUsed();
            }

            $log = TicketValidationLog::create([
                'tvl_ticket_id' => $ticket->t_id,
                'tvl_staff_id' => $user->u_id,
                'validation_time' => now(),
                'result' => $isValid,
            ]);

            return [
                'success' => $isValid,
                'message' => $isValid
                    ? 'สิทธิ์ถูกต้อง (PASS)'
                    : ($ticket->is_used
                        ? 'บัตรนี้ถูกใช้เข้างานแล้ว'
                        : 'บัตรนี้ไม่สามารถใช้เข้างานได้'),
                'scan' => $this->formatScan($log),
            ];
        });

        if (! $scan) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบบัตรในคอนเสิร์ตที่เลือก หรือรหัสบัตรไม่ถูกต้อง',
                'stats' => $this->getTicketStats((int) $concert->c_id),
            ], 404);
        }

        return response()->json([
            ...$scan,
            'stats' => $this->getTicketStats((int) $concert->c_id),
        ], $scan['success'] ? 200 : 422);
    }

    private function showCheckInPage(Request $request, string $routeName): View
    {
        $concerts = $this->availableConcerts($request->user())->get();
        $requestedConcertId = $request->query('concert_id');
        $selectedConcert = $requestedConcertId === null
            ? $concerts->first()
            : $concerts->firstWhere('c_id', (int) $requestedConcertId);

        abort_if($requestedConcertId !== null && ! $selectedConcert, 404);

        $scanHistory = $selectedConcert
            ? TicketValidationLog::query()
                ->with(['ticket.booking.customer', 'ticket.booking.zone', 'ticket.zone', 'ticket.seat'])
                ->whereHas('ticket.zone', fn (Builder $query) => $query->where('z_concert_id', $selectedConcert->c_id))
                ->orderByDesc('validation_time')
                ->orderByDesc('tvl_id')
                ->paginate(self::HISTORY_PER_PAGE)
                ->withQueryString()
            : new LengthAwarePaginator([], 0, self::HISTORY_PER_PAGE, 1, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);

        return view($request->user()->role === AppUser::ROLE_STAFF
            ? 'staff.check-in'
            : 'organizer.check-in', [
                'concerts' => $concerts,
                'selectedConcert' => $selectedConcert,
                'stats' => $selectedConcert
                    ? $this->getTicketStats((int) $selectedConcert->c_id)
                    : ['checkedIn' => 0, 'notCheckedIn' => 0, 'total' => 0],
                'scanHistory' => $scanHistory,
                'checkInRoute' => route($routeName),
                'scanRoute' => route($routeName.'.scan'),
            ]);
    }

    /**
     * availableConcerts($user)
     * คอนเสิร์ตขององค์กรที่ตรวจสิทธิ์เข้างานได้: เริ่มขายบัตรแล้ว และผู้จัดยังไม่กด "ปิดคอนเสิร์ต" (สถานะ COMPLETED)
     * เลยเวลาแสดงแล้วยังสแกนได้ เพื่อรองรับผู้ที่มาหลังการแสดงเริ่ม เรียงจากวันแสดงที่ใกล้ปัจจุบันที่สุด
     *
     * @param AppUser $user ผู้จัดหรือเจ้าหน้าที่ (เจ้าหน้าที่เห็นเฉพาะคอนเสิร์ตที่ได้รับมอบหมาย)
     * @return Builder ชุดคำสั่งค้นหาคอนเสิร์ต
     */
    private function availableConcerts(AppUser $user): Builder
    {
        $now = now();
        $query = Concert::query()
            ->where('c_organization_id', $user->u_organization_id)
            ->whereNotNull('event_datetime')
            ->where(function (Builder $statusQuery) use ($now) {
                $statusQuery->where('status', Concert::STATUS_SALE_CLOSED)
                    ->orWhere(function (Builder $activeQuery) use ($now) {
                        $activeQuery->whereIn('status', [
                            Concert::STATUS_ON_SALE,
                            Concert::STATUS_SALE_SUSPENDED,
                        ])->where(function (Builder $startQuery) use ($now) {
                            $startQuery->whereNull('sale_start_datetime')
                                ->orWhere('sale_start_datetime', '<=', $now);
                        });
                    });
            })
            ->orderByRaw('ABS(TIMESTAMPDIFF(SECOND, event_datetime, NOW()))')
            ->orderBy('c_id');

        if ($user->role === AppUser::ROLE_STAFF) {
            $query->whereHas('staffConcerts', fn (Builder $assignmentQuery) => $assignmentQuery
                ->where('sc_staff_id', $user->u_id)
                ->where('status', StaffConcert::STATUS_ACTIVE));
        }

        return $query;
    }

    private function getTicketStats(int $concertId): array
    {
        $tickets = Ticket::query()
            ->where('status', Ticket::STATUS_VALID)
            ->whereHas('booking', fn (Builder $query) => $query->where('status', Booking::STATUS_CONFIRMED))
            ->whereHas('zone', fn (Builder $query) => $query->where('z_concert_id', $concertId));

        $total = (clone $tickets)->count();
        $checkedIn = (clone $tickets)->where('is_used', true)->count();

        return [
            'checkedIn' => $checkedIn,
            'notCheckedIn' => $total - $checkedIn,
            'total' => $total,
        ];
    }

    private function formatScan(TicketValidationLog $log): array
    {
        $ticket = $log->ticket;
        $booking = $ticket?->booking;
        $zoneName = $booking?->zone_name_snapshot ?: $ticket?->zone?->name ?: 'ไม่ระบุโซน';
        $seatName = $ticket?->seat_label_snapshot ?: $ticket?->seat?->label() ?: 'บัตรยืน';

        return [
            'id' => (int) $log->tvl_id,
            'time' => Carbon::parse($log->validation_time)->format('H:i:s'),
            'name' => $booking?->customer?->displayName() ?: 'ไม่ระบุชื่อ',
            'zone' => $zoneName,
            'seat' => $seatName,
            'status' => (bool) $log->result,
            'statusLabel' => $log->result ? 'ผ่าน' : 'ไม่ผ่าน',
        ];
    }
}
