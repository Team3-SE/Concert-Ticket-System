/**
 * perf002.js
 * PERF-002 / TS-PERF-01 — ผังที่นั่งแสดงผลครบภายใน 2 วินาที นับจากเปิดหน้า ขณะมีผู้ใช้พร้อมกัน 200 คน
 * ทดสอบทั้ง API background load (200 VU) และ Browser render (5 VU)
 * ตามเอกสาร Performance_Test_Case_Specification_V1_0_0_renumbered.xlsx
 * เป้าหมาย: http://10.80.7.17:9171/
 *
 * Author : 67160300 มนพัทธ์
 * Created : 17/12/2569
 * Updated : 17/12/2569 67160300 มนพัทธ์
 */

import http from 'k6/http';
import { browser } from 'k6/browser';
import { check, sleep } from 'k6';
import { Trend } from 'k6/metrics';
import { BASE_URL, CONCERT_ID, SUMMARY_STATS, randomThinkTime } from './config.js';

/* --- Start: ค่า metric สำหรับวัดเวลาแสดงผังที่นั่ง --- */
const seatMapRenderTime = new Trend('seat_map_render_duration', true);
/* --- End: ค่า metric สำหรับวัดเวลาแสดงผังที่นั่ง --- */

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios: {
    /* --- Start: API background load 200 VU --- */
    api_load: {
      executor: 'ramping-vus',
      exec: 'apiTraffic',
      stages: [
        { duration: '2m', target: 200 },
        { duration: '10m', target: 200 },
        { duration: '30s', target: 0 },
      ],
    },
    /* --- End: API background load 200 VU --- */

    /* --- Start: Browser render 5 VU (วัดหน้าจริง) --- */
    browser_render: {
      executor: 'ramping-vus',
      exec: 'browserTest',
      options: { browser: { type: 'chromium' } },
      stages: [
        { duration: '2m', target: 5 },
        { duration: '10m', target: 5 },
        { duration: '30s', target: 0 },
      ],
    },
    /* --- End: Browser render 5 VU --- */
  },
  thresholds: {
    seat_map_render_duration: ['p(95)<=2000'],   /* ผังที่นั่งแสดงภายใน 2 วินาที */
    http_req_failed: ['rate<=0.01'],              /* Error Rate ต้องไม่เกิน 1% */
  },
};

/* ========================================================================
   apiTraffic — โหลดพื้นหลังจาก API (รันร่วมกับ browser render)
   ======================================================================== */
export function apiTraffic() {
  const concerts = http.get(`${BASE_URL}/concerts`, { tags: { name: 'GET_concerts_page' } });
  check(concerts, { 'concert list page returns 200': (response) => response.status === 200 });
  sleep(randomThinkTime(1, 3));

  const seatStatus = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, { tags: { name: 'GET_seat_status' } });
  const seatData = seatStatus.status === 200 ? seatStatus.json() : null;
  check(seatStatus, {
    'seat status returns 200 with zone data': (response) =>
      response.status === 200 && seatData !== null && Array.isArray(seatData.zones),
  });
  sleep(randomThinkTime(1, 3));
}

/* ========================================================================
   browserTest — เปิดหน้าจองผ่านจริงแล้ววัดเวลา render ผังที่นั่ง
   ======================================================================== */
export async function browserTest() {
  const page = await browser.newPage();
  try {
    /* --- Start: วัดเวลาตั้งแต่โหลดหน้าจนกระทั่งผังที่นั่งแสดง --- */
    const startedAt = Date.now();
    await page.goto(`${BASE_URL}/booking?concert_id=${CONCERT_ID}`, { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('.seat-map-transparent-box', { timeout: 10000 });
    const duration = Date.now() - startedAt;
    /* --- End: วัดเวลาแสดงผังที่นั่ง --- */

    seatMapRenderTime.add(duration);
    check(duration, { 'seat map rendered within 2 seconds': (value) => value <= 2000 });
  } finally {
    await page.close();
  }
  sleep(2);
}
