<?php

/**
 * BookingController
 * จัดการการจองบัตรของลูกค้า: หน้าเลือกที่นั่ง ตรวจความปลอดภัย สร้างการจอง และประวัติการจอง
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 04/09/2569
 * Updated : 31/12/2569 67160292 ธีรเมธ พลสาย
 */

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Concert;
use App\Models\Seat;
use App\Models\SeatLockLog;
use App\Models\Zone;
use App\Models\ZoneInventory;
use App\Services\SeatLockService;
use App\Services\SeatRealtime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class BookingController extends Controller
{
    // จำนวนบัตรสูงสุดต่อครั้ง เมื่อคอนเสิร์ตไม่ได้ตั้งค่าไว้
    private const DEFAULT_MAX_TICKETS_PER_ORDER = 4;

    // จำนวนบัตรยืนเริ่มต้นของรายการที่ไม่ระบุจำนวน
    private const DEFAULT_STANDING_QUANTITY = 1;

    // ข้อความนำหน้ารหัสการจอง และความยาวส่วนสุ่มต่อท้าย
    private const BOOKING_CODE_PREFIX = 'BKG-';
    private const BOOKING_CODE_RANDOM_LENGTH = 10;

    // ความยาวสูงสุดของป้ายที่นั่ง เช่น A1
    private const SEAT_LABEL_MAX_LENGTH = 20;

    // หน้าชำระเงินที่ส่งผู้ใช้ไปต่อหลังจองสำเร็จ
    private const PAYMENT_PATH = '/payment?booking_id=';

    // ไม่ให้เบราว์เซอร์เก็บสถานะที่นั่งไว้ใน cache
    private const NO_STORE_CACHE_CONTROL = 'no-store';

    // ระยะเวลา cache สถานะที่นั่งฝั่งเซิร์ฟเวอร์ (วินาที; ถูกล้างทันทีเมื่อสถานะที่นั่งเปลี่ยน)
    private const SEAT_STATUS_CACHE_SECONDS = 5;

    /**
     * seatStatusCacheKey($concertId)
     * คีย์ cache สำหรับข้อมูลสถานะที่นั่งพื้นฐานของคอนเสิร์ต
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @return string คีย์ cache
     */
    public static function seatStatusCacheKey(int $concertId): string
    {
        return "concert:{$concertId}:seat_status_snapshot";
    }

    /**
     * __construct($seatLockService)
     * รับบริการล็อกที่นั่งมาใช้ในคลาสนี้
     *
     * @param SeatLockService $seatLockService บริการล็อกที่นั่ง
     */
    public function __construct(private readonly SeatLockService $seatLockService) {}

    /**
     * showBooking($request)
     * แสดงหน้าเลือกโซน/ที่นั่งของคอนเสิร์ต พร้อมจำนวนที่ว่างและที่นั่งที่ถูกจองแล้ว (view user.booking.booking)
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @return View|RedirectResponse หน้าเลือกที่นั่ง หรือกลับไปหน้ารายละเอียดเมื่อจองไม่ได้
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException เมื่อเกิดข้อผิดพลาดที่ไม่คาดคิด (500)
     */
    public function showBooking(Request $request): View|RedirectResponse
    {
        try {
            $concert = $this->findConcertForPage($request);

            if (! $concert) {
                return view('user.booking.booking', [
                    'concert' => null,
                    'zones' => collect(),
                    'occupiedSeats' => [],
                ]);
            }

            // ครบ 10 นาทีแล้วไม่ชำระ: ปล่อยที่นั่งกลับเป็นว่างก่อน (ก่อนตรวจว่าบัตรหมดหรือยัง และก่อนแสดงผังที่นั่ง)
            Booking::releaseExpired($concert->c_id);

            // ที่นั่งถูกล็อกเฉพาะตอนอยู่หน้าชำระเงิน: กลับมาหน้านี้ = การจองที่ยังไม่ได้กดชำระเงินของคนนี้ถูกยกเลิก เลือกที่นั่งเดิมซ้ำได้ทันที
            $this->releaseOwnUnpaidBookings($request, $concert);

            // จองไม่ได้ (ยังไม่เปิดขาย / เลยวันปิดขาย / การแสดงจบแล้ว / บัตรหมด / ยกเลิก) → กลับไปหน้ารายละเอียด
            if (! $concert->canBook()) {
                return redirect('/concert-detail?concert_id='.$concert->c_id);
            }

            $ownLockedSeatIds = $this->getOwnLockedSeatIds($request, $concert);
            $zones = $concert->zones->map(fn (Zone $zone) => $this->buildBookingZone($zone, $ownLockedSeatIds));
            $occupiedSeats = $zones->pluck('occupied')->flatten()->all();

            return view('user.booking.booking', compact('concert', 'zones', 'occupiedSeats'));
        } catch (Throwable $exception) {
            $this->handleUnexpectedError($exception, 'ไม่สามารถแสดงหน้าเลือกที่นั่งได้ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * showConcertDetail($request)
     * แสดงรายละเอียดคอนเสิร์ต ราคา และจำนวนบัตรที่ยังว่าง (view user.booking.concert-detail)
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @return View หน้ารายละเอียดคอนเสิร์ต
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException เมื่อเกิดข้อผิดพลาดที่ไม่คาดคิด (500)
     */
    public function showConcertDetail(Request $request): View
    {
        try {
            $concert = $this->findConcertForPage($request);

            // ปล่อยการจองที่หมดเวลาแล้วก่อนนับบัตรคงเหลือ (ไม่มี scheduler รันอยู่ก็ยังได้ตัวเลขที่ถูก)
            if ($concert) {
                Booking::releaseExpired($concert->c_id);
            }

            $zones = $concert
                ? $concert->zones->map(fn (Zone $zone) => $this->buildDetailZone($zone))
                : collect();

            return view('user.booking.concert-detail', compact('concert', 'zones'));
        } catch (Throwable $exception) {
            $this->handleUnexpectedError($exception, 'ไม่สามารถแสดงรายละเอียดคอนเสิร์ตได้ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * getSeatStatus($request, $concertId)
     * สถานะที่นั่งและจำนวนที่ว่างล่าสุดของทุกโซน (JSON) หน้าเว็บเรียกตอนเชื่อมต่อ Real-time ได้/หลุด หรือเมื่อไม่มี Real-time
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param int $concertId รหัสคอนเสิร์ต
     * @return JsonResponse { zones: [{ zone_id, seats, capacity, occupied, pending }] }
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException เมื่อเกิดข้อผิดพลาดที่ไม่คาดคิด (500)
     */
    public function getSeatStatus(Request $request, int $concertId): JsonResponse
    {
        try {
            $cached = Cache::remember(
                self::seatStatusCacheKey($concertId),
                now()->addSeconds(self::SEAT_STATUS_CACHE_SECONDS),
                function () use ($concertId): array {
                    $concert = Concert::with('zones.inventory')->findOrFail($concertId);

                    return [
                        'zone_ids' => $concert->zones->pluck('z_id')->map(fn ($id) => (int) $id)->all(),
                        'zones' => $concert->zones
                            ->map(fn (Zone $zone) => $this->buildSeatStatusCacheEntry($zone))
                            ->values()
                            ->all(),
                    ];
                }
            );

            $ownLockedSeatIds = $this->getOwnLockedSeatIdsForZones($request, $cached['zone_ids']);
            $zones = $this->formatSeatStatusZones($cached['zones'], $ownLockedSeatIds);

            return response()
                ->json(['zones' => $zones])
                ->header('Cache-Control', self::NO_STORE_CACHE_CONTROL);
        } catch (Throwable $exception) {
            $this->handleUnexpectedError($exception, 'ไม่สามารถดึงสถานะที่นั่งได้ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * validateBookingSecurity($customerId, $deviceFingerprint, $captchaToken)
     * ตรวจความปลอดภัยก่อนสร้างการจอง (บัญชีถูกระงับ, CAPTCHA, device fingerprint)
     *
     * @param int $customerId รหัสลูกค้า
     * @param string|null $deviceFingerprint ลายนิ้วมืออุปกรณ์
     * @param string|null $captchaToken โทเค็น CAPTCHA
     * @return bool true ถ้าอนุญาตให้จองได้
     */
    public function validateBookingSecurity(int $customerId, ?string $deviceFingerprint, ?string $captchaToken): bool
    {
        $user = AppUser::find($customerId);
        if (! $user || $user->isBanned()) {
            return false;
        }

        // TODO: ตรวจสอบ CAPTCHA กับ provider จริง (reCAPTCHA / hCaptcha)
        // TODO: ตรวจสอบ device fingerprint กับ blacklist

        return true;
    }

    /**
     * createBooking($customerId, $concertId, $seatIds, $standingItems)
     * สร้างการจอง 1 รายการต่อ 1 โซน (schema 3.4.2) พร้อม snapshot ชื่อโซนและราคาไว้ที่ booking
     * - โซนที่นั่ง: ล็อกที่นั่งใน Redis ก่อน แล้วบันทึก BookingSeat และประวัติ SeatLockLog (UNIQUE active_seat_id กันซ้ำอีกชั้น)
     * - โซนยืน: ล็อกแถว zone_inventory อ่านยอดขาย แล้วกันจำนวนบัตรไว้ใน Redis
     * ถ้าสร้างการจองไม่สำเร็จจะคืนล็อกใน Redis ทันที (ไม่ต้องรอหมดเวลา)
     *
     * @param int $customerId รหัสลูกค้า
     * @param int $concertId รหัสคอนเสิร์ต
     * @param array $seatIds โซนเดียวกันทั้งหมด
     * @param array $standingItems [['zone_id' => ..., 'quantity' => ...]] ได้ 1 โซน
     * @return Booking ที่สร้างขึ้น
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 403 บัญชีถูกระงับ, 409 ที่นั่งไม่ว่าง, 422 รายการจองไม่ถูกต้อง, 500 ข้อผิดพลาดที่ไม่คาดคิด
     */
    public function createBooking(int $customerId, int $concertId, array $seatIds = [], array $standingItems = []): Booking
    {
        if (! $this->validateBookingSecurity($customerId, null, null)) {
            abort(Response::HTTP_FORBIDDEN, 'บัญชีถูกระงับหรือพฤติกรรมไม่ได้รับอนุญาต');
        }

        $standingQuantities = $this->sumStandingQuantities($standingItems);
        $seatIds = array_values(array_unique(array_map('intval', $seatIds)));
        $this->assertSingleZoneRequest($seatIds, $standingQuantities);

        // รหัสการจองใช้เป็นเจ้าของล็อกใน Redis จึงสร้างไว้ก่อนเริ่มธุรกรรม
        $expiresAt = now()->addMinutes(Booking::SEAT_LOCK_MINUTES);
        $hold = [
            'code' => self::BOOKING_CODE_PREFIX.strtoupper(Str::random(self::BOOKING_CODE_RANDOM_LENGTH)),
            'expiresAt' => $expiresAt,
            // ล็อกใน Redis ทันทีเต็มเวลาการจอง (10 นาที) ตามสเปค
            'holdUntil' => $expiresAt,
            'seatZoneId' => $seatIds ? $this->resolveSeatZoneId($seatIds) : null,
            'standingZoneId' => $standingQuantities ? (int) array_key_first($standingQuantities) : null,
        ];

        // โซนที่นั่ง: ล็อกที่นั่งใน Redis ก่อนแตะฐานข้อมูล ถ้ามีคนอื่นถืออยู่ตอบ 409 ทันที
        if ($hold['seatZoneId'] !== null
            && ! $this->seatLockService->acquireSeats($hold['seatZoneId'], $seatIds, $hold['code'], $hold['holdUntil'])) {
            abort(Response::HTTP_CONFLICT, 'ที่นั่งบางที่ถูกจองไปแล้ว กรุณาเลือกที่นั่งใหม่');
        }

        try {
            return DB::transaction(
                fn () => $this->createBookingRecords($customerId, $concertId, $seatIds, $standingQuantities, $hold),
                Booking::TRANSACTION_ATTEMPTS   // deadlock = ลองใหม่ (ล็อกใน Redis ใช้เจ้าของเดิม จองซ้ำได้)
            );
        } catch (UniqueConstraintViolationException) {
            // ที่นั่งยังมีประวัติล็อกที่ยังไม่ปิด (seat_lock_log.active_seat_id ซ้ำ) = การจองเดิมยังไม่ถูกปล่อย
            $this->releaseHold($hold, $seatIds);
            abort(Response::HTTP_CONFLICT, 'ที่นั่งบางที่ถูกจองไปแล้ว กรุณาเลือกที่นั่งใหม่');
        } catch (Throwable $exception) {
            $this->releaseHold($hold, $seatIds);
            $this->handleUnexpectedError($exception, 'สร้างการจองไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * resolveSeatZoneId($seatIds)
     * หารหัสโซนของที่นั่งที่เลือก (ต้องเป็นโซนเดียวกันทั้งหมด) ใช้เป็นที่เก็บล็อกใน Redis
     *
     * @param array $seatIds รหัสที่นั่งที่จอง
     * @return int รหัสโซน
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 422 ไม่พบที่นั่งหรือจองหลายโซน
     */
    private function resolveSeatZoneId(array $seatIds): int
    {
        $zoneIds = Seat::query()->whereIn('s_id', $seatIds)->distinct()->pluck('s_zone_id');

        if ($zoneIds->isEmpty()) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'ไม่พบที่นั่งบางรายการ');
        }
        if ($zoneIds->count() !== 1) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'จองได้ครั้งละ 1 โซนเท่านั้น');
        }

        return (int) $zoneIds->first();
    }

    /**
     * releaseHold($hold, $seatIds)
     * คืนล็อกใน Redis ของการจองที่สร้างไม่สำเร็จ (คืนไม่ได้ก็ไม่เป็นไร ล็อกจะหมดอายุเองตามเวลา)
     *
     * @param array $hold code, expiresAt, holdUntil, seatZoneId, standingZoneId
     * @param array $seatIds รหัสที่นั่งที่ล็อกไว้
     * @return void
     */
    private function releaseHold(array $hold, array $seatIds): void
    {
        try {
            if ($hold['seatZoneId'] !== null) {
                $this->seatLockService->releaseSeats($hold['seatZoneId'], $seatIds, $hold['code']);
            }
            if ($hold['standingZoneId'] !== null) {
                $this->seatLockService->releaseStanding($hold['standingZoneId'], $hold['code']);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * reserveBooking($request)
     * สร้างการจองจากหน้า booking: โซนนั่งรับป้ายที่นั่ง (เช่น A1, A2) แปลงเป็นรหัสที่นั่ง (s_id) แล้วล็อกที่นั่ง
     * โซนยืนรับจำนวนบัตร (quantity) แล้วกันจำนวนไว้จนกว่าจะชำระเงินหรือหมดเวลา
     *
     * @param Request $request concert_id, zone_id, seats[] หรือ quantity
     * @return JsonResponse { booking_id, redirect } หรือข้อความผิดพลาด
     * @throws ValidationException เมื่อข้อมูลที่ส่งมาไม่ถูกต้อง
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException เมื่อสร้างการจองไม่ได้
     */
    public function reserveBooking(Request $request): JsonResponse
    {
        $data = $request->validate([
            'concert_id' => ['required', 'integer'],
            'zone_id' => ['required', 'integer'],
            'seats' => ['nullable', 'array'],
            'seats.*' => ['required', 'string', 'max:'.self::SEAT_LABEL_MAX_LENGTH],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            /* --- Start: ตรวจคอนเสิร์ตและโซนที่เลือก --- */
            // Concert ใช้ SoftDeletes: คอนเสิร์ตที่ถูกลบจะหาไม่เจอเอง
            $concert = Concert::find($data['concert_id']);
            $zone = $concert
                ? Zone::query()->whereKey($data['zone_id'])->where('z_concert_id', $concert->c_id)->first()
                : null;

            if (! $concert || ! $zone) {
                return response()->json(['message' => 'ไม่พบคอนเสิร์ตหรือโซนที่เลือก'], Response::HTTP_NOT_FOUND);
            }

            // ปล่อยที่นั่งที่หมดเวลาก่อน เพื่อให้จองที่นั่งเดิมได้ทันทีที่ครบเวลา
            Booking::releaseExpired($concert->c_id);

            // กดจองใหม่ = ไม่ได้อยู่หน้าชำระเงินของการจองเดิมแล้ว: ยกเลิกการจองที่ยังไม่ได้กดชำระเงินของคนนี้ก่อน
            $this->releaseOwnUnpaidBookings($request, $concert);

            // จองได้เฉพาะคอนเสิร์ตที่เปิดขายอยู่ ยังอยู่ในช่วงขายบัตร ยังไม่ถึงเวลาแสดง และบัตรยังไม่หมด
            if (! $concert->canBook()) {
                return response()->json(['message' => $concert->bookingBlockedMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            /* --- End: ตรวจคอนเสิร์ตและโซนที่เลือก --- */

            $maxTickets = (int) ($concert->max_ticket_per_order ?: self::DEFAULT_MAX_TICKETS_PER_ORDER);
            $customerId = (int) $request->user()->u_id;

            return $zone->isStanding()
                ? $this->reserveStandingZone($customerId, $concert, $zone, (int) ($data['quantity'] ?? 0), $maxTickets)
                : $this->reserveSeatedZone($customerId, $concert, $zone, $data['seats'] ?? [], $maxTickets);
        } catch (Throwable $exception) {
            $this->handleUnexpectedError($exception, 'จองไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * getBookingHistory($customerId)
     * ดึงประวัติการจองของลูกค้า เรียงจากล่าสุด
     *
     * @param int $customerId รหัสลูกค้า
     * @return Collection ของ Booking
     */
    public function getBookingHistory(int $customerId): Collection
    {
        return Booking::with(['concert', 'bookingSeats', 'customerOrder'])
            ->where('b_user_id', $customerId)
            ->orderBy('booking_date', 'desc')
            ->get();
    }

    /**
     * releaseOwnUnpaidBookings($request, $concert)
     * ยกเลิกการจองของผู้ใช้คนนี้ในคอนเสิร์ตนี้ที่ยังไม่ได้กดชำระเงิน (ที่นั่งถูกล็อกเฉพาะตอนอยู่หน้าชำระเงิน)
     * ยังไม่ได้เข้าสู่ระบบ = ไม่ทำอะไร
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param Concert $concert คอนเสิร์ตที่เปิดอยู่
     * @return void
     */
    private function releaseOwnUnpaidBookings(Request $request, Concert $concert): void
    {
        $user = $request->user();
        if (! $user) {
            return;
        }

        Booking::releaseUnpaidByUser(
            (int) $user->u_id,
            $concert->zones()->pluck('z_id')->map(fn ($zoneId) => (int) $zoneId)->all()
        );
    }

    /**
     * findConcertForPage($request)
     * หาคอนเสิร์ตของหน้านี้: ตาม concert_id ที่ส่งมา ถ้าไม่ส่งมาใช้คอนเสิร์ตที่เปิดขายและใกล้ถึงวันแสดงที่สุด
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @return Concert|null คอนเสิร์ตที่พบ (null ถ้าไม่มี)
     */
    private function findConcertForPage(Request $request): ?Concert
    {
        $concertId = (int) $request->query('concert_id');

        if ($concertId) {
            return (new ConcertController)->getConcertDetail($concertId);
        }

        return Concert::with(['organization', 'zones'])
            ->whereDisplayStatus(Concert::STATUS_ON_SALE)   // คอนเสิร์ตที่จองได้จริงตอนนี้
            ->orderBy('event_datetime', 'asc')
            ->first();
    }

    /**
     * buildBookingZone($zone, $ownLockedSeatIds)
     * ข้อมูลโซนสำหรับหน้าเลือกที่นั่ง (ผังที่นั่ง ราคา ที่ว่าง)
     *
     * @param Zone $zone โซนที่ต้องการ
     * @param array $ownLockedSeatIds รหัสที่นั่งที่ผู้ใช้ล็อกไว้เอง
     * @return array ข้อมูลโซนที่ JS หน้า booking ใช้
     */
    private function buildBookingZone(Zone $zone, array $ownLockedSeatIds): array
    {
        $snapshot = $this->zoneSeatSnapshot($zone, $ownLockedSeatIds);

        return [
            'zone_id' => $zone->z_id,   // ชื่อ key เดิมที่ JS หน้า booking ใช้ส่งกลับมาตอนจอง
            'name' => $zone->name,
            'zone_type' => $zone->zone_type,
            'price' => (int) $zone->price,
            'seats' => $snapshot['seats'],
            'capacity' => $snapshot['capacity'],   // ใช้คิดสีป้ายที่นั่งว่าง (<= 30% = เหลือง)
            'color' => $zone->color,
            'rows' => $snapshot['rows'],
            'columns' => $snapshot['columns'],
            'occupied' => $snapshot['occupied'],
            'pending' => $snapshot['pending'],
        ];
    }

    /**
     * buildDetailZone($zone)
     * ข้อมูลโซนสำหรับหน้ารายละเอียดคอนเสิร์ต (ราคา และจำนวนที่ว่าง)
     *
     * @param Zone $zone โซนที่ต้องการ
     * @return array ข้อมูลโซนสำหรับตารางโซน
     */
    private function buildDetailZone(Zone $zone): array
    {
        return [
            'zone_id' => $zone->z_id,
            'name' => $zone->name,
            'price' => (int) $zone->price,
            'color' => $zone->color,
            'seats' => $zone->getAvailableCapacity(),
            'capacity' => $zone->isStanding() ? (int) $zone->capacity : $zone->seats()->count(),
        ];
    }

    /**
     * getOwnLockedSeatIds($request, $concert)
     * ที่นั่งที่ผู้ใช้คนนี้ล็อกไว้เองและยังไม่ชำระ: ไม่นับเป็น "คนอื่นกำลังชำระเงิน" (สีส้ม) แต่ยังเลือกซ้ำไม่ได้
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param Concert $concert คอนเสิร์ตที่เปิดหน้าอยู่
     * @return array รหัสที่นั่งที่ผู้ใช้ล็อกไว้เอง (ว่างถ้ายังไม่ login)
     */
    private function getOwnLockedSeatIds(Request $request, Concert $concert): array
    {
        return $this->getOwnLockedSeatIdsForZones(
            $request,
            $concert->zones->pluck('z_id')->map(fn ($id) => (int) $id)->all()
        );
    }

    /**
     * getOwnLockedSeatIdsForZones($request, $zoneIds)
     * รหัสที่นั่งที่ผู้ใช้คนนี้ล็อกไว้เองและยังไม่ชำระ ในกลุ่มโซนที่ระบุ
     *
     * @param Request $request คำขอ HTTP ที่ส่งมา
     * @param array<int, int> $zoneIds รหัสโซนของคอนเสิร์ต
     * @return array<int, int> รหัสที่นั่งที่ผู้ใช้ล็อกไว้เอง (ว่างถ้ายังไม่ login หรือไม่มีโซน)
     */
    private function getOwnLockedSeatIdsForZones(Request $request, array $zoneIds): array
    {
        $user = $request->user();
        if (! $user || $zoneIds === []) {
            return [];
        }

        return BookingSeat::whereHas('booking', function ($query) use ($user, $zoneIds) {
            $query->where('b_user_id', $user->u_id)
                ->whereIn('b_zone_id', $zoneIds)
                ->where('status', Booking::STATUS_PENDING_PAYMENT);
        })->pluck('bs_seat_id')->map(fn ($seatId) => (int) $seatId)->all();
    }

    /**
     * buildSeatStatusCacheEntry($zone)
     * สร้างข้อมูลสถานะที่นั่งของหนึ่งโซนสำหรับเก็บใน cache (ยังไม่แยกที่นั่งที่ผู้ใช้ล็อกเอง)
     *
     * @param Zone $zone โซนที่ต้องการ
     * @return array ข้อมูลโซนสำหรับ cache
     */
    private function buildSeatStatusCacheEntry(Zone $zone): array
    {
        if ($zone->isStanding()) {
            return [
                'zone_id' => (int) $zone->z_id,
                'seats' => $zone->getAvailableCapacity(),
                'capacity' => (int) $zone->capacity,
                'occupied' => [],
                'pending' => [],
                'locked_seat_map' => [],
            ];
        }

        $seats = $zone->seats()->get(['s_id', 'row', 'number', 'seat_booking_status', 'seat_status']);
        $classified = $this->classifySeatLabels($seats, [], $this->seatLockService->heldSeatIds((int) $zone->z_id));

        return [
            'zone_id' => (int) $zone->z_id,
            'seats' => $classified['available_count'],
            'capacity' => $seats->count(),
            'occupied' => $classified['occupied'],
            'pending' => $classified['pending'],
            'locked_seat_map' => $classified['locked_seat_map'],
        ];
    }

    /**
     * formatSeatStatusZones($cachedZones, $ownLockedSeatIds)
     * แปลงข้อมูลโซนจาก cache เป็นรูปแบบตอบกลับ JSON โดยย้ายที่นั่งที่ผู้ใช้ล็อกเองจาก pending ไป occupied
     *
     * @param array $cachedZones ข้อมูลโซนจาก cache
     * @param array<int, int> $ownLockedSeatIds รหัสที่นั่งที่ผู้ใช้ล็อกไว้เอง
     * @return array รายการโซนพร้อมส่งกลับใน response
     */
    private function formatSeatStatusZones(array $cachedZones, array $ownLockedSeatIds): array
    {
        $ownLookup = $ownLockedSeatIds !== [] ? array_flip($ownLockedSeatIds) : [];

        return array_map(function (array $zone) use ($ownLookup): array {
            $occupied = $zone['occupied'];
            $pending = $zone['pending'];

            if ($ownLookup !== [] && ! empty($zone['locked_seat_map'])) {
                $ownLabels = [];
                foreach ($zone['locked_seat_map'] as $seatId => $label) {
                    if (isset($ownLookup[(int) $seatId])) {
                        $ownLabels[$label] = true;
                    }
                }

                if ($ownLabels !== []) {
                    $pending = array_values(array_filter(
                        $pending,
                        fn (string $label) => ! isset($ownLabels[$label])
                    ));
                    foreach (array_keys($ownLabels) as $label) {
                        $occupied[] = $label;
                    }
                }
            }

            return [
                'zone_id' => $zone['zone_id'],
                'seats' => $zone['seats'],
                'capacity' => $zone['capacity'],
                'occupied' => $occupied,
                'pending' => $pending,
            ];
        }, $cachedZones);
    }

    /**
     * zoneSeatSnapshot($zone, $ownLockedSeatIds)
     * สถานะที่นั่งปัจจุบันของโซน: จำนวนที่ว่าง ความจุ แถว เลขที่นั่ง ที่นั่งที่ขายแล้ว และที่นั่งที่คนอื่นกำลังทำรายการ (สีส้ม)
     * ใช้ตอนเปิดหน้าจอง (showBooking)
     *
     * @param Zone $zone โซนที่ต้องการ
     * @param array $ownLockedSeatIds รหัสที่นั่งที่ผู้ใช้ล็อกไว้เอง
     * @return array seats, capacity, rows, columns, occupied, pending
     */
    private function zoneSeatSnapshot(Zone $zone, array $ownLockedSeatIds): array
    {
        // โซนยืน: ไม่มีผังที่นั่ง ใช้ความจุตามที่ตั้งไว้ในโซน
        if ($zone->isStanding()) {
            return [
                'seats' => $zone->getAvailableCapacity(),
                'capacity' => (int) $zone->capacity,
                'rows' => [],
                'columns' => [],
                'occupied' => [],
                'pending' => [],
            ];
        }

        // โซนนั่ง: ผังที่นั่งจริงของโซน (แยกตามโซน) ความจุ = จำนวนที่นั่งทั้งหมด
        $seats = $zone->seats()->get(['s_id', 'row', 'number', 'seat_booking_status', 'seat_status']);
        $heldSeatIds = $this->seatLockService->heldSeatIds((int) $zone->z_id);
        $labels = $this->classifySeatLabels($seats, $ownLockedSeatIds, $heldSeatIds);

        return [
            'seats' => $labels['available_count'],
            'capacity' => $seats->count(),
            'rows' => $seats->pluck('row')->unique()->sort()->values()->all(),
            'columns' => $seats->pluck('number')->unique()->sort()->values()->all(),
            'occupied' => $labels['occupied'],
            'pending' => $labels['pending'],
        ];
    }

    /**
     * classifySeatLabels($seats, $ownLockedSeatIds, $heldSeatIds)
     * แยกป้ายที่นั่งเป็น "เลือกไม่ได้" (ขายแล้ว/ปิดใช้งาน/ล็อกไว้เอง) และ "คนอื่นกำลังทำรายการ" (ล็อกใน Redis แสดงสีส้ม) พร้อมนับที่นั่งว่าง
     *
     * @param Collection $seats ที่นั่งของโซน
     * @param array $ownLockedSeatIds รหัสที่นั่งที่ผู้ใช้ล็อกไว้เอง
     * @param array $heldSeatIds รหัสที่นั่งที่ถูกล็อกรอชำระเงินใน Redis (SeatLockService::heldSeatIds)
     * @return array occupied, pending, available_count, locked_seat_map
     */
    private function classifySeatLabels(Collection $seats, array $ownLockedSeatIds, array $heldSeatIds = []): array
    {
        $occupied = [];
        $pending = [];
        $lockedSeatMap = [];
        $availableCount = 0;
        $ownLookup = $ownLockedSeatIds !== [] ? array_flip($ownLockedSeatIds) : [];
        $heldLookup = $heldSeatIds !== [] ? array_flip($heldSeatIds) : [];

        foreach ($seats as $seat) {
            $label = $seat->label();
            $status = $seat->displayStatus(isset($heldLookup[(int) $seat->s_id]));
            $isOwnLock = isset($ownLookup[(int) $seat->s_id]);

            if ($status === Seat::DISPLAY_AVAILABLE) {
                $availableCount++;
            } elseif ($status === Seat::DISPLAY_LOCKED && ! $isOwnLock) {
                $pending[] = $label;
                $lockedSeatMap[(int) $seat->s_id] = $label;
            } else {
                // ที่นั่งที่ล็อกไว้เอง ขายแล้ว หรือปิดใช้งาน (disabled / blocked) เลือกไม่ได้
                $occupied[] = $label;
            }
        }

        return [
            'occupied' => $occupied,
            'pending' => $pending,
            'available_count' => $availableCount,
            'locked_seat_map' => $lockedSeatMap,
        ];
    }

    /**
     * sumStandingQuantities($standingItems)
     * รวมจำนวนบัตรยืนตามโซน
     *
     * @param array $standingItems [['zone_id' => ..., 'quantity' => ...]]
     * @return array [รหัสโซน => จำนวนบัตรรวม]
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 422 เมื่อรายการไม่ถูกต้อง
     */
    private function sumStandingQuantities(array $standingItems): array
    {
        $standingQuantities = [];

        foreach ($standingItems as $item) {
            $zoneId = is_array($item) ? (int) ($item['zone_id'] ?? 0) : 0;
            $quantity = is_array($item) ? (int) ($item['quantity'] ?? self::DEFAULT_STANDING_QUANTITY) : 0;

            if ($zoneId < 1 || $quantity < 1) {
                abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'รายการบัตรยืนไม่ถูกต้อง');
            }

            $standingQuantities[$zoneId] = ($standingQuantities[$zoneId] ?? 0) + $quantity;
        }

        return $standingQuantities;
    }

    /**
     * assertSingleZoneRequest($seatIds, $standingQuantities)
     * ตรวจว่าจองเพียง 1 โซน และมีรายการที่ต้องการจองจริง
     *
     * @param array $seatIds รหัสที่นั่งที่จอง
     * @param array $standingQuantities [รหัสโซน => จำนวนบัตรยืน]
     * @return void
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 422 เมื่อจองหลายโซนหรือไม่มีรายการ
     */
    private function assertSingleZoneRequest(array $seatIds, array $standingQuantities): void
    {
        if (($seatIds && $standingQuantities) || count($standingQuantities) > 1) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'จองได้ครั้งละ 1 โซนเท่านั้น');
        }

        if (! $seatIds && ! $standingQuantities) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'ไม่มีรายการที่ต้องการจอง');
        }
    }

    /**
     * createBookingRecords($customerId, $concertId, $seatIds, $standingQuantities)
     * สร้างข้อมูลการจองทั้งหมดในธุรกรรมเดียว: ล็อกที่นั่งหรือจำนวนบัตรยืน สร้าง booking ล็อกที่นั่ง และกันจำนวนบัตรยืน
     *
     * @param int $customerId รหัสลูกค้า
     * @param int $concertId รหัสคอนเสิร์ต
     * @param array $seatIds รหัสที่นั่งที่จอง (โซนนั่ง)
     * @param array $standingQuantities [รหัสโซน => จำนวนบัตรยืน] (โซนยืน)
     * @param array $hold code (เจ้าของล็อก), expiresAt (หมดเวลาการจอง), holdUntil (เวลาล็อกใน Redis), seatZoneId, standingZoneId
     * @return Booking ที่สร้างขึ้น
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 409 ที่นั่ง/บัตรไม่พอ, 422 รายการไม่ถูกต้อง
     */
    private function createBookingRecords(int $customerId, int $concertId, array $seatIds, array $standingQuantities, array $hold): Booking
    {
        /* --- Start: ตรวจที่นั่ง หรือกันจำนวนบัตรยืนใน Redis --- */
        $reservation = $seatIds
            ? $this->lockSeatedReservation($concertId, $seatIds)
            : $this->lockStandingReservation($concertId, $standingQuantities, $hold);
        /* --- End: ตรวจที่นั่ง หรือกันจำนวนบัตรยืนใน Redis --- */

        $booking = $this->persistBooking(
            $customerId,
            $concertId,
            $reservation['zone'],
            $reservation['quantity'],
            $reservation['standingQuantity'],
            $hold
        );

        // โซนที่นั่ง: บันทึก BookingSeat + ประวัติ SeatLockLog (ตัวล็อกจริงอยู่ใน Redis แล้ว)
        $this->lockSeatsForBooking($booking, $reservation['seats']);

        // โซนยืน: จำนวนที่กันไว้อยู่ใน Redis แล้ว แจ้งหน้าเว็บว่าจำนวนบัตรว่างของโซนเปลี่ยน
        if ($reservation['standingQuantity'] !== null) {
            SeatRealtime::zoneChanged((int) $reservation['zone']->z_id);
        }

        return $booking;
    }

    /**
     * lockSeatedReservation($concertId, $seatIds)
     * ตรวจที่นั่งที่เลือก (ล็อกใน Redis แล้ว จึงไม่มีคนอื่นจองที่นั่งเดียวกันพร้อมกันได้)
     * ว่าอยู่โซนเดียวกันของคอนเสิร์ตนี้ ยังไม่ขาย และเปิดใช้งานอยู่
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param array $seatIds รหัสที่นั่งที่จอง
     * @return array zone, quantity, seats, standingQuantity
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 409 ที่นั่งไม่ว่าง, 422 ไม่พบที่นั่งหรือจองหลายโซน
     */
    private function lockSeatedReservation(int $concertId, array $seatIds): array
    {
        $seats = Seat::query()->whereIn('s_id', $seatIds)->orderBy('s_id')->get();

        if ($seats->count() !== count($seatIds)) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'ไม่พบที่นั่งบางรายการ');
        }
        if ($seats->pluck('s_zone_id')->unique()->count() !== 1) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'จองได้ครั้งละ 1 โซนเท่านั้น');
        }

        $zone = Zone::query()->whereKey($seats->first()->s_zone_id)->where('z_concert_id', $concertId)->firstOrFail();

        foreach ($seats as $seat) {
            if ($seat->seat_booking_status !== Seat::STATUS_AVAILABLE || $seat->seat_status !== Seat::SEAT_AVAILABLE) {
                abort(Response::HTTP_CONFLICT, "ที่นั่ง {$seat->label()} ไม่ว่างแล้ว กรุณาเลือกที่นั่งใหม่");
            }
        }

        return [
            'zone' => $zone,
            'quantity' => $seats->count(),
            'seats' => $seats,
            'standingQuantity' => null,
        ];
    }

    /**
     * lockStandingReservation($concertId, $standingQuantities, $hold)
     * กันจำนวนบัตรยืนไว้ใน Redis ถ้ารวมกับที่คนอื่นกันไว้แล้วไม่เกิน (ความจุ - ขายแล้ว)
     * ล็อกแถว zone_inventory ไว้ระหว่างอ่านยอดขาย เพื่อไม่ให้ยอดขายเปลี่ยนระหว่างตรวจ
     *
     * @param int $concertId รหัสคอนเสิร์ต
     * @param array $standingQuantities [รหัสโซน => จำนวนบัตรยืน] (มี 1 โซน)
     * @param array $hold code (เจ้าของล็อก), holdUntil (เวลาล็อกใน Redis)
     * @return array zone, quantity, seats, standingQuantity
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 409 บัตรไม่พอ, 422 ไม่ใช่โซนยืน
     */
    private function lockStandingReservation(int $concertId, array $standingQuantities, array $hold): array
    {
        $zoneId = (int) array_key_first($standingQuantities);
        $quantity = $standingQuantities[$zoneId];
        $zone = Zone::query()->whereKey($zoneId)->where('z_concert_id', $concertId)->firstOrFail();

        if (! $zone->isStanding()) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'รายการบัตรยืนไม่ถูกต้อง');
        }

        // จำนวนที่กันได้ทั้งโซน = ความจุ - ขายแล้ว (ส่วนที่รอชำระเงินอยู่ใน Redis ตรวจใน acquireStanding)
        $inventory = ZoneInventory::lockForZone((int) $zone->z_id);
        $limit = $inventory->available((int) $zone->capacity);

        if (! $this->seatLockService->acquireStanding((int) $zone->z_id, $hold['code'], $quantity, $hold['holdUntil'], $limit)) {
            abort(Response::HTTP_CONFLICT, "โซน {$zone->name} เหลือบัตรไม่พอ");
        }

        return [
            'zone' => $zone,
            'quantity' => $quantity,
            'seats' => collect(),
            'standingQuantity' => $quantity,
        ];
    }

    /**
     * persistBooking($customerId, $concertId, $zone, $quantity, $standingQuantity, $hold)
     * บันทึก Booking (1 การจอง = 1 โซน) พร้อม snapshot ชื่อโซนและราคา และจองเลขคำสั่งซื้อไว้
     * รหัสการจองและเวลาหมดอายุตรงกับล็อกใน Redis
     *
     * @param int $customerId รหัสลูกค้า
     * @param int $concertId รหัสคอนเสิร์ต
     * @param Zone $zone โซนที่จอง
     * @param int $quantity จำนวนบัตรที่จอง
     * @param int|null $standingQuantity จำนวนบัตรยืน (null ถ้าเป็นโซนนั่ง)
     * @param array $hold code (รหัสการจอง), expiresAt (เวลาหมดอายุ)
     * @return Booking การจองที่สร้างขึ้น
     */
    private function persistBooking(int $customerId, int $concertId, Zone $zone, int $quantity, ?int $standingQuantity, array $hold): Booking
    {
        $unitPrice = (float) $zone->price;

        // schema 3.5.1: จองเลขคำสั่งซื้อไว้ที่ booking.order_code_reserved ตั้งแต่สร้างการจอง (ล็อกแถวคอนเสิร์ตกันเลขซ้ำ)
        $concert = Concert::query()->whereKey($concertId)->lockForUpdate()->firstOrFail();

        return Booking::create([
            'booking_code' => $hold['code'],
            'order_code_reserved' => Booking::generateOrderCode($concert),
            'b_user_id' => $customerId,
            'b_zone_id' => $zone->z_id,
            'booking_date' => now(),
            'total_amount' => $unitPrice * $quantity,
            'status' => Booking::STATUS_PENDING_PAYMENT,
            'expiry_time' => $hold['expiresAt'],
            'zone_price_snapshot' => $unitPrice,
            'zone_name_snapshot' => $zone->name,
            'standing_quantity' => $standingQuantity,
        ]);
    }

    /**
     * lockSeatsForBooking($booking, $seats)
     * บันทึก BookingSeat และประวัติ SeatLockLog ของการจองนี้ แล้วแจ้งผังที่นั่งแบบ Real-time
     * (ไม่เขียน LOCKED ลงตาราง seat แล้ว ตัวล็อกจริงอยู่ใน Redis)
     *
     * @param Booking $booking การจองที่สร้างแล้ว
     * @param Collection $seats ที่นั่งที่จอง (ว่างสำหรับโซนยืน)
     * @return void
     */
    private function lockSeatsForBooking(Booking $booking, Collection $seats): void
    {
        foreach ($seats as $seat) {
            BookingSeat::create([
                'bs_booking_id' => $booking->b_id,
                'bs_seat_id' => $seat->s_id,
                'seat_label_snapshot' => $seat->label(),
            ]);

            SeatLockLog::create([
                'sll_booking_id' => $booking->b_id,
                'sll_seat_id' => $seat->s_id,
                'locked_at' => now(),
                'expires_at' => $booking->expiry_time,
            ]);

            SeatRealtime::seatChanged($seat);
        }
    }

    /**
     * reserveStandingZone($customerId, $concert, $zone, $quantity, $maxTickets)
     * จองโซนยืนตามจำนวนบัตร
     *
     * @param int $customerId รหัสลูกค้า
     * @param Concert $concert คอนเสิร์ตที่จอง
     * @param Zone $zone โซนยืนที่เลือก
     * @param int $quantity จำนวนบัตรที่ต้องการ
     * @param int $maxTickets จำนวนบัตรสูงสุดต่อครั้ง
     * @return JsonResponse ลิงก์ไปหน้าชำระเงิน หรือข้อความผิดพลาด
     */
    private function reserveStandingZone(int $customerId, Concert $concert, Zone $zone, int $quantity, int $maxTickets): JsonResponse
    {
        if ($quantity < 1) {
            return response()->json(['message' => 'กรุณาเลือกจำนวนบัตร'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($quantity > $maxTickets) {
            return response()->json(['message' => "จองได้สูงสุด {$maxTickets} ใบต่อครั้ง"], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $booking = $this->createBooking($customerId, (int) $concert->c_id, [], [
            ['zone_id' => $zone->z_id, 'quantity' => $quantity],
        ]);

        return $this->buildBookingCreatedResponse($booking);
    }

    /**
     * reserveSeatedZone($customerId, $concert, $zone, $seatLabels, $maxTickets)
     * จองโซนนั่งตามป้ายที่นั่งที่เลือก (เช่น A1, A2)
     *
     * @param int $customerId รหัสลูกค้า
     * @param Concert $concert คอนเสิร์ตที่จอง
     * @param Zone $zone โซนนั่งที่เลือก
     * @param array $seatLabels ป้ายที่นั่งที่เลือก
     * @param int $maxTickets จำนวนที่นั่งสูงสุดต่อครั้ง
     * @return JsonResponse ลิงก์ไปหน้าชำระเงิน หรือข้อความผิดพลาด
     */
    private function reserveSeatedZone(int $customerId, Concert $concert, Zone $zone, array $seatLabels, int $maxTickets): JsonResponse
    {
        $labels = array_values(array_unique($seatLabels));

        if (count($labels) === 0) {
            return response()->json(['message' => 'กรุณาเลือกที่นั่ง'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (count($labels) > $maxTickets) {
            return response()->json(['message' => "จองได้สูงสุด {$maxTickets} ที่นั่งต่อครั้ง"], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $seatIds = $this->findSeatIdsByLabels($zone, $labels);
        if (count($seatIds) !== count($labels)) {
            return response()->json(['message' => 'ไม่พบที่นั่งบางรายการในโซนนี้'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $booking = $this->createBooking($customerId, (int) $concert->c_id, $seatIds);

        return $this->buildBookingCreatedResponse($booking);
    }

    /**
     * findSeatIdsByLabels($zone, $labels)
     * แปลงป้ายที่นั่ง (แถว + เลข) เป็นรหัสที่นั่งของโซนนี้
     *
     * @param Zone $zone โซนที่เลือก
     * @param array $labels ป้ายที่นั่ง เช่น ['A1', 'A2']
     * @return array รหัสที่นั่งที่พบ
     */
    private function findSeatIdsByLabels(Zone $zone, array $labels): array
    {
        $placeholders = implode(',', array_fill(0, count($labels), '?'));

        return Seat::where('s_zone_id', $zone->z_id)
            ->whereRaw("CONCAT(`row`, `number`) IN ({$placeholders})", $labels)
            ->pluck('s_id')
            ->all();
    }

    /**
     * buildBookingCreatedResponse($booking)
     * คำตอบเมื่อจองสำเร็จ: รหัสการจองและลิงก์ไปหน้าชำระเงิน
     *
     * @param Booking $booking การจองที่สร้างแล้ว
     * @return JsonResponse { booking_id, redirect }
     */
    private function buildBookingCreatedResponse(Booking $booking): JsonResponse
    {
        return response()->json([
            'booking_id' => $booking->b_id,
            'redirect' => url(self::PAYMENT_PATH.$booking->b_id),
        ], Response::HTTP_CREATED);
    }

    /**
     * handleUnexpectedError($exception, $message)
     * จัดการข้อผิดพลาดที่ไม่คาดคิด: บันทึก log แล้วตอบ 500 พร้อมข้อความที่เข้าใจได้
     * ข้อผิดพลาดที่ Laravel จัดการเองอยู่แล้ว (abort, ไม่พบข้อมูล, ตรวจข้อมูลไม่ผ่าน) ถูกส่งต่อโดยไม่แปลง
     *
     * @param Throwable $exception ข้อผิดพลาดที่เกิดขึ้น
     * @param string $message ข้อความแจ้งผู้ใช้
     * @return never
     * @throws Throwable เมื่อเป็นข้อผิดพลาดที่ Laravel จัดการเอง
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 500 สำหรับข้อผิดพลาดอื่น
     */
    private function handleUnexpectedError(Throwable $exception, string $message): never
    {
        if ($exception instanceof HttpExceptionInterface
            || $exception instanceof ModelNotFoundException
            || $exception instanceof ValidationException) {
            throw $exception;
        }

        report($exception);
        abort(Response::HTTP_INTERNAL_SERVER_ERROR, $message);
    }
}
