/**
 * perf003.js
 * PERF-003 / TS-PERF-02 — Endurance / Soak Test Booking Journey ผู้ใช้พร้อมกัน 200 คน ต่อเนื่อง 30 นาที
 * อ้างอิง: Performance_Test_Case_Specification_V1.5.0.xlsx
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow: ทุก VU ทำ Booking Journey เต็ม (4 ที่นั่งในโซนเดียว + บัตรเครดิต PayMock 4242 4242 4242 4242) 1 ครั้ง
 *       ณ เวลาสุ่มในช่วงวัดผล (นาทีที่ 3–25) ก่อนและหลังทำ journey ครบ VU วนดู GET /concerts → seat-status ต่อ
 * เปิด Browser Probe ด้วย: ENABLE_BROWSER_PROBE=true
 *
 * Author : 67160300 มนพัทธ์
 * Updated : 18/12/2569
 */

import http from 'k6/http';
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

assertLoadProfile(200);
assertZoneConfigured();
assertSeatPool(800, 1);
assertSessionPool(200);
acceptBookingConflicts(http);

const RUN_STARTED_AT = Date.now();
let hasBooked = false;
let bookingTriggerAtMs = null;

function currentMinuteTag() {
  const minuteNum = Math.floor((Date.now() - RUN_STARTED_AT) / 60000) + 1;
  return `min_${String(minuteNum).padStart(2, '0')}`;
}

const scenarios = {
  booking_endurance: {
    executor: 'ramping-vus',
    exec: 'bookingEndurance',
    stages: [
      { duration: '3m', target: 200 },   /* Ramp-up 3 นาที */
      { duration: '27m', target: 200 },  /* Soak 27 นาที (รวม 30 นาที) */
      { duration: '1m', target: 0 },     /* Ramp-down 1 นาที */
    ],
  },
};

const thresholds = {
  http_req_failed: ['rate<=0.01'],
  booking_success_rate: ['rate>=0.99'],
  'http_req_duration{step:concerts}': ['p(95)<=2000'],
  'http_req_duration{step:seat_status}': ['p(95)<=2000'],
  'http_req_duration{step:booking}': ['p(95)<=2000'],
  'http_req_duration{step:payment_init}': ['p(95)<=2000'],
  'http_req_duration{step:paymock_checkout}': ['p(95)<=2000'],
  'http_req_duration{step:paymock_submit}': ['p(95)<=2000'],
  'http_req_duration{step:payment_return}': ['p(95)<=2000'],
  'http_req_duration{step:booking_status}': ['p(95)<=2000'],
};

if (ENABLE_BROWSER_PROBE) {
  scenarios.browser_probe = {
    executor: 'constant-vus',
    exec: 'browserProbe',
    vus: 5,
    startTime: '3m',
    duration: '27m',
    options: { browser: { type: 'chromium' } },
  };
  thresholds.seat_map_render_duration = ['p(95)<=2000'];
}

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios,
  thresholds,
};

export function bookingEndurance() {
  if (bookingTriggerAtMs === null) {
    /* กระจายการจองตลอดนาทีที่ 3 ถึง 25 (เหลือ 5 นาทีท้ายให้เสร็จและไม่มีที่นั่งค้าง HELD) */
    bookingTriggerAtMs = RUN_STARTED_AT + (180 + Math.random() * 1320) * 1000;
  }

  const minute = currentMinuteTag();
  const phase = (Date.now() - RUN_STARTED_AT) >= 180000 ? 'measurement_window' : 'ramp_up';

  if (!hasBooked && Date.now() >= bookingTriggerAtMs) {
    hasBooked = true;
    const { zoneId, seats } = getBookingSeatAllocation(__VU, 4);
    executeBookingJourney({
      zoneId,
      seats,
      tags: { phase, minute },
      thinkMin: 1,
      thinkMax: 3,
    });
    return;
  }

  browseStep({ phase, minute }, 1, 3);
}

export async function browserProbe() {
  await probeSeatMapRender({ phase: 'measurement_window', minute: currentMinuteTag() }, true, 'PERF-003');
}
