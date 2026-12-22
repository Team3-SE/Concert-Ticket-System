/**
 * perf004.js
 * PERF-004 / TS-PERF-02 — Load Test Booking Journey ผู้ใช้พร้อมกัน 200 คน
 * อ้างอิง: Performance_Test_Case_Specification_V1.5.0.xlsx
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow: GET /concerts → GET /concerts/{id}/seat-status → POST /bookings (4 ที่นั่งในโซนเดียว)
 *       → POST /payments (credit) → PayMock GET /checkout/{id} → POST /payments/{id} (4242 4242 4242 4242)
 *       → GET /bookings/{id}/payment-return → GET /bookings/{id}/status (CONFIRMED)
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

const scenarios = {
  booking_load: {
    executor: 'ramping-vus',
    exec: 'bookingLoad',
    stages: [
      { duration: '2m', target: 200 },   /* Ramp-up 2 นาที */
      { duration: '10m', target: 200 },  /* Measurement Window 10 นาที */
      { duration: '30s', target: 0 },    /* Ramp-down 30 วินาที */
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
    startTime: '2m',
    duration: '10m',
    options: { browser: { type: 'chromium' } },
  };
  thresholds.seat_map_render_duration = ['p(95)<=2000'];
}

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios,
  thresholds,
};

export function bookingLoad() {
  if (bookingTriggerAtMs === null) {
    /* กระจายเวลาจองในช่วง Measurement Window (นาทีที่ 2 ถึง 9.5 เพื่อให้ชำระเสร็จก่อนจบ) */
    bookingTriggerAtMs = RUN_STARTED_AT + (120 + Math.random() * 450) * 1000;
  }

  if (!hasBooked && Date.now() >= bookingTriggerAtMs) {
    hasBooked = true;
    const { zoneId, seats } = getBookingSeatAllocation(__VU, 4);
    executeBookingJourney({
      zoneId,
      seats,
      tags: { phase: 'measurement_window' },
      thinkMin: 1,
      thinkMax: 3,
    });
    return;
  }

  const phase = (Date.now() - RUN_STARTED_AT) >= 120000 ? 'measurement_window' : 'ramp_up';
  browseStep({ phase }, 1, 3);
}

export async function browserProbe() {
  await probeSeatMapRender({ phase: 'measurement_window' }, true, 'PERF-004');
}
