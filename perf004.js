/**
 * perf004.js
 * PERF-004 / TS-PERF-02 — Load Test Booking: ครบ 200 คนแล้วจองพร้อมกันคนละ 4 ที่นั่ง
 * อ้างอิง: 2569-12-22_PTC_V1_15_0.xlsx (V1.15.0)
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow (V1.15.0):
 *   1) Ramp-up 2 นาที ถึง 200 VU ระหว่างนั้นวนดู GET /concerts → GET seat-status
 *   2) เมื่อครบ 200 VU ทุกคนเริ่มจองพร้อมกัน (4 ที่นั่งในโซนเดียว; จองไม่ผ่านโหลด seat-status แล้วจองใหม่)
 *   3) 30% (60 VU, (__VU - 1) % 10 < 3): POST /bookings/{id}/cancel → โหลด seat-status → จองใหม่รอบ 2 (เก็บจริง)
 *      70% (140 VU): จองครั้งเดียว
 *   4) 100% ชำระเงินการจองรอบสุดท้ายผ่าน PayMock (4242 4242 4242 4242) → payment-return → CONFIRMED
 *   5) หลังจองสำเร็จ ไปดูหน้าอื่นต่อ (หน้าแรก, รายการคอนเสิร์ต, รายละเอียดคอนเสิร์ต, seat-status, โปรไฟล์, ตั๋ว, ประวัติ)
 *   6) Browser Probe (5 ตัว, ENABLE_BROWSER_PROBE=true): เปิดเฉพาะเมื่อครบ 200 VU (นาทีที่ 2–12)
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

assertLoadProfile(200);
assertZoneConfigured();
assertZonePoolRequirements({ minZones: 1, minSeatsPerZone: 800, minTotalSeats: 1040 });
assertSessionPool(200);
acceptBookingConflicts(http);

const BOOK_START_OFFSET_MS = 2 * 60 * 1000; /* เริ่มจองพร้อมกันเมื่อครบ 200 VU */
const RETRY_DEADLINE_OFFSET_MS = (11 * 60 + 30) * 1000;

let hasBooked = false;

const scenarios = {
  booking_load: {
    executor: 'ramping-vus',
    exec: 'bookingLoad',
    stages: [
      { duration: '2m', target: 200 },   /* Ramp-up 2 นาที */
      { duration: '10m', target: 200 },  /* Measurement Window 10 นาที */
      { duration: '30s', target: 0 },    /* Ramp-down 30 วินาที */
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
  scenarios.browser_probe = {
    executor: 'constant-vus',
    exec: 'browserProbe',
    vus: 5,
    startTime: '2m',
    duration: '10m',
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

export function bookingLoad() {
  const elapsedMs = exec.instance.currentTestRunDuration;
  if (!hasBooked && elapsedMs >= BOOK_START_OFFSET_MS) {
    hasBooked = true;
    const { zoneId, seats } = getBookingSeatAllocation(__VU, 4, null, false, 800);
    const retryUntilMs = Date.now() + Math.max(0, RETRY_DEADLINE_OFFSET_MS - elapsedMs);
    executeBookingJourney({
      zoneId,
      seats,
      shouldCancelFirst: (__VU - 1) % 10 < 3, /* 30% ยกเลิกแล้วจองใหม่ (60/200 VU) */
      retryUntilMs,
      tags: { phase: 'measurement_window' },
      thinkMin: 1,
      thinkMax: 3,
    });
    return;
  }

  if (hasBooked) {
    browseOtherPages({ phase: 'post_booking' }, 1, 3);
    return;
  }

  browseStep({ phase: 'ramp_up' }, 1, 3);
}

export async function browserProbe() {
  await probeSeatMapRender({ phase: 'measurement_window' }, true, 'PERF-004');
}
