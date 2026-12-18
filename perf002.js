/**
 * perf002.js
 * PERF-002 / TS-PERF-01 — Stress Test: Hold ที่นั่งหลายพันที่นั่ง แล้วตรวจการคืนสถานะภายใน 1 นาที
 * อ้างอิง: Performance_Test_Case_Specification_V1.5.0.xlsx
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow: เพิ่มจำนวนที่นั่งที่ Hold เป็นขั้น 500 → 1,000 → 2,000 → 3,000 (รองรับหลายโซนผ่าน ZONE_POOLS)
 *       + เรียก POST /payments (method: "credit") เพื่อล็อกเต็ม 10 นาที แล้ว poll ตรวจการคืนสถานะ
 * เปิด Browser Probe ด้วย: ENABLE_BROWSER_PROBE=true
 *
 * Author : 67160300 มนพัทธ์
 * Updated : 18/12/2569
 */

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';
import {
  BASE_URL,
  CONCERT_ID,
  ENABLE_BROWSER_PROBE,
  SEAT_LOCK_MINUTES,
  SUMMARY_STATS,
  acceptBookingConflicts,
  assertLoadProfile,
  assertSeatPool,
  assertSessionPool,
  assertZoneConfigured,
  authenticatedJsonParams,
  buildBookingPayload,
  getTargetSeatAssignment,
} from './config.js';
import { probeSeatReleaseScreen } from './browser-probe.js';

assertLoadProfile(3000);
assertZoneConfigured();
assertSeatPool(3000);
assertSessionPool(3000);
acceptBookingConflicts(http);

const HOLD_WITH_PAYMENT = __ENV.HOLD_WITH_PAYMENT !== 'false';
const seatReleaseTime = new Trend('seat_release_time_ms', true);
const seatReleaseSuccess = new Rate('seat_release_success');

function holdStepForVu(vuNumber) {
  if (vuNumber <= 500) return '500';
  if (vuNumber <= 1000) return '1000';
  if (vuNumber <= 2000) return '2000';
  return '3000';
}

const scenarios = {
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
};

if (ENABLE_BROWSER_PROBE) {
  scenarios.browser_probe = {
    executor: 'constant-vus',
    exec: 'browserProbe',
    vus: 5,
    startTime: '14m',
    duration: '2m',
    options: { browser: { type: 'chromium' } },
  };
}

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios,
  thresholds: {
    seat_release_time_ms: ['max<=60000'],
    seat_release_success: ['rate==1'],
    http_req_failed: ['rate<=0.01'],
  },
};

export function seatReleaseStress() {
  if (__ITER > 0) {
    sleep(60);
    return;
  }

  const holdStep = holdStepForVu(__VU);
  const { zoneId, seatLabel } = getTargetSeatAssignment(__VU - 1);
  const requestedAt = Date.now();
  const booking = http.post(
    `${BASE_URL}/bookings`,
    JSON.stringify(buildBookingPayload([seatLabel], zoneId)),
    authenticatedJsonParams('POST_bookings', { hold_step: holdStep }),
  );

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
      authenticatedJsonParams('POST_payments', { hold_step: holdStep }),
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
      tags: { name: 'GET_seat_status_poll', hold_step: holdStep },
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

export async function browserProbe() {
  await probeSeatReleaseScreen({ phase: 'seat_release_poll' });
}
