/**
 * perf005.js
 * PERF-005 / TS-PERF-02 — Spike Test Booking: เปิดขายบัตร 20 → 400 → 20 VU แล้วจองพร้อมกันคนละ 4 ที่นั่ง
 * อ้างอิง: 2569-12-22_PTC_V1_15_0.xlsx (V1.15.0)
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow (V1.15.0):
 *   1) เริ่ม 20 VU นาน 1 นาที แล้วเพิ่มเป็น 400 VU ใน 30 วินาที
 *   2) เมื่อครบ 400 VU (นาทีที่ 1:30) ทุกคนจองพร้อมกันใน 2 โซน (โซนละ 200 VU; จองไม่ผ่านจองใหม่)
 *   3) 30% (120 VU, (__VU - 1) % 10 < 3): POST /bookings/{id}/cancel → โหลด seat-status → จองใหม่รอบ 2 (เก็บจริง)
 *      70% (280 VU): จองครั้งเดียว
 *   4) 100% ชำระเงินการจองรอบสุดท้ายผ่าน PayMock (4242 4242 4242 4242) → payment-return → CONFIRMED
 *   5) หลังจองสำเร็จ วนดู GET /concerts → GET seat-status ต่อ แล้วลดเหลือ 20 VU
 *   6) Browser Probe (5 ตัว, ENABLE_BROWSER_PROBE=true): เปิดเฉพาะช่วงยอด 400 VU (นาทีที่ 1:30–3:50)
 *
 * Author : 67160300 มนพัทธ์
 * Updated : 22/12/2569
 */

import http from 'k6/http';
import exec from 'k6/execution';
import {
  ENABLE_BROWSER_PROBE,
  SUMMARY_STATS,
  acceptBookingConflicts,
  assertLoadProfile,
  assertSessionPool,
  assertZoneConfigured,
  assertZonePoolRequirements,
  getBookingSeatAllocation,
} from './config.js';
import { browseStep, executeBookingJourney } from './booking-journey.js';
import { probeSeatMapRender } from './browser-probe.js';

assertLoadProfile(400);
assertZoneConfigured();
assertZonePoolRequirements({ minZones: 2, minSeatsPerZone: 800, minTotalSeats: 1600 });
assertSessionPool(400);
acceptBookingConflicts(http);

const RANDOM_CONTENTION = __ENV.SPIKE_RANDOM_CONTENTION !== 'false';
const BOOK_START_OFFSET_MS = 90 * 1000; /* 1:30 เมื่อครบ 400 VU */
const RETRY_DEADLINE_OFFSET_MS = 215 * 1000; /* หยุด retry ก่อน ramp-down เพื่อปิดรอบชำระเงิน */

let hasAttemptedBooking = false;

function getSpikePhase(elapsedMs) {
  const elapsedSec = elapsedMs / 1000;
  if (elapsedSec < 60) return 'pre_spike';
  if (elapsedSec < 90) return 'ramp_up';
  if (elapsedSec < 230) return 'spike_400';
  if (elapsedSec < 240) return 'ramp_down';
  return 'recovery';
}

const scenarios = {
  booking_spike: {
    executor: 'ramping-vus',
    exec: 'bookingSpike',
    stages: [
      { duration: '1m', target: 20 },
      { duration: '30s', target: 400 },
      { duration: '2m20s', target: 400 },
      { duration: '10s', target: 20 },
      { duration: '2m', target: 20 },
    ],
    gracefulStop: '30s',
  },
};

const thresholds = {
  http_req_failed: ['rate<=0.01'],
  booking_success_rate: ['rate>=0.99'],
  'http_req_duration{step:seat_status}': ['p(95)<=2000'],
};

if (ENABLE_BROWSER_PROBE) {
  /* V1.6.0: เปิด Browser Probe เฉพาะเมื่อ VU ถึงสูงสุดแล้ว (นาทีที่ 1:30–3:50 @ 400 VU) */
  scenarios.browser_spike_400 = {
    executor: 'constant-vus',
    exec: 'browserProbe',
    vus: 5,
    startTime: '1m30s',
    duration: '2m20s',
    tags: { phase: 'spike_400' },
    options: { browser: { type: 'chromium' } },
  };
  thresholds.booking_initial_load_duration = ['p(95)<2000'];
  thresholds.seat_map_render_duration = ['p(95)<2000'];
  thresholds.all_zones_render_complete = ['rate==1'];
}

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios,
  thresholds,
};

export function bookingSpike() {
  const elapsedMs = exec.instance.currentTestRunDuration;
  const phase = getSpikePhase(elapsedMs);

  if (!hasAttemptedBooking && elapsedMs >= BOOK_START_OFFSET_MS) {
    hasAttemptedBooking = true;
    const { zoneId, seats } = getBookingSeatAllocation(
      __VU,
      4,
      [[1, 200], [201, 400]],
      RANDOM_CONTENTION,
      800,
    );
    const retryUntilMs = Date.now() + Math.max(0, RETRY_DEADLINE_OFFSET_MS - elapsedMs);
    executeBookingJourney({
      zoneId,
      seats,
      shouldCancelFirst: (__VU - 1) % 10 < 3, /* 30% ยกเลิกแล้วจองใหม่ (120/400 VU; โซนละ 60/200) */
      retryUntilMs,
      tags: { phase },
      thinkMin: 1,
      thinkMax: 1,
    });
    return;
  }

  browseStep({ phase }, 1, 1);
}

export async function browserProbe() {
  await probeSeatMapRender({ phase: 'spike_400' }, true, 'PERF-005_spike_400');
}
