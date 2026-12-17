/**
 * perf004.js
 * PERF-004 / TS-PERF-01 — Endurance / Soak Test ผู้ใช้พร้อมกัน 200 คน ต่อเนื่อง 30 นาที
 * วัดความเสถียร: Browse + จอง
 * ตามเอกสาร Performance_Test_Case_Specification_V1_0_0_renumbered.xlsx
 * เป้าหมาย: http://10.80.7.17:9171/
 *
 * Author : 67160300 มนพัทธ์
 * Created : 17/12/2569
 * Updated : 17/12/2569 67160300 มนพัทธ์
 */

import http from 'k6/http';
import { check, sleep } from 'k6';
import {
  BASE_URL,
  CONCERT_ID,
  SUMMARY_STATS,
  acceptBookingConflicts,
  assertSessionPool,
  authenticatedJsonParams,
  buildBookingPayload,
  getTargetSeat,
  randomThinkTime,
} from './config.js';

/* --- Start: การยืนยันเงื่อนไขก่อนทดสอบ --- */
acceptBookingConflicts(http);
assertSessionPool(200);
/* --- End: การยืนยันเงื่อนไขก่อนทดสอบ --- */

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '3m', target: 200 },   /* Ramp-up 3 นาที ตาม spec */
    { duration: '27m', target: 200 },  /* คงโหลด 27 นาที (รวมกับ ramp-up เป็น 30 นาที ตาม spec) */
    { duration: '1m', target: 0 },     /* Ramp-down 1 นาที */
  ],
  thresholds: {
    http_req_failed: ['rate<=0.01'],
    http_req_duration: ['p(95)<=2000'],
  },
};

/* ========================================================================
   Default function — user flow แบบผสม: เปิดคอนเสิร์ต → ดูที่นั่ง → จอง (บางรอบ)
   ======================================================================== */
export default function () {
  /* --- Start: เรียกดูรายการคอนเสิร์ต --- */
  const concerts = http.get(`${BASE_URL}/concerts`, { tags: { name: 'GET_concerts_page' } });
  check(concerts, { 'concert list page returns 200': (response) => response.status === 200 });
  sleep(randomThinkTime(1, 3));
  /* --- End: เรียกดูรายการคอนเสิร์ต --- */

  /* --- Start: เรียกดูสถานะที่นั่ง --- */
  const seatStatus = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, { tags: { name: 'GET_seat_status' } });
  const seatData = seatStatus.status === 200 ? seatStatus.json() : null;
  check(seatStatus, {
    'seat status returns 200 with zone data': (response) =>
      response.status === 200 && seatData !== null && Array.isArray(seatData.zones),
  });
  sleep(randomThinkTime(1, 3));
  /* --- End: เรียกดูสถานะที่นั่ง --- */

  /* --- Start: จองที่นั่ง (เฉพาะ VU บางส่วนใน iteration แรก เพื่อไม่กระทบ seat pool มากเกินไป) --- */
  if (__ITER === 0 && __VU % 10 < 3) {
    const booking = http.post(
      `${BASE_URL}/bookings`,
      JSON.stringify(buildBookingPayload([getTargetSeat(__VU - 1)])),
      authenticatedJsonParams('POST_bookings'),
    );
    check(booking, {
      'booking returns created or seat-conflict status': (response) =>
        response.status === 201 || response.status === 409,
    });
  }
  /* --- End: จองที่นั่ง --- */
}
