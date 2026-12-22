/**
 * perf006.js
 * PERF-006 / TS-PERF-02 — Stress Test Booking Journey: เพิ่มโหลดเป็นขั้น 200 → 1,000 VU
 * อ้างอิง: Performance_Test_Case_Specification_V1.5.0.xlsx
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow: 1,000 USER sessions แบ่ง 3 โซน (VU 1–200 โซน 1, VU 201–400 โซน 2, VU 401–1,000 โซน 3)
 *       ทุก VU ทำ Booking Journey เต็ม (4 ที่นั่ง + บัตรเครดิต PayMock 4242 4242 4242 4242) 1 ครั้ง แล้ววนดูคอนเสิร์ต/ผังต่อ
 *       แท็ก load_step และ step ทุกคำขอเพื่อหา Breaking Point และระบุคอขวด + Browser Probe 2 นาทีท้ายแต่ละขั้น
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

assertLoadProfile(1000);
assertZoneConfigured();
assertSeatPool(4000, 3);
assertSessionPool(1000);
acceptBookingConflicts(http);

const RUN_STARTED_AT = Date.now();
const STEPS = [
  { label: '200', target: 200, probeStart: '1m' },
  { label: '400', target: 400, probeStart: '4m' },
  { label: '600', target: 600, probeStart: '7m' },
  { label: '800', target: 800, probeStart: '10m' },
  { label: '1000', target: 1000, probeStart: '13m' },
];

let hasBooked = false;
let bookingTriggerAtMs = null;

function getLoadStepTag() {
  const elapsedSec = (Date.now() - RUN_STARTED_AT) / 1000;
  const idx = Math.min(STEPS.length - 1, Math.floor(elapsedSec / 180));
  const inSteady = (elapsedSec % 180) >= 60;
  return { load_step: STEPS[idx].label, window: inSteady ? 'steady' : 'ramp' };
}

const scenarios = {
  booking_stress: {
    executor: 'ramping-vus',
    exec: 'bookingStress',
    stages: STEPS.flatMap((step) => [
      { duration: '1m', target: step.target },
      { duration: '2m', target: step.target },
    ]),
  },
};

if (ENABLE_BROWSER_PROBE) {
  for (const step of STEPS) {
    scenarios[`browser_step_${step.label}`] = {
      executor: 'constant-vus',
      exec: 'browserProbe',
      vus: 5,
      startTime: step.probeStart,
      duration: '2m',
      tags: { load_step: step.label },
      options: { browser: { type: 'chromium' } },
    };
  }
}

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios,
  thresholds: {
    http_req_failed: ['rate<=0.01'],
    booking_success_rate: ['rate>=0.99'],
    'http_req_duration{load_step:200,window:steady}': ['p(95)<=2000'],
  },
};

export function bookingStress() {
  if (bookingTriggerAtMs === null) {
    /* รอสุ่ม 0-45 วินาทีหลัง VU เข้าระบบ เพื่อให้ทำ journey ภายในขั้นโหลดที่เข้ามา */
    bookingTriggerAtMs = Date.now() + Math.random() * 45000;
  }

  const stepTags = getLoadStepTag();

  if (!hasBooked && Date.now() >= bookingTriggerAtMs) {
    hasBooked = true;
    const { zoneId, seats } = getBookingSeatAllocation(
      __VU,
      4,
      [[1, 200], [201, 400], [401, 1000]],
      false,
    );
    executeBookingJourney({
      zoneId,
      seats,
      tags: stepTags,
      thinkMin: 1,
      thinkMax: 3,
    });
    return;
  }

  browseStep(stepTags, 1, 3);
}

export async function browserProbe() {
  const loadStep = exec.scenario.name.replace('browser_step_', '');
  await probeSeatMapRender({ load_step: loadStep }, false, `PERF-006_step${loadStep}`);
}
