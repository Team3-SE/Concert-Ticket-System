/**
 * perf001.js
 * PERF-001 / TS-PERF-01 — Load Test ผู้ใช้พร้อมกัน 200 คน (Browse + Seat Map 15,000 ที่นั่ง)
 * ทดสอบประสิทธิภาพ API ตามเอกสาร Performance_Test_Case_Specification_V1_0_0_renumbered.xlsx
 * เป้าหมาย: http://10.80.7.17:9171/
 *
 * Author : 67160300 มนพัทธ์
 * Created : 17/12/2569
 * Updated : 17/12/2569 67160300 มนพัทธ์
 */

import http from 'k6/http';
import { check, sleep } from 'k6';
import { BASE_URL, CONCERT_ID, SUMMARY_STATS, acceptBookingConflicts, randomThinkTime } from './config.js';

/* --- Start: การยืนยันโปรไฟล์โหลด --- */
/* PERF-001 ใช้ VU สูงสุด 200 คน ต่อเงื่อนไขใน spec */
acceptBookingConflicts(http);
/* --- End: การยืนยันโปรไฟล์โหลด --- */

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '2m', target: 200 },   /* Ramp-up 2 นาที ตาม spec */
    { duration: '10m', target: 200 },  /* คงโหลด 10 นาที ตาม spec */
    { duration: '30s', target: 0 },    /* Ramp-down 30 วินาที */
  ],
  thresholds: {
    http_req_duration: ['p(95)<=2000'],   /* p95 ต้องไม่เกิน 2,000 ms */
    http_req_failed: ['rate<=0.01'],      /* Error Rate ต้องไม่เกิน 1% */
  },
};

/* ========================================================================
   Default function — user flow: เปิดดูคอนเสิร์ต → ดูสถานะที่นั่ง
   ======================================================================== */
export default function () {
  /* --- Start: เรียกดูรายการคอนเสิร์ต --- */
  const concerts = http.get(`${BASE_URL}/concerts`, { tags: { name: 'GET_concerts_page' } });
  check(concerts, {
    'concert list page returns 200': (response) => response.status === 200,
    'concert list page has a body': (response) => response.body && response.body.length > 0,
  });
  sleep(randomThinkTime(1, 3));
  /* --- End: เรียกดูรายการคอนเสิร์ต --- */

  /* --- Start: เรียกดูสถานะที่นั่ง --- */
  const seatStatus = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, { tags: { name: 'GET_seat_status' } });
  const seatData = seatStatus.status === 200 ? seatStatus.json() : null;
  check(seatStatus, {
    'seat status returns 200': (response) => response.status === 200,
    'seat status contains zone snapshots': () => seatData !== null && Array.isArray(seatData.zones),
  });
  sleep(randomThinkTime(1, 3));
  /* --- End: เรียกดูสถานะที่นั่ง --- */
}
