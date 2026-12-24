/**
 * perf003.js
 * PERF-003 / TS-PERF-02 — Endurance / Soak Test Booking ผู้ใช้พร้อมกัน 200 คน ต่อเนื่อง 30 นาที
 * อ้างอิง: 2569-12-22_PTC_V1_15_0.xlsx (V1.15.0)
 * เป้าหมาย: http://dekdee2.informatics.buu.ac.th:9171/
 *
 * Flow (V1.15.0):
 *   1) Ramp-up 3 นาที ถึง 200 VU ระหว่างนั้นวนดู GET /concerts → GET seat-status
 *   2) แต่ละ VU จอง 1 ครั้ง ณ เวลาสุ่ม (นาทีที่ 3–25) คนละ 4 ที่นั่งในโซนเดียว (จองไม่ผ่านจองใหม่)
 *   3) 30% (60 VU, (__VU - 1) % 10 < 3): POST /bookings/{id}/cancel → โหลด seat-status → จองใหม่รอบ 2 (เก็บจริง)
 *      70% (140 VU): จองครั้งเดียว
 *   4) 100% ชำระเงินการจองรอบสุดท้ายผ่าน PayMock (4242 4242 4242 4242) → payment-return → CONFIRMED
 *   5) หลังจองสำเร็จ ไปดูหน้าอื่นต่อ (หน้าแรก, รายการคอนเสิร์ต, รายละเอียดคอนเสิร์ต, seat-status, โปรไฟล์, ตั๋ว, ประวัติ)
 *   6) Browser Probe (5 ตัว, ENABLE_BROWSER_PROBE=true): เปิดหลัง Ramp-up 3 นาที (ที่ 200 VU)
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

const RAMP_UP_MS = 3 * 60 * 1000;
const RETRY_DEADLINE_OFFSET_MS = 29 * 60 * 1000;

let hasBooked = false;
let bookingTriggerOffsetMs = null;

function elapsedTestMs() {
  return exec.instance.currentTestRunDuration;
}

function currentMinuteTag() {
  const minuteNum = Math.floor(elapsedTestMs() / 60000) + 1;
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
    startTime: '3m',
    duration: '27m',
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

export function bookingEndurance() {
  const elapsedMs = elapsedTestMs();
  if (bookingTriggerOffsetMs === null) {
    /* กระจายการจองตลอดนาทีที่ 3 ถึง 25 (เหลือ 5 นาทีท้ายให้เสร็จและไม่มีที่นั่งค้าง HELD) */
    bookingTriggerOffsetMs = (180 + Math.random() * 1320) * 1000;
  }

  const minute = currentMinuteTag();
  const phase = elapsedMs >= RAMP_UP_MS ? 'measurement_window' : 'ramp_up';

  if (!hasBooked && elapsedMs >= bookingTriggerOffsetMs) {
    hasBooked = true;
    const { zoneId, seats } = getBookingSeatAllocation(__VU, 4, null, false, 800);
    const retryUntilMs = Date.now() + Math.max(0, RETRY_DEADLINE_OFFSET_MS - elapsedMs);
    executeBookingJourney({
      zoneId,
      seats,
      shouldCancelFirst: (__VU - 1) % 10 < 3, /* 30% ยกเลิกแล้วจองใหม่ (60/200 VU) */
      retryUntilMs,
      tags: { phase, minute },
      thinkMin: 1,
      thinkMax: 3,
    });
    return;
  }

  if (hasBooked) {
    browseOtherPages({ phase: 'post_booking', minute }, 1, 3);
    return;
  }

  browseStep({ phase, minute }, 1, 3);
}

export async function browserProbe() {
  await probeSeatMapRender({ phase: 'measurement_window', minute: currentMinuteTag() }, true, 'PERF-003');
}
