/**
 * perf005.js
 * PERF-005 / TS-PERF-02 — Spike Test Booking Journey: เปิดขายบัตร ผู้ใช้เพิ่มจาก 20 เป็น 400 (20 → 400 → 20 VU)
 * อ้างอิง: Performance_Test_Case_Specification_V1.5.0.xlsx
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow: 400 USER sessions แบ่ง 2 Hot Zones (VU 1–200 โซน 1, VU 201–400 โซน 2)
 *       ทุก VU ทำ Booking Journey เต็ม (4 ที่นั่ง + บัตรเครดิต PayMock 4242 4242 4242 4242) ทันทีหลังเข้าระบบ
 *       แล้ววนดู GET /concerts → seat-status ต่อ + Browser Probe 3 ช่วง (ข้อมูลอ้างอิง)
 *
 * Author : 67160300 มนพัทธ์
 * Updated : 18/12/2569
 */

import http from 'k6/http';
import exec from 'k6/execution';
import {
  ENABLE_BROWSER_PROBE,
  SUMMARY_STATS,
  acceptBookingConflicts,
  assertLoadProfile,
  assertSeatPool,
  assertSessionPool,
  assertZoneConfigured,
  getBookingSeatAllocation,
} from './config.js';
import { browseStep, executeBookingJourney } from './booking-journey.js';
import { probeSeatMapRender } from './browser-probe.js';

assertLoadProfile(400);
assertZoneConfigured();
assertSeatPool(1600, 2);
assertSessionPool(400);
acceptBookingConflicts(http);

const RANDOM_CONTENTION = __ENV.SPIKE_RANDOM_CONTENTION !== 'false';
const RUN_STARTED_AT = Date.now();
let hasAttemptedBooking = false;

function getSpikePhase() {
  const elapsedSec = (Date.now() - RUN_STARTED_AT) / 1000;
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
  },
};

if (ENABLE_BROWSER_PROBE) {
  scenarios.browser_pre_spike = {
    executor: 'constant-vus',
    exec: 'browserProbe',
    vus: 5,
    startTime: '0s',
    duration: '1m',
    tags: { phase: 'pre_spike' },
    options: { browser: { type: 'chromium' } },
  };
  scenarios.browser_spike_400 = {
    executor: 'constant-vus',
    exec: 'browserProbe',
    vus: 5,
    startTime: '1m30s',
    duration: '2m20s',
    tags: { phase: 'spike_400' },
    options: { browser: { type: 'chromium' } },
  };
  scenarios.browser_recovery = {
    executor: 'constant-vus',
    exec: 'browserProbe',
    vus: 5,
    startTime: '4m',
    duration: '2m',
    tags: { phase: 'recovery' },
    options: { browser: { type: 'chromium' } },
  };
}

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios,
  thresholds: {
    http_req_failed: ['rate<=0.01'],
    'http_req_duration{phase:recovery}': ['p(95)<=2000'],
  },
};

export function bookingSpike() {
  const phase = getSpikePhase();

  if (!hasAttemptedBooking) {
    hasAttemptedBooking = true;
    const { zoneId, seats } = getBookingSeatAllocation(
      __VU,
      4,
      [[1, 200], [201, 400]],
      RANDOM_CONTENTION,
    );
    executeBookingJourney({
      zoneId,
      seats,
      tags: { phase },
      thinkMin: 1,
      thinkMax: 1,
    });
    return;
  }

  browseStep({ phase }, 1, 1);
}

export async function browserProbe() {
  const phase = exec.scenario.name.replace('browser_', '');
  await probeSeatMapRender({ phase }, false, `PERF-005_${phase}`);
}
