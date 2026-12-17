/**
 * perf005.js
 * PERF-005 / TS-PERF-01 — Stress Test: หาขีดจำกัดของ API ผังที่นั่ง
 * เพิ่มโหลดเป็นขั้น: 200 → 400 → 600 → 800 → 1,000 VU
 * ตามเอกสาร Performance_Test_Case_Specification_V1_0_0_renumbered.xlsx
 * เป้าหมาย: http://10.80.7.17:9171/
 *
 * Author : 67160300 มนพัทธ์
 * Created : 17/12/2569
 * Updated : 17/12/2569 67160300 มนพัทธ์
 */

import http from 'k6/http';
import { check, sleep } from 'k6';
import { BASE_URL, CONCERT_ID, SUMMARY_STATS } from './config.js';

/* --- Start: การยืนยันโปรไฟล์โหลด --- */
/* PERF-005 ใช้ VU สูงสุด 1,000 คน ต้องตั้ง K6_ALLOW_HIGH_LOAD=true และ K6_ALLOW_DEPLOYED_TARGET=true */
export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '3m', target: 200 },  /* ระดับ 1 — รวม 15 นาที (5 ขั้น × 3 นาที) */
    { duration: '3m', target: 400 },  /* ระดับ 2 */
    { duration: '3m', target: 600 },  /* ระดับ 3 */
    { duration: '3m', target: 800 },  /* ระดับ 4 */
    { duration: '3m', target: 1000 }, /* ระดับ 5 */
  ],
  /* รวม 15 นาที ตาม spec (5 ขั้น ขั้นละ 3 นาที) */
  thresholds: {
    http_req_failed: ['rate<=0.01'],
    http_req_duration: ['p(95)<=2000'],
  },
};

/* ========================================================================
   Default function — เรียกดูสถานะที่นั่งเท่านั้น เพื่อหาจุดเริ่มไม่ผ่านเกณฑ์ (Breaking Point)
   ======================================================================== */
export default function () {
  const response = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, { tags: { name: 'GET_seat_status' } });
  const seatData = response.status === 200 ? response.json() : null;
  check(response, {
    'seat status returns 200 with zone data': (result) =>
      result.status === 200 && seatData !== null && Array.isArray(seatData.zones),
  });
  sleep(1);
}
