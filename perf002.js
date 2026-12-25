/**
 * perf002.js
 * PERF-002 / TS-PERF-01 — Stress Test: Hold ที่นั่งหลายพันที่นั่ง แล้วตรวจการคืนสถานะภายใน 1 นาที
 * อ้างอิง: 2569-12-25_PTC_V1_19_0.xlsx (V1.19.0)
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow (V1.15.0 — ไม่มี Browser Probe, ผู้จองไม่เกิน 200 ต่อโซน):
 *   เพิ่มจำนวนที่นั่งที่ Hold เป็นขั้น 500 → 1,000 → 2,000 → 3,000 กระจายอย่างน้อย 15 โซน
 *   ด้วย POST /bookings อย่างเดียว (ไม่ชำระเงิน; ตั้ง HOLD_WITH_PAYMENT=true เพื่อคงล็อกเต็ม 10 นาที)
 *   รอ Hold หมดเวลา 10 นาที → poll GET /concerts/{id}/seat-status ต่ออีก 2 นาที
 *
 * Author : 67160300 มนพัทธ์
 * Updated : 22/12/2569
 */

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';
import {
  BASE_URL,
  CONCERT_ID,
  SEAT_LOCK_MINUTES,
  SUMMARY_STATS,
  acceptBookingConflicts,
  assertLoadProfile,
  assertSessionPool,
  assertZoneConfigured,
  assertZonePoolRequirements,
  authenticatedJsonParams,
  buildBookingPayload,
  getZoneCappedSeatAssignment,
} from './config.js';

assertLoadProfile(3000);
assertZoneConfigured();
assertZonePoolRequirements({ minZones: 15, minSeatsPerZone: 200, minTotalSeats: 3000 });
assertSessionPool(3000);
acceptBookingConflicts(http);

/* V1.15.0: ค่าเริ่มต้นล็อกที่นั่งด้วย POST /bookings อย่างเดียว */
const HOLD_WITH_PAYMENT = __ENV.HOLD_WITH_PAYMENT === 'true';
const seatReleaseTime = new Trend('seat_release_time_ms', true);
const seatReleaseSuccess = new Rate('seat_release_success');

function holdStepForVu(vuNumber) {
  if (vuNumber <= 500) return '500';
  if (vuNumber <= 1000) return '1000';
  if (vuNumber <= 2000) return '2000';
  return '3000';
}

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios: {
    seat_release_stress: {
      executor: 'ramping-vus',
      exec: 'seatReleaseStress',
      startVUs: 0,
      stages: [
        { duration: '1m', target: 500 },
        { duration: '1m', target: 1000 },
        { duration: '1m', target: 2000 },
        { duration: '1m', target: 3000 },
        { duration: '10m', target: 3000 },
        { duration: '2m', target: 3000 },
      ],
      gracefulStop: '2m',
    },
  },
  thresholds: {
    seat_release_time_ms: ['max<=60000'],
    seat_release_success: ['rate==1'],
    http_req_failed: ['rate<=0.01'],
    'http_req_duration{step:seat_status}': ['p(95)<=2000'],
  },
};

export function seatReleaseStress() {
  if (__ITER > 0) {
    sleep(60);
    return;
  }

  const holdStep = holdStepForVu(__VU);
  const { zoneId, seatLabel } = getZoneCappedSeatAssignment(__VU, 200);
  const requestedAt = Date.now();
  const booking = http.post(
    `${BASE_URL}/bookings`,
    JSON.stringify(buildBookingPayload([seatLabel], zoneId)),
    authenticatedJsonParams('POST_bookings', { step: 'booking', hold_step: holdStep }),
  );

  if (booking.status === 409) {
    /* HTTP 409 ไม่นับเป็น Error ตามสเปค; ที่นั่งนี้ไม่ได้ Hold จึงไม่วัด release time */
    check(booking, { 'booking conflict handled (409)': (r) => r.status === 409 });
    return;
  }

  const bookingCreated = check(booking, {
    'booking created with HTTP 201': (r) => r.status === 201,
  });

  if (!bookingCreated) {
    seatReleaseSuccess.add(false, { hold_step: holdStep });
    return;
  }

  if (HOLD_WITH_PAYMENT) {
    const bookingId = booking.json()?.booking_id;
    const payInit = http.post(
      `${BASE_URL}/payments`,
      JSON.stringify({ booking_id: bookingId, method: 'credit', protection: [] }),
      authenticatedJsonParams('POST_payments', { step: 'payment_init', hold_step: holdStep }),
    );
    check(payInit, {
      'payment initiated to hold full 10 minutes': (r) => r.status === 200,
    });
  }

  const expectedExpiry = requestedAt + SEAT_LOCK_MINUTES * 60 * 1000;
  const waitBeforePolling = Math.max(0, expectedExpiry - Date.now() - 10000);
  if (waitBeforePolling > 0) {
    sleep(waitBeforePolling / 1000);
  }

  const pollDeadline = expectedExpiry + 120000;
  let released = false;

  while (Date.now() <= pollDeadline) {
    const response = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
      tags: { name: 'GET_seat_status_poll', step: 'seat_status', hold_step: holdStep },
    });
    check(response, { 'seat status poll returns 200': (r) => r.status === 200 });

    if (response.status === 200) {
      const data = response.json();
      const zone = Array.isArray(data.zones)
        ? data.zones.find((item) => Number(item.zone_id) === zoneId)
        : null;

      if (
        zone &&
        Array.isArray(zone.occupied) &&
        Array.isArray(zone.pending) &&
        !zone.occupied.includes(seatLabel) &&
        !zone.pending.includes(seatLabel)
      ) {
        seatReleaseTime.add(Math.max(0, Date.now() - expectedExpiry), { hold_step: holdStep });
        released = true;
        break;
      }
    }

    sleep(5);
  }

  seatReleaseSuccess.add(released, { hold_step: holdStep });
  check(released, { 'seat is available within 60 seconds of hold expiry': (v) => v });
}
