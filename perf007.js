/**
 * perf007.js
 * PERF-007 / TS-PERF-01 — Spike Test: Hold ที่นั่งจำนวนมากพร้อมกันแบบฉับพลัน แล้วตรวจการคืนสถานะภายใน 1 นาที
 * อ้างอิง: 2569-12-22_PTC_V1_15_0.xlsx (V1.15.0)
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow (V1.15.0 — ไม่มี Browser Probe, ผู้จองไม่เกิน 200 ต่อโซน):
 *   0 → 1,000 VU ภายใน 10 วินาที จองคนละ 1 ที่นั่งที่ไม่ซ้ำกัน กระจายอย่างน้อย 5 โซน (โซนละไม่เกิน 200 VU)
 *   ด้วย POST /bookings อย่างเดียว (ไม่ชำระเงิน; ตั้ง HOLD_WITH_PAYMENT=true เพื่อคงล็อกเต็ม 10 นาที)
 *   → รอ 10 นาที → poll GET /concerts/{id}/seat-status ต่ออีก 2 นาที
 *
 * Author : 67160300 มนพัทธ์
 * Updated : 22/12/2569
 */

import http from 'k6/http';
import exec from 'k6/execution';
import { check, sleep } from 'k6';
import { Counter, Rate, Trend } from 'k6/metrics';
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

assertLoadProfile(1000);
assertZoneConfigured();
assertZonePoolRequirements({ minZones: 5, minSeatsPerZone: 200, minTotalSeats: 1040 });
assertSessionPool(1000);
acceptBookingConflicts(http);

/* V1.15.0: ค่าเริ่มต้นล็อกที่นั่งด้วย POST /bookings อย่างเดียว */
const HOLD_WITH_PAYMENT = __ENV.HOLD_WITH_PAYMENT === 'true';
const seatReleaseTime = new Trend('seat_release_time_ms', true);
const holdSpikeDuration = new Trend('hold_spike_duration_ms', true);
const seatReleaseSuccess = new Rate('seat_release_success');
const seatsHeldTotal = new Counter('seats_held_total');

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios: {
    seat_release_spike: {
      executor: 'ramping-vus',
      exec: 'seatReleaseSpike',
      startVUs: 0,
      stages: [
        { duration: '10s', target: 1000 },   /* Spike 0 → 1,000 VU ภายใน 10 วินาที */
        { duration: '12m50s', target: 1000 }, /* รอ Hold หมดเวลา 10 นาที + Poll ต่ออีก 2 นาที (รวม 13 นาที) */
      ],
      gracefulStop: '1m',
    },
  },
  thresholds: {
    seat_release_time_ms: ['max<=60000'],
    seat_release_success: ['rate==1'],
    http_req_failed: ['rate<=0.01'],
    'http_req_duration{step:seat_status}': ['p(95)<=2000'],
  },
};

export function seatReleaseSpike() {
  if (__ITER > 0) {
    sleep(60);
    return;
  }

  const { zoneId, seatLabel } = getZoneCappedSeatAssignment(__VU, 200);
  const requestedAt = Date.now();
  const booking = http.post(
    `${BASE_URL}/bookings`,
    JSON.stringify(buildBookingPayload([seatLabel], zoneId)),
    authenticatedJsonParams('POST_bookings', { step: 'booking' }),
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
    seatReleaseSuccess.add(false);
    return;
  }

  if (HOLD_WITH_PAYMENT) {
    const bookingId = booking.json()?.booking_id;
    const payInit = http.post(
      `${BASE_URL}/payments`,
      JSON.stringify({ booking_id: bookingId, method: 'credit', protection: [] }),
      authenticatedJsonParams('POST_payments', { step: 'payment_init' }),
    );
    check(payInit, {
      'payment initiated to hold full 10 minutes': (r) => r.status === 200,
    });
  }

  seatsHeldTotal.add(1);
  holdSpikeDuration.add(exec.instance.currentTestRunDuration);

  const expectedExpiry = requestedAt + SEAT_LOCK_MINUTES * 60 * 1000;
  const waitBeforePolling = Math.max(0, expectedExpiry - Date.now() - 10000);
  if (waitBeforePolling > 0) {
    sleep(waitBeforePolling / 1000);
  }

  const pollDeadline = expectedExpiry + 120000; /* Poll ต่ออีก 2 นาที หลัง Hold หมดเวลา */
  let released = false;

  while (Date.now() <= pollDeadline) {
    const response = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
      tags: { name: 'GET_seat_status_poll', step: 'seat_status' },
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
        seatReleaseTime.add(Math.max(0, Date.now() - expectedExpiry));
        released = true;
        break;
      }
    }

    sleep(5);
  }

  seatReleaseSuccess.add(released);
  check(released, { 'seat is available within 60 seconds of hold expiry': (v) => v });
}
