/**
 * perf003.js
 * PERF-003 / TS-PERF-01 — Spike Test: เปิดดูผังที่นั่งพร้อมกันตอนเปิดขายบัตร
 * ผู้ใช้เพิ่มจาก 20 เป็น 400 แล้วลดกลับเหลือ 20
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
/* PERF-003 ใช้ VU สูงสุด 400 คน ต้องตั้ง K6_ALLOW_HIGH_LOAD=true */
/* เคสนี้ไม่มีการจอง จึงไม่ต้องเรียก acceptBookingConflicts */
/* --- End: การยืนยันโปรไฟล์โหลด --- */

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '1m', target: 20 },     /* เริ่มต้นที่ 20 VU */
    { duration: '30s', target: 400 },   /* Spike ขึ้นเป็น 400 VU ภายใน 30 วินาที */
    { duration: '2m20s', target: 400 }, /* คงไว้ที่ 400 VU รวม 2 นาที 20 วินาที */
    { duration: '10s', target: 20 },    /* ลดกลับเหลือ 20 VU ภายใน 10 วินาที */
    { duration: '2m', target: 20 },     /* คงไว้ที่ 20 VU อีก 2 นาที */
  ],
  /* รวมทั้งหมด 6 นาที ตาม spec */
  thresholds: {
    http_req_failed: ['rate<=0.01'],
    http_req_duration: ['p(95)<=2000'],
  },
};

/* ========================================================================
   Default function — เรียกดูสถานะที่นั่งเท่านั้น (ไม่มีการจอง)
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
