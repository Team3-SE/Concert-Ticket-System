/**
 * perf006.js
 * PERF-006 / TS-PERF-02 — Stress Test Booking: เพิ่มโหลดเป็นขั้น 200 → 1,000 VU (5 โซน โซนละไม่เกิน 200 VU)
 * อ้างอิง: 2569-12-22_PTC_V1_15_0.xlsx (V1.15.0)
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow (V1.15.0):
 *   1) เพิ่มโหลดเป็นขั้น 200 → 400 → 600 → 800 → 1,000 VU (5 ขั้น ขั้นละ 3 นาที: ramp 1m + hold 2m)
 *      ระหว่างนั้นวนดู GET /concerts → GET seat-status
 *   2) เมื่อครบ VU สูงสุด (ค่าเริ่มต้น 1,000 VU นาทีที่ 13) ทุกคนจองพร้อมกันคนละ 4 ที่นั่งในโซนของตน
 *      (5 โซน: VU 1–200 โซน 1, 201–400 โซน 2, 401–600 โซน 3, 601–800 โซน 4, 801–1,000 โซน 5; จองไม่ผ่านจองใหม่)
 *   3) 30% (300 VU, (__VU - 1) % 10 < 3): POST /bookings/{id}/cancel → โหลด seat-status → จองใหม่รอบ 2 (เก็บจริง)
 *      70% (700 VU): จองครั้งเดียว
 *   4) 100% ชำระเงินการจองรอบสุดท้ายผ่าน PayMock (4242 4242 4242 4242) → payment-return → CONFIRMED
 *   5) หลังจองสำเร็จ ไปดูหน้าอื่นต่อ (หน้าแรก, รายการคอนเสิร์ต, รายละเอียดคอนเสิร์ต, seat-status, โปรไฟล์, ตั๋ว, ประวัติ)
 *   6) Browser Probe (5 ตัว, ENABLE_BROWSER_PROBE=true): เปิดเฉพาะเมื่อถึงขั้น VU สูงสุด (นาทีที่ 13–15 @ 1,000 VU)
 *      ถ้าระบบไปไม่ถึง 1,000 VU สามารถตั้ง STRESS_MAX_VU=200|400|600|800 เพื่อรันซ้ำที่ขั้นสูงสุดที่ทำได้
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
import { browseOtherPages, browseStep, executeBookingJourney } from './booking-journey.js';
import { probeSeatMapRender } from './browser-probe.js';

const ALL_STEPS = [
  { label: '200', target: 200, probeStart: '1m' },
  { label: '400', target: 400, probeStart: '4m' },
  { label: '600', target: 600, probeStart: '7m' },
  { label: '800', target: 800, probeStart: '10m' },
  { label: '1000', target: 1000, probeStart: '13m' },
];

const REQUESTED_MAX_VU = __ENV.STRESS_MAX_VU ? Number(__ENV.STRESS_MAX_VU) : 1000;
const ACTIVE_STEPS = ALL_STEPS.filter((step) => step.target <= REQUESTED_MAX_VU);
if (ACTIVE_STEPS.length === 0) {
  throw new Error('STRESS_MAX_VU must be one of 200, 400, 600, 800, 1000.');
}

const PEAK_STEP = ACTIVE_STEPS[ACTIVE_STEPS.length - 1];
const MAX_VU = PEAK_STEP.target;
const ZONE_RANGES = ACTIVE_STEPS.map((_, idx) => [idx * 200 + 1, (idx + 1) * 200]);

assertLoadProfile(MAX_VU);
assertZoneConfigured();
assertZonePoolRequirements({
  minZones: ACTIVE_STEPS.length,
  minSeatsPerZone: 800,
  minTotalSeats: MAX_VU * 4,
});
assertSessionPool(MAX_VU);
acceptBookingConflicts(http);

const BOOK_START_OFFSET_MS = ((ACTIVE_STEPS.length - 1) * 180 + 60) * 1000;
const TOTAL_DURATION_MS = ACTIVE_STEPS.length * 180 * 1000;
const RETRY_DEADLINE_OFFSET_MS = TOTAL_DURATION_MS - 30 * 1000;

let hasBooked = false;

function getLoadStepTag(elapsedMs) {
  const elapsedSec = elapsedMs / 1000;
  const idx = Math.min(ACTIVE_STEPS.length - 1, Math.floor(elapsedSec / 180));
  const inSteady = (elapsedSec % 180) >= 60;
  return { load_step: ACTIVE_STEPS[idx].label, window: inSteady ? 'steady' : 'ramp' };
}

const scenarios = {
  booking_stress: {
    executor: 'ramping-vus',
    exec: 'bookingStress',
    stages: ACTIVE_STEPS.flatMap((step) => [
      { duration: '1m', target: step.target },
      { duration: '2m', target: step.target },
    ]),
    gracefulStop: '30s',
  },
};

const thresholds = {
  http_req_failed: ['rate<=0.01'],
  booking_success_rate: ['rate>=0.99'],
  'http_req_duration{step:seat_status}': ['p(95)<=2000'],
};

if (ENABLE_BROWSER_PROBE) {
  /* V1.6.0: เปิด Browser Probe เฉพาะเมื่อถึงขั้น VU สูงสุดเท่านั้น */
  scenarios.browser_peak = {
    executor: 'constant-vus',
    exec: 'browserProbe',
    vus: 5,
    startTime: PEAK_STEP.probeStart,
    duration: '2m',
    tags: { load_step: PEAK_STEP.label },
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

export function bookingStress() {
  const elapsedMs = exec.instance.currentTestRunDuration;
  const stepTags = getLoadStepTag(elapsedMs);

  if (!hasBooked && elapsedMs >= BOOK_START_OFFSET_MS) {
    hasBooked = true;
    const { zoneId, seats } = getBookingSeatAllocation(
      __VU,
      4,
      ZONE_RANGES,
      false,
      800,
    );
    const retryUntilMs = Date.now() + Math.max(0, RETRY_DEADLINE_OFFSET_MS - elapsedMs);
    executeBookingJourney({
      zoneId,
      seats,
      shouldCancelFirst: (__VU - 1) % 10 < 3, /* 30% ยกเลิกแล้วจองใหม่ (300/1,000 VU; โซนละ 60/200) */
      retryUntilMs,
      tags: stepTags,
      thinkMin: 1,
      thinkMax: 3,
    });
    return;
  }

  if (hasBooked) {
    browseOtherPages({ ...stepTags, phase: 'post_booking' }, 1, 3);
    return;
  }

  browseStep(stepTags, 1, 3);
}

export async function browserProbe() {
  await probeSeatMapRender({ load_step: PEAK_STEP.label }, true, `PERF-006_step${PEAK_STEP.label}`);
}
