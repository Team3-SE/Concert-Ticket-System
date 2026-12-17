<?php

/**
 * TestController
 * ควบคุม endpoint สำหรับทดสอบ Concurrent Correctness Test
 * ใช้สำหรับรีเซ็ตข้อมูลก่อนแต่ละรอบ และตรวจสอบ Invariant ของฐานข้อมูลหลังแต่ละรอบ
 * อ้างอิงโครงสร้างตารางจากระบบจริง (booking_seat, seat_lock_log ไม่มีคอลัมน์ zone_id)
 *
 * Author : 67160300 มนพัทธ์
 * Created : 17/12/2569
 * Updated : 17/12/2569 67160300 มนพัทธ์
 */

namespace App\Http\Controllers\Test;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\SeatLockLog;
use App\Services\SeatLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class TestController extends Controller
{
    /**
     * __construct($seatLockService)
     * รับ SeatLockService มาใช้ในการปล่อยล็อกใน Redis
     *
     * @param SeatLockService $seatLockService บริการจัดการล็อกที่นั่ง
     */
    public function __construct(private readonly SeatLockService $seatLockService) {}

    /**
     * reset($request)
     * รีเซ็ตข้อมูลการจองและล็อกที่นั่งก่อนแต่ละรอบของการทดสอบ
     * ลบ booking, booking_seat, seat_lock_log และปล่อยล็อกใน Redis
     *
     * @param Request $request คำขอ HTTP ต้องมี concert_id และ zone_id
     * @return JsonResponse
     */
    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'concert_id' => ['required', 'integer'],
            'zone_id' => ['required', 'integer'],
        ]);

        $zoneId = (int) $data['zone_id'];

        try {
            return DB::transaction(function () use ($zoneId) {
                /* --- Start: หา booking ทั้งหมดที่ยังไม่ชำระเงินในโซนนี้ --- */
                $bookings = Booking::where('b_zone_id', $zoneId)
                    ->where('status', Booking::STATUS_PENDING_PAYMENT)
                    ->get();
                /* --- End: หา booking --- */

                /* --- Start: ปล่อยล็อกใน Redis สำหรับทุกที่นั่งที่ถูกล็อก --- */
                $seatIds = $bookings
                    ->flatMap(fn ($b) => $b->bookingSeats->pluck('bs_seat_id'))
                    ->unique()
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if ($seatIds !== []) {
                    $this->seatLockService->releaseSeats($zoneId, $seatIds, 'test_reset');
                }
                /* --- End: ปล่อยล็อกใน Redis --- */

                /* --- Start: ลบข้อมูลที่เกี่ยวข้องกับการจอง --- */
                foreach ($bookings as $booking) {
                    SeatLockLog::where('sll_booking_id', $booking->b_id)->delete();
                    BookingSeat::where('bs_booking_id', $booking->b_id)->delete();
                    $booking->delete();
                }
                /* --- End: ลบข้อมูลการจอง --- */

                return response()->json([
                    'ok' => true,
                    'message' => 'รีเซ็ตข้อมูลการจองเรียบร้อยแล้ว',
                    'deleted_bookings' => $bookings->count(),
                    'released_seats' => count($seatIds),
                ]);
            });
        } catch (Throwable $exception) {
            return response()->json([
                'ok' => false,
                'message' => 'รีเซ็ตข้อมูลไม่สำเร็จ: ' . $exception->getMessage(),
            ], 500);
        }
    }

    /**
     * verify($request)
     * ตรวจสอบ Invariant ของฐานข้อมูลหลังจบการทดสอบแต่ละรอบ
     * ตรวจว่าไม่มี Double Booking, ไม่มีข้อมูลบางส่วน, ไม่มี lock ค้าง
     *
     * @param Request $request คำขอ HTTP ต้องมี concert_id, zone_id, caseId, expectSuccess, expectConflict
     * @return JsonResponse
     */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'concert_id' => ['required', 'integer'],
            'zone_id' => ['required', 'integer'],
            'caseId' => ['required', 'string'],
            'expectSuccess' => ['required', 'integer', 'min:0'],
            'expectConflict' => ['required', 'integer', 'min:0'],
        ]);

        $zoneId = (int) $data['zone_id'];
        $caseId = $data['caseId'];
        $expectSuccess = (int) $data['expectSuccess'];

        $errors = [];

        try {
            /* --- Start: ตรวจ Double Booking --- */
            // Seat เดียวต้องไม่ผูกกับ booking active มากกว่า 1 รายการ
            // booking_seat ไม่มีคอลัมน์ zone_id จึงต้อง join กับ bookings ก่อนกรอง zone
            $doubleBookings = DB::table('booking_seat as bs')
                ->join('bookings as b', 'bs.bs_booking_id', '=', 'b.b_id')
                ->where('b.b_zone_id', $zoneId)
                ->where('b.status', Booking::STATUS_PENDING_PAYMENT)
                ->groupBy('bs.bs_seat_id')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            if ($doubleBookings->isNotEmpty()) {
                $seatIds = $doubleBookings->pluck('bs.bs_seat_id')->implode(', ');
                $errors[] = "Double Booking พบที่นั่งซ้ำ: {$seatIds}";
            }
            /* --- End: ตรวจ Double Booking --- */

            /* --- Start: ตรวจข้อมูลบางส่วน (Partial Data) --- */
            // booking ที่มีสถานะ PENDING_PAYMENT ต้องมี booking_seat อย่างน้อย 1 รายการ
            $orphanBookings = Booking::where('b_zone_id', $zoneId)
                ->where('status', Booking::STATUS_PENDING_PAYMENT)
                ->whereDoesntHave('bookingSeats')
                ->get();

            if ($orphanBookings->isNotEmpty()) {
                $bookingIds = $orphanBookings->pluck('b_id')->implode(', ');
                $errors[] = "ข้อมูลบางส่วน: booking ไม่มี booking_seat: {$bookingIds}";
            }

            // booking_seat ต้องมี booking ตัวต้นสังกัดที่ถูกต้อง (booking_seat ไม่มี zone_id จึงกรองผ่าน booking)
            $orphanBookingSeats = DB::table('booking_seat as bs')
                ->leftJoin('bookings as b', 'bs.bs_booking_id', '=', 'b.b_id')
                ->where('b.b_id', null)
                ->get();

            if ($orphanBookingSeats->isNotEmpty()) {
                $seatIds = $orphanBookingSeats->pluck('bs.bs_seat_id')->implode(', ');
                $errors[] = "booking_seat ยังค้างโดยไม่มี booking: {$seatIds}";
            }
            /* --- End: ตรวจข้อมูลบางส่วน --- */

            /* --- Start: ตรวจ lock ค้างใน SeatLockLog --- */
            // seat_lock_log ต้องมี booking ตัวต้นสังกัด (seat_lock_log ไม่มี zone_id จึงกรองผ่าน booking)
            $orphanLockLogs = DB::table('seat_lock_log as sll')
                ->leftJoin('bookings as b', 'sll.sll_booking_id', '=', 'b.b_id')
                ->where('b.b_id', null)
                ->get();

            if ($orphanLockLogs->isNotEmpty()) {
                $logIds = $orphanLockLogs->pluck('sll.sll_id')->implode(', ');
                $errors[] = "seat_lock_log ค้างโดยไม่มี booking: {$logIds}";
            }
            /* --- End: ตรวจ lock ค้าง --- */

            /* --- Start: ตรวจจำนวน booking ที่สำเร็จ --- */
            $activeBookings = Booking::where('b_zone_id', $zoneId)
                ->where('status', Booking::STATUS_PENDING_PAYMENT)
                ->count();

            if ($activeBookings !== $expectSuccess) {
                $errors[] = "จำนวน booking ที่สำเร็จไม่ตรง: คาดว่า {$expectSuccess} แต่ได้ {$activeBookings}";
            }
            /* --- End: ตรวจจำนวน --- */

            if ($errors !== []) {
                return response()->json([
                    'ok' => false,
                    'caseId' => $caseId,
                    'errors' => $errors,
                ], 400);
            }

            return response()->json([
                'ok' => true,
                'caseId' => $caseId,
                'message' => 'การตรวจสอบฐานข้อมูลผ่านทุกเงื่อนไข',
                'active_bookings' => $activeBookings,
            ]);
        } catch (Throwable $exception) {
            return response()->json([
                'ok' => false,
                'caseId' => $caseId,
                'message' => 'ตรวจสอบฐานข้อมูลไม่สำเร็จ: ' . $exception->getMessage(),
            ], 500);
        }
    }
}
