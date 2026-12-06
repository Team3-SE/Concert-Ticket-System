<?php

/**
 * ConcertController
 * จัดการข้อมูลคอนเสิร์ตฝั่ง Organizer รวมถึงหน้าจอตรวจสอบรายละเอียดคอนเสิร์ต ผังที่นั่ง และรายงานยอดขาย
 * Author : 67160434 จิตฏิยากร โสภา
 * Created : 25/11/2569
 * Updated : 30/11/2569 67160292 ธีรเมธ พลสาย
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย (ส่งข้อมูลแบบ Real-time)
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Concert;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\Zone;
use App\Models\ZoneInventory;
use App\Services\SeatRealtime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ConcertController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'artist' => ['required', 'string', 'max:255'],
            'venue' => ['required', 'string', 'max:500'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'event_time' => ['required', 'date_format:H:i'],
            'description' => ['required', 'string'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'facebook' => ['nullable', 'string', 'max:255'],
            'line' => ['nullable', 'string', 'max:255'],
            'poster' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'seat_map' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'zones_json' => ['required', 'json'],
            'sale_mode' => ['required', 'in:unpublished,now,scheduled'],
            'sale_start_date' => ['nullable', 'date_format:Y-m-d'],
            'sale_start_time' => ['nullable', 'date_format:H:i'],
            'sale_end_date' => ['required', 'date_format:Y-m-d'],
            'sale_end_time' => ['required', 'date_format:H:i'],
            'max_ticket_per_order' => ['required', 'integer', 'min:1', 'max:4'],
        ]);

        $contacts = ['phone', 'line', 'facebook', 'email'];
        if (! collect($contacts)->contains(fn ($field) => filled($data[$field] ?? null))) {
            return back()->withInput()->withErrors([
                'phone' => 'กรุณาระบุช่องทางติดต่ออย่างน้อย 1 ช่องทาง',
            ]);
        }

        $zones = json_decode($data['zones_json'], true);
        if (! is_array($zones) || count($zones) < 1) {
            return back()->withInput()->withErrors(['zones' => 'กรุณาเพิ่มโซนอย่างน้อย 1 โซน']);
        }

        foreach ($zones as $zone) {
            if (! is_array($zone)
                || blank($zone['name'] ?? null)
                || ! in_array($zone['zone_type'] ?? null, [Zone::TYPE_SEATED, Zone::TYPE_STANDING], true)
                || ! is_numeric($zone['price'] ?? null)
                || (float) $zone['price'] < 0
                || (int) ($zone['capacity'] ?? 0) < 1) {
                return back()->withInput()->withErrors(['zones' => 'ข้อมูลโซนไม่ครบหรือไม่ถูกต้อง']);
            }
            if ($zone['zone_type'] === Zone::TYPE_SEATED && empty($zone['matrix_rows'])) {
                return back()->withInput()->withErrors(['zones' => 'กรุณาสร้างผังที่นั่งของโซนนั่ง']);
            }
        }

        if ($data['sale_mode'] === 'scheduled'
            && (empty($data['sale_start_date']) || empty($data['sale_start_time']))) {
            return back()->withInput()->withErrors(['sale_start_date' => 'กรุณากำหนดวันและเวลาเริ่มขาย']);
        }

        $organizationId = (int) Auth::user()->u_organization_id;
        abort_if($organizationId < 1, 403, 'บัญชีผู้จัดยังไม่ได้ผูกกับองค์กร');

        $posterPath = $request->file('poster')->store('concerts/posters', 'public');
        $seatMapPath = $request->file('seat_map')->store('concerts/seat-maps', 'public');

        try {
            DB::transaction(function () use ($data, $zones, $organizationId, $posterPath, $seatMapPath): void {
                do {
                    $concertCode = 'C'.random_int(1, 999999);
                } while (Concert::query()->where('concert_code', $concertCode)->exists());

                $saleStart = match ($data['sale_mode']) {
                    'now' => now(),
                    'scheduled' => $data['sale_start_date'].' '.$data['sale_start_time'].':00',
                    default => null,
                };

                $concert = Concert::query()->create([
                    'c_organization_id' => $organizationId,
                    'concert_code' => $concertCode,
                    'name' => $data['name'],
                    'artist' => $data['artist'],
                    'venue' => $data['venue'],
                    'event_datetime' => $data['event_date'].' '.$data['event_time'].':00',
                    'description' => $data['description'],
                    'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null,
                    'facebook' => $data['facebook'] ?? null,
                    'line' => $data['line'] ?? null,
                    'poster_path' => $posterPath,
                    'seat_map_image_path' => $seatMapPath,
                    'sale_start_datetime' => $saleStart,
                    'sale_end_datetime' => $data['sale_end_date'].' '.$data['sale_end_time'].':00',
                    'max_ticket_per_order' => $data['max_ticket_per_order'],
                    'status' => match ($data['sale_mode']) {
                        'now' => Concert::STATUS_ON_SALE,
                        'scheduled' => Concert::STATUS_SCHEDULED,
                        default => Concert::STATUS_UNPUBLISHED,
                    },
                ]);

                foreach ($zones as $zoneData) {
                    $zone = Zone::query()->create([
                        'z_concert_id' => $concert->c_id,
                        'name' => $zoneData['name'],
                        'zone_type' => $zoneData['zone_type'],
                        'pattern_type' => $zoneData['pattern_type'] ?? null,
                        'prefix' => $zoneData['prefix'] ?? null,
                        'price' => $zoneData['price'],
                        'capacity' => $zoneData['capacity'],
                        'total_rows' => $zoneData['total_rows'] ?? null,
                        'seats_per_row' => $zoneData['seats_per_row'] ?? null,
                        'seat_number_start' => $zoneData['seat_number_start'] ?? 1,
                        'row_alphabet_start' => $zoneData['row_alphabet_start'] ?? 'A',
                        'color' => $zoneData['color'] ?? null,
                        'custom_items' => $zoneData['custom_items'] ?? [],
                    ]);

                    if ($zone->isStanding()) {
                        ZoneInventory::query()->create(['zi_zone_id' => $zone->z_id]);
                        continue;
                    }

                    $seatRows = [];
                    foreach ($zoneData['matrix_rows'] as $rowData) {
                        foreach (($rowData['seats'] ?? []) as $seatData) {
                            $seatRows[] = [
                                's_zone_id' => $zone->z_id,
                                'row' => $rowData['row'],
                                'number' => (int) $seatData['number'],
                                'seat_booking_status' => Seat::STATUS_AVAILABLE,
                                'seat_status' => ($seatData['status'] ?? 'AVAILABLE') === 'UNAVAILABLE'
                                    ? Seat::SEAT_UNAVAILABLE
                                    : Seat::SEAT_AVAILABLE,
                            ];
                        }
                    }
                    foreach (array_chunk($seatRows, 500) as $seatChunk) {
                        Seat::query()->insert($seatChunk);
                    }
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete([$posterPath, $seatMapPath]);
            throw $exception;
        }

        return redirect()->route('organizer.concerts.index')->with('status', 'บันทึกคอนเสิร์ตเรียบร้อยแล้ว');
    }

    /**
     * จำนวนที่นั่งสูงสุดต่อแถวก่อนสลับการแสดงผลเป็นแบบเรียงซ้อน (Stacked Layout)
     */
    private const WIDE_LAYOUT_SEAT_THRESHOLD = 20;

    /**
     * รหัสสีเริ่มต้นของโซนกรณีไม่ได้ระบุสีในฐานข้อมูล
     */
    private const DEFAULT_ZONE_COLOR = '#3b82f6';

    private const COLOR_RED_WEIGHT = 299;
    private const COLOR_GREEN_WEIGHT = 587;
    private const COLOR_BLUE_WEIGHT = 114;
    private const COLOR_WEIGHT_TOTAL = 1000;
    private const LIGHT_COLOR_THRESHOLD = 150;

    /**
     * checkConcert($concertId)
     * แสดงหน้าจอตรวจสอบรายละเอียดคอนเสิร์ต ผังที่นั่งสถานะปัจจุบัน และรายงานจำนวนตั๋วแยกตามโซน
     *
     * @param int $concertId รหัสประจำคอนเสิร์ต
     * @return View หน้าจอตรวจสอบคอนเสิร์ต
     */
    public function checkConcert(int $concertId): View
    {
        $concert = $this->buildOwnedConcertQuery()->with('zones')->findOrFail($concertId);
        $summary = $this->buildSummary($concert);
        $seatMapData = $this->buildSeatMapData($concert);
        $firstZoneId = $summary['zoneReports']->first()['id'] ?? null;
        $firstZoneColumns = $firstZoneId === null
            ? 0
            : ($seatMapData['seatColumnsByZone'][(string) $firstZoneId] ?? 0);
        $displayStatus = $concert->displayStatus();

        return view('organizer.concerts.check-concert', [
            'concert' => $concert,
            'totalRevenue' => $summary['totalRevenue'],
            'soldTickets' => $summary['soldTickets'],
            'remainingSeats' => $summary['remainingSeats'],
            'totalSeats' => $summary['totalSeats'],
            'statusConfig' => $this->getConcertStatusConfig(
                $displayStatus,
                $concert->event_datetime?->isToday() ?? false
            ),
            'zoneReports' => $summary['zoneReports'],
            'seatRows' => $seatMapData['rows'],
            'seatMapsByZone' => $seatMapData['seatMapsByZone'],
            'seatColumnsByZone' => $seatMapData['seatColumnsByZone'],
            'wideLayoutSeatThreshold' => self::WIDE_LAYOUT_SEAT_THRESHOLD,
            'isWideLayout' => $firstZoneColumns > self::WIDE_LAYOUT_SEAT_THRESHOLD,
        ]);
    }

    /**
     * updateStatus($request, $concertId)
     * อัปเดตสถานะการจำหน่ายคอนเสิร์ตโดยยืนยันว่าเป็นขององค์กรผู้จัด
     *
     * @param Request $request ข้อมูลสถานะเป้าหมาย
     * @param int $concertId รหัสประจำคอนเสิร์ต
     * @return RedirectResponse กลับไปยังหน้ารายละเอียดคอนเสิร์ต
     */
    public function updateStatus(Request $request, int $concertId): RedirectResponse
    {
        $concert = $this->buildOwnedConcertQuery()->findOrFail($concertId);
        $targetStatus = strtoupper((string) $request->input('target_status', ''));
        $statusConfig = $this->getConcertStatusConfig(
            $concert->displayStatus(),
            $concert->event_datetime?->isToday() ?? false
        );
        abort_unless(
            in_array($targetStatus, [
                Concert::STATUS_ON_SALE,
                Concert::STATUS_SALE_SUSPENDED,
                Concert::STATUS_SALE_CLOSED,
            ], true)
            && $statusConfig['targetStatus'] === $targetStatus,
            422,
            'สถานะเป้าหมายไม่ถูกต้อง'
        );

        $concertAttributes = ['status' => $targetStatus];
        if (
            $targetStatus === Concert::STATUS_ON_SALE
            && $concert->sale_end_datetime !== null
            && $concert->sale_end_datetime->isPast()
            && $concert->event_datetime !== null
            && $concert->event_datetime->isFuture()
        ) {
            $concertAttributes['sale_end_datetime'] = $concert->event_datetime;
        }

        $concert->update($concertAttributes);
        SeatRealtime::statsChanged((int) $concert->c_id, 'status');

        return redirect()
            ->route('organizer.concerts.check', ['concertId' => $concert->c_id])
            ->with('status', 'อัปเดตสถานะคอนเสิร์ตเรียบร้อยแล้ว');
    }

    /**
     * getRealtimeConcertStatus($concertId)
     * ส่งข้อมูลสรุปยอดขาย ผังที่นั่ง และสถานะคอนเสิร์ตล่าสุดเป็น JSON สำหรับอัปเดตหน้าจอแบบ Real-time
     *
     * @param int $concertId รหัสประจำคอนเสิร์ต
     * @return JsonResponse ข้อมูลสถานะล่าสุดของคอนเสิร์ต
     */
    public function getRealtimeConcertStatus(int $concertId): JsonResponse
    {
        $concert = $this->buildOwnedConcertQuery()->with('zones')->findOrFail($concertId);
        $summary = $this->buildSummary($concert);
        $seatMapData = $this->buildSeatMapData($concert);
        $statusConfig = $this->getConcertStatusConfig(
            $concert->displayStatus(),
            $concert->event_datetime?->isToday() ?? false
        );

        return response()->json([
            'totalRevenue' => number_format($summary['totalRevenue']) . ' บาท',
            'soldTickets' => number_format($summary['soldTickets']) . ' ใบ',
            'remainingSeats' => number_format($summary['remainingSeats']) . ' ที่นั่ง',
            'totalSeats' => number_format($summary['totalSeats']) . ' ที่นั่ง',
            'statusLabel' => $statusConfig['label'],
            'statusTextClass' => $statusConfig['textClass'],
            'isCheckInMode' => $statusConfig['isCheckInMode'],
            'actionTargetStatus' => $statusConfig['targetStatus'],
            'actionButtonLabel' => $statusConfig['actionButtonLabel'],
            'actionButtonClass' => $statusConfig['actionButtonClass'],
            'actionConfirmationModal' => $statusConfig['confirmationModal'] ?? null,
            'zoneReports' => $summary['zoneReports']->values(),
            'seatRows' => $seatMapData['rows'],
            'seatMapsByZone' => $seatMapData['seatMapsByZone'],
        ]);
    }

    /**
     * buildOwnedConcertQuery()
     * สร้างชุดคำสั่งค้นหาคอนเสิร์ตที่เป็นขององค์กรผู้ใช้ปัจจุบัน
     *
     * @return Builder ชุดคำสั่งค้นหาคอนเสิร์ตในองค์กรผู้ใช้
     */
    private function buildOwnedConcertQuery(): Builder
    {
        $organizationId = Auth::user()->u_organization_id;

        abort_if(! $organizationId, 403, 'บัญชีผู้จัดยังไม่ได้ผูกกับองค์กร');

        return Concert::query()->where('c_organization_id', $organizationId);
    }

    /**
     * buildSummary($concert)
     * รวมยอดขาย ที่นั่งคงเหลือ และรายได้รวมของคอนเสิร์ตจากรายงานรายโซน
     *
     * @param Concert $concert ข้อมูลคอนเสิร์ตพร้อมความสัมพันธ์โซน
     * @return array ข้อมูลตัวเลขสรุปและรายงานรายโซน
     */
    private function buildSummary(Concert $concert): array
    {
        $zoneReports = $this->buildZoneReportData($concert);
        $totalSeats = (int) $zoneReports->sum('totalSeats');
        $soldTickets = (int) $zoneReports->sum('soldTickets');
        $remainingSeats = (int) $zoneReports->sum('remainingSeats');
        $totalRevenue = (float) $zoneReports->sum('revenue');

        return [
            'totalSeats' => $totalSeats,
            'soldTickets' => $soldTickets,
            'remainingSeats' => $remainingSeats,
            'totalRevenue' => $totalRevenue,
            'zoneReports' => $zoneReports,
        ];
    }

    /**
     * buildZoneReportData($concert)
     * คำนวณข้อมูลสรุปรายโซนทั้งโซนนั่งและโซนยืนตามโครงสร้างฐานข้อมูล Schema 3.5.1
     *
     * @param Concert $concert ข้อมูลคอนเสิร์ตพร้อมความสัมพันธ์โซน
     * @return Collection รายการสรุปแยกตามโซน
     */
    private function buildZoneReportData(Concert $concert): Collection
    {
        $zoneIds = $concert->zones->pluck('z_id');

        if ($zoneIds->isEmpty()) {
            return collect();
        }

        /* Start: ดึงข้อมูลสถิติที่นั่งจากตาราง seat และตัวนับโซนยืนจาก zone_inventory */
        $seatStatistics = Seat::query()
            ->whereIn('s_zone_id', $zoneIds)
            ->select('s_zone_id')
            ->selectRaw('COUNT(*) AS total_seats')
            ->selectRaw(
                'SUM(CASE WHEN seat_booking_status IN (?, ?) THEN 1 ELSE 0 END) AS sold_tickets',
                [Seat::STATUS_SOLD, Seat::STATUS_CHECKED_IN]
            )
            ->selectRaw(
                'SUM(CASE WHEN seat_booking_status = ? AND seat_status = ? THEN 1 ELSE 0 END) AS available_seats',
                [Seat::STATUS_AVAILABLE, Seat::SEAT_AVAILABLE]
            )
            ->groupBy('s_zone_id')
            ->get()
            ->keyBy('s_zone_id');

        $standingInventories = ZoneInventory::query()
            ->whereIn('zi_zone_id', $zoneIds)
            ->get()
            ->keyBy('zi_zone_id');
        $ticketsByZone = Ticket::query()
            ->whereIn('t_zone_id', $zoneIds)
            ->where('status', Ticket::STATUS_VALID)
            ->with('order')
            ->get()
            ->groupBy('t_zone_id');

        return $concert->zones->map(function (Zone $zone) use ($seatStatistics, $standingInventories, $ticketsByZone) {
            $isStandingZone = $zone->isStanding();
            $zoneTickets = $ticketsByZone->get($zone->z_id, collect());

            if ($isStandingZone) {
                $inventory = $standingInventories->get($zone->z_id);
                $totalSeats = (int) ($zone->capacity ?? 0);
                $soldTickets = (int) ($inventory->sold ?? 0);
                $heldTickets = (int) ($inventory->held ?? 0);
                $remainingSeats = max(0, $totalSeats - $soldTickets - $heldTickets);
            } else {
                $seatStatistic = $seatStatistics->get($zone->z_id);
                $totalSeats = (int) ($seatStatistic->total_seats ?? $zone->capacity ?? 0);
                $soldTickets = (int) ($seatStatistic->sold_tickets ?? 0);
                $remainingSeats = (int) ($seatStatistic->available_seats ?? 0);
            }

            $zoneColor = $zone->color ?: self::DEFAULT_ZONE_COLOR;
            $zonePrice = (float) $zone->price;
            $revenue = (float) $zoneTickets->sum(
                fn (Ticket $ticket) => $ticket->unitPrice()
            );
            $checkedInTickets = $zoneTickets->filter(
                fn (Ticket $ticket) => $ticket->is_used
            )->count();

            return [
                'id' => $zone->z_id,
                'z_id' => $zone->z_id,
                'name' => $zone->name,
                'colorHex' => $zoneColor,
                'color' => $zoneColor,
                'textColor' => $this->getContrastingTextColor($zoneColor),
                'zoneType' => $isStandingZone ? Zone::TYPE_STANDING : Zone::TYPE_SEATED,
                'price' => $zonePrice,
                'totalSeats' => $totalSeats,
                'soldTickets' => $soldTickets,
                'soldSeats' => $soldTickets,
                'remainingSeats' => $remainingSeats,
                'checkedInTickets' => $checkedInTickets,
                'revenue' => $revenue,
                'zoneRevenue' => $revenue,
            ];
        });
    }

    /**
     * buildSeatMapData($concert)
     * จัดกลุ่มที่นั่งรายแถวและรายโซนสำหรับแสดงผลบนผังที่นั่งจำลอง
     *
     * @param Concert $concert ข้อมูลคอนเสิร์ตพร้อมความสัมพันธ์โซน
     * @return array ข้อมูลแถวที่นั่งและจำนวนที่นั่งสูงสุดต่อแถว
     */
    private function buildSeatMapData(Concert $concert): array
    {
        $zonesById = $concert->zones->keyBy('z_id');
        $zoneIds = $zonesById->keys();

        if ($zoneIds->isEmpty()) {
            return [
                'rows' => [],
                'seatMapsByZone' => [],
                'seatColumnsByZone' => [],
            ];
        }

        $seats = Seat::query()
            ->with('ticket')
            ->whereIn('s_zone_id', $zoneIds)
            ->orderBy('row')
            ->orderBy('number')
            ->get();

        /* Start: จัดกลุ่มรายการที่นั่งตามชื่อแถวให้ตรงกับโครงสร้างหน้าผังที่นั่ง */
        $groupedRows = [];
        $seatMapsByZone = [];
        $seatColumnsByZone = $zoneIds
            ->mapWithKeys(fn ($zoneId) => [(string) $zoneId => 0])
            ->all();

        foreach ($seats as $seat) {
            $zone = $zonesById->get($seat->s_zone_id);
            $rowLabel = (string) ($seat->row ?? '-');
            $seatNumber = (string) ($seat->number ?? '');
            $zoneColor = $zone?->color ?: self::DEFAULT_ZONE_COLOR;

            $zoneKey = (string) $seat->s_zone_id;
            if (! isset($seatMapsByZone[$zoneKey])) {
                $seatMapsByZone[$zoneKey] = [];
            }

            if (! isset($seatMapsByZone[$zoneKey][$rowLabel])) {
                $seatMapsByZone[$zoneKey][$rowLabel] = [];
            }

            $seatData = [
                'id' => $seat->s_id,
                's_id' => $seat->s_id,
                'zoneId' => $seat->s_zone_id,
                'zoneName' => $zone?->name ?? '-',
                'zoneColor' => $zoneColor,
                'rowLabel' => $rowLabel,
                'number' => $seatNumber,
                'seatNumber' => $seatNumber,
                'label' => $rowLabel . $seatNumber,
                'status' => $seat->displayStatus(),
                'isCheckedIn' => (bool) ($seat->ticket?->is_used ?? false),
            ];

            $seatMapsByZone[$zoneKey][$rowLabel][] = $seatData;
            $seatColumnsByZone[$zoneKey] = max(
                $seatColumnsByZone[$zoneKey],
                (int) $seatNumber
            );
        }

        /* End: จัดกลุ่มรายการที่นั่งตามชื่อแถวให้ตรงกับโครงสร้างหน้าผังที่นั่ง */
        $groupedRows = $seatMapsByZone;

        return [
            'rows' => $groupedRows,
            'seatMapsByZone' => $seatMapsByZone,
            'seatColumnsByZone' => $seatColumnsByZone,
        ];
    }

    /**
     * getConcertStatusConfig($displayStatus)
     * แปลงสถานะของคอนเสิร์ตเป็นข้อความ สีตัวอักษร และโหมดแสดงผลผังที่นั่ง
     *
     * @param string $displayStatus สถานะการแสดงผลของคอนเสิร์ต
     * @return array ค่าคอนฟิกสำหรับแสดงผลในหน้าตรวจสอบคอนเสิร์ต
     */
    private function getConcertStatusConfig(string $displayStatus, bool $isEventDay = false): array
    {
        $normalizedStatus = strtoupper($displayStatus);
        $statusConfig = match ($normalizedStatus) {
            Concert::STATUS_ON_SALE => [
                'label' => 'กำลังเปิดขาย',
                'textClass' => 'status-text--on-sale',
                'isCheckInMode' => false,
                'targetStatus' => Concert::STATUS_SALE_SUSPENDED,
                'actionButtonLabel' => 'ปิดการจำหน่ายชั่วคราว',
                'actionButtonClass' => 'btn-status-action--pause',
                'confirmationModal' => [
                    'title' => 'ยืนยันการปิดจำหน่าย',
                    'message' => 'คอนเสิร์ตจะปิดการจำหน่าย',
                ],
            ],
            Concert::STATUS_SALE_SUSPENDED => [
                'label' => 'ปิดการจำหน่ายชั่วคราว',
                'textClass' => 'status-text--paused',
                'isCheckInMode' => false,
                'targetStatus' => Concert::STATUS_ON_SALE,
                'actionButtonLabel' => 'ดำเนินการจำหน่าย',
                'actionButtonClass' => 'btn-status-action--resume',
                'confirmationModal' => [
                    'title' => 'ยืนยันการเปิดจำหน่าย',
                    'message' => 'คอนเสิร์ตจะเปิดการจำหน่าย',
                ],
            ],
            Concert::STATUS_SCHEDULED => [
                'label' => 'รอเปิดจำหน่าย',
                'textClass' => 'status-text--pending',
                'isCheckInMode' => false,
                'targetStatus' => null,
                'actionButtonLabel' => null,
                'actionButtonClass' => null,
                'confirmationModal' => null,
            ],
            Concert::DISPLAY_SOLD_OUT => [
                'label' => 'ปิดการจำหน่าย',
                'textClass' => 'status-text--closed',
                'isCheckInMode' => true,
                'targetStatus' => Concert::STATUS_ON_SALE,
                'actionButtonLabel' => 'ดำเนินการจำหน่าย',
                'actionButtonClass' => 'btn-status-action--resume',
                'confirmationModal' => [
                    'title' => 'ยืนยันการเปิดจำหน่าย',
                    'message' => 'คอนเสิร์ตจะเปิดการจำหน่าย',
                ],
            ],
            Concert::STATUS_SALE_CLOSED => [
                'label' => 'ปิดการจำหน่าย',
                'textClass' => 'status-text--closed',
                'isCheckInMode' => true,
                'targetStatus' => Concert::STATUS_ON_SALE,
                'actionButtonLabel' => 'ปิดคอนเสิร์ต',
                'actionButtonClass' => 'btn-status-action--close-concert',
                'confirmationModal' => [
                    'title' => 'ยืนยันการปิดคอนเสิร์ต',
                    'message' => 'คอนเสิร์ตของคุณจะปิดตัวลง และคุณจะไม่สามารถตรวจสอบสิทธิ์เข้างานของผู้ซื้อตั๋วได้',
                ],
            ],
            Concert::DISPLAY_COMPLETED => [
                'label' => 'เสร็จสิ้น',
                'textClass' => 'status-text--ended',
                'isCheckInMode' => false,
                'targetStatus' => Concert::STATUS_SALE_CLOSED,
                'actionButtonLabel' => 'เปิดคอนเสิร์ต',
                'actionButtonClass' => 'btn-status-action--open-concert',
                'confirmationModal' => [
                    'title' => 'ยืนยันการเปิดคอนเสิร์ตอีกครั้ง',
                    'message' => 'คอนเสิร์ตของคุณจะเปิดอีกครั้ง คอนเสิร์ตนี้จะถูกนำไปแสดงในหน้าตรวจสอบสิทธิ์เข้างาน',
                ],
            ],
            Concert::STATUS_UNPUBLISHED => [
                'label' => 'ยังไม่เผยแพร่',
                'textClass' => 'status-text--pending',
                'isCheckInMode' => false,
                'targetStatus' => null,
                'actionButtonLabel' => null,
                'actionButtonClass' => null,
                'confirmationModal' => null,
            ],
            Concert::DISPLAY_SALE_CLOSED => [
                'label' => 'ปิดการจำหน่าย',
                'textClass' => 'status-text--closed',
                'isCheckInMode' => true,
                'targetStatus' => Concert::STATUS_SALE_CLOSED,
                'actionButtonLabel' => 'ปิดคอนเสิร์ต',
                'actionButtonClass' => 'btn-status-action--close-concert',
                'confirmationModal' => [
                    'title' => 'ยืนยันการปิดคอนเสิร์ต',
                    'message' => 'คอนเสิร์ตของคุณจะปิดตัวลง และคุณจะไม่สามารถตรวจสอบสิทธิ์เข้างานของผู้ซื้อตั๋วได้',
                ],
            ],
            default => [
                'label' => 'รอเปิดจำหน่าย',
                'textClass' => 'status-text--pending',
                'isCheckInMode' => false,
                'targetStatus' => null,
                'actionButtonLabel' => null,
                'actionButtonClass' => null,
                'confirmationModal' => null,
            ],
        };

        if (
            $isEventDay
            && in_array($normalizedStatus, [
                Concert::STATUS_ON_SALE,
                Concert::STATUS_SCHEDULED,
                Concert::STATUS_SALE_SUSPENDED,
                Concert::DISPLAY_SOLD_OUT,
                Concert::DISPLAY_SALE_CLOSED,
            ], true)
        ) {
            $statusConfig['isCheckInMode'] = true;
        }

        return $statusConfig;
    }

    /**
     * getContrastingTextColor($hexColor)
     * เลือกสีข้อความปุ่มโซนให้ตัดกับสีพื้นหลังจากฐานข้อมูล
     *
     * @param string $hexColor สีพื้นหลังแบบ hexadecimal
     * @return string สีข้อความ
     */
    private function getContrastingTextColor(string $hexColor): string
    {
        $normalizedColor = ltrim($hexColor, '#');
        if (strlen($normalizedColor) === 3) {
            $normalizedColor = implode('', array_map(
                static fn (string $digit): string => $digit . $digit,
                str_split($normalizedColor)
            ));
        }

        if (! preg_match('/^[a-f0-9]{6}$/i', $normalizedColor)) {
            return '#ffffff';
        }

        $red = hexdec(substr($normalizedColor, 0, 2));
        $green = hexdec(substr($normalizedColor, 2, 2));
        $blue = hexdec(substr($normalizedColor, 4, 2));
        $luminance = (
            $red * self::COLOR_RED_WEIGHT
            + $green * self::COLOR_GREEN_WEIGHT
            + $blue * self::COLOR_BLUE_WEIGHT
        ) / self::COLOR_WEIGHT_TOTAL;

        return $luminance >= self::LIGHT_COLOR_THRESHOLD ? '#0f172a' : '#ffffff';
    }
}
