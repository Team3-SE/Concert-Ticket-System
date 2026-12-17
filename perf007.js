/**
 * perf007.js
 * PERF-007 / TS-PERF-02 — Stress Test: Hold ที่นั่งหลายพันที่นั่ง แล้วตรวจการคืนสถานะภายใน 1 นาที
 * เพิ่มจำนวนที่นั่งที่ Hold เป็นขั้น: 500 → 1,000 → 2,000 → 3,000
 * ตามเอกสาร Performance_Test_Case_Specification_V1_0_0_renumbered.xlsx
 * เป้าหมาย: http://10.80.7.17:9171/
 *
 * Author : 67160300 มนพัทธ์
 * Created : 17/12/2569
 * Updated : 17/12/2569 67160300 มนพัทธ์
 */

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';
import {
  BASE_URL,
  CONCERT_ID,
  SEAT_LOCK_MINUTES,
  SUMMARY_STATS,
  ZONE_ID,
  acceptBookingConflicts,
  assertLoadProfile,
  assertSeatPool,
  assertSessionPool,
  assertZoneConfigured,
  authenticatedJsonParams,
  buildBookingPayload,
  getTargetSeat,
} from './config.js';

/* --- Start: การยืนยันเงื่อนไขก่อนทดสอบ --- */
/* PERF-007 ใช้ VU สูงสุด 3,000 คน ต้องตั้ง K6_ALLOW_HIGH_LOAD=true */
assertLoadProfile(3000);
assertZoneConfigured();
assertSeatPool(3000);
assertSessionPool(3000);
acceptBookingConflicts(http);
/* --- End: การยืนยันเงื่อนไขก่อนทดสอบ --- */

const seatReleaseTime = new Trend('seat_release_time_ms', true);
const seatReleaseSuccess = new Rate('seat_release_success');

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios: {
    seat_release_stress: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '1m', target: 500 },   /* ระดับ 1 — Hold ที่นั่ง 1 นาที */
        { duration: '1m', target: 1000 },  /* ระดับ 2 — Hold ที่นั่ง 1 นาที */
        { duration: '1m', target: 2000 },  /* ระดับ 3 — Hold ที่นั่ง 1 นาที */
        { duration: '1m', target: 3000 },  /* ระดับ 4 — Hold ที่นั่ง 1 นาที */
        { duration: '10m', target: 3000 }, /* รอ Hold หมดเวลา 10 นาที */
        { duration: '2m', target: 3000 },  /* Poll ตรวจสอบการคืนสถานะ 2 นาที */
      ],
      gracefulStop: '2m',
    },
  },
  thresholds: {
    seat_release_time_ms: ['max<=60000'],   /* คืนสถานะภายใน 60 วินาทีในทุกระดับ */
    seat_release_success: ['rate==1'],
    http_req_failed: ['rate<=0.01'],
  },
};

/* ========================================================================
   Default function — จองที่นั่ง → รอ Hold หมดเวลา → Poll ตรวจสอบการคืนสถานะ
   ======================================================================== */
export default function () {
  /* --- Start: iteration แรกเท่านั้นที่ทำการจอง --- */
  if (__ITER > 0) {
    sleep(60);
    return;
  }
  /* --- End: เงื่อนไข iteration --- */

  /* --- Start: จองที่นั่ง 1 ที่นั่งต่อผู้ใช้ --- */
  const seatLabel = getTargetSeat(__VU - 1);
  const requestedAt = Date.now();
  const booking = http.post(
    `${BASE_URL}/bookings`,
    JSON.stringify(buildBookingPayload([seatLabel])),
    authenticatedJsonParams('POST_bookings'),
  );

  const bookingCreated = check(booking, {
    'booking created with HTTP 201': (response) => response.status === 201,
  });

  if (!bookingCreated) {
    seatReleaseSuccess.add(false);
    return;
  }
  /* --- End: จองที่นั่ง --- */

  /* --- Start: คำนวณเวลาหมด Hold และรอก่อนเริ่ม poll --- */
  const expectedExpiry = requestedAt + SEAT_LOCK_MINUTES * 60 * 1000;
  const waitBeforePolling = Math.max(0, expectedExpiry - Date.now() - 10000);
  if (waitBeforePolling > 0) {
    sleep(waitBeforePolling / 1000);
  }
  /* --- End: คำนวณเวลาหมด Hold --- */

  /* --- Start: Poll ตรวจสอบว่าที่นั่งกลับเป็นว่างภายใน 60 วินาทีหลังหมดเวลา --- */
  const pollDeadline = expectedExpiry + 120000; /* Poll ต่ออีก 2 นาที หลัง Hold หมดเวลา */
  let released = false;

  while (Date.now() <= pollDeadline) {
    const response = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
      tags: { name: 'GET_seat_status_poll' },
    });
    check(response, { 'seat status poll returns 200': (result) => result.status === 200 });

    if (response.status === 200) {
      const data = response.json();
      const zone = Array.isArray(data.zones)
        ? data.zones.find((item) => Number(item.zone_id) === ZONE_ID)
        : null;

      if (
        zone &&
        Array.isArray(zone.occupied) &&
        Array.isArray(zone.pending) &&
        !zone.occupied.includes(seatLabel) &&
        !zone.pending.includes(seatLabel)
      ) {
        seatReleaseTime.add(Math.max(0, Date.now() - expectedExpiry));
        released = true;
        break;
      }
    }

    sleep(5); /* Poll ทุก 5 วินาที */
  }
  /* --- End: Poll ตรวจสอบการคืนสถานะ --- */

  seatReleaseSuccess.add(released);
  check(released, { 'seat is available within 60 seconds of hold expiry': (value) => value });
}
