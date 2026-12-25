
/**
 * perf-009.js
 * PERF-009 — Concurrent Booking Contention (200 VU, คนละ 3 ที่นั่ง, ไม่ยกเลิก, ไม่ชำระเงิน)
 * หมายเหตุ: ไฟล์ทดสอบเสริม — ไม่ได้อยู่ในรายการเคสหลักของ 2569-12-25_PTC_V1_19_0.xlsx
 *
 * เป้าหมาย:
 *   - Ramp-up ผู้ใช้ 0 -> 200 VU ภายใน 1 นาที
 *   - เมื่อครบ 1 นาที ผู้ใช้ทั้ง 200 VU เริ่มจอง คนละ 3 ที่นั่ง
 *   - ถ้าจองไม่สำเร็จ ให้ retry จนกว่าจะสำเร็จหรือหมดเวลา
 *   - เมื่อจองสำเร็จแล้ว VU นั้นหยุดทำงานทันที
 *   - ไม่มีการยกเลิกการจอง และไม่ชำระเงิน
 *
 * Countdown:
 *   - แสดงทุก 10 วินาที
 *   - ช่วง 5 วินาทีสุดท้าย แสดงทุกวินาที
 *   - ใช้ VU 1 แสดงเพียงตัวเดียว ป้องกัน Log ซ้ำ
 */

import http from 'k6/http';
import exec from 'k6/execution';

import {
  SUMMARY_STATS,
  acceptBookingConflicts,
  assertLoadProfile,
  assertSessionPool,
  assertZoneConfigured,
  assertZonePoolRequirements,
  getBookingSeatAllocation,
} from './config.js';

import {
  browseStep,
  executeBookingJourney,
} from './booking-journey.js';

const TARGET_VUS = 200;
const SEATS_PER_USER = 3;

// เริ่มจองเมื่อ Ramp-up ครบ 1 นาที
const BOOK_START_OFFSET_MS = 1 * 60 * 1000;

// Deadline ที่ elapsed 11 นาที
// หมายความว่าเริ่มจองที่นาที 1 และมีเวลาสูงสุดประมาณ 10 นาที
const RETRY_DEADLINE_OFFSET_MS = 11 * 60 * 1000;

let hasStartedBooking = false;
let lastCountdownMark = null;

// Pre-flight validation
assertLoadProfile(TARGET_VUS);
assertZoneConfigured();

assertZonePoolRequirements({
  minZones: 1,
  minSeatsPerZone: TARGET_VUS * SEATS_PER_USER,
  minTotalSeats: TARGET_VUS * SEATS_PER_USER,
});

assertSessionPool(TARGET_VUS);

// HTTP 409 จากการแย่งที่นั่งเป็น conflict ที่คาดการณ์ได้
// และต้องถูกจัดการเพื่อให้ Booking Journey retry ต่อ
acceptBookingConflicts(http);

export const options = {
  summaryTrendStats: SUMMARY_STATS,

  scenarios: {
    booking_contention: {
      executor: 'ramping-vus',
      exec: 'bookingContention',

      stages: [
        // เพิ่มผู้ใช้จาก 0 เป็น 200 ภายใน 1 นาที
        { duration: '1m', target: TARGET_VUS },

        // คงผู้ใช้ 200 VU เพื่อจองและ retry
        { duration: '10m', target: TARGET_VUS },

        // ลดผู้ใช้ลงเป็น 0
        { duration: '30s', target: 0 },
      ],

      gracefulStop: '30s',
    },
  },

  thresholds: {
    http_req_failed: ['rate<=0.01'],
    booking_success_rate: ['rate>=0.99'],
  },
};

export function bookingContention() {
  const elapsedMs = exec.instance.currentTestRunDuration;

  // ==========================================
  // Countdown ก่อนเริ่มจอง
  // ==========================================

  // ให้ VU 1 แสดง Countdown เพียงตัวเดียว
  if (__VU === 1 && elapsedMs < BOOK_START_OFFSET_MS) {
    const remainingSeconds = Math.ceil(
      (BOOK_START_OFFSET_MS - elapsedMs) / 1000,
    );

    // แสดงทุก 10 วินาที และทุกวินาทีใน 5 วินาทีสุดท้าย
    const shouldLog =
      remainingSeconds === 60 ||
      remainingSeconds % 10 === 0 ||
      remainingSeconds <= 5;

    if (
      shouldLog &&
      lastCountdownMark !== remainingSeconds
    ) {
      console.log(
        `[PERF-009] ผู้ใช้ ${TARGET_VUS} VU จะเริ่มจองพร้อมกันในอีก ${remainingSeconds} วินาที`,
      );

      lastCountdownMark = remainingSeconds;
    }
  }

  // ==========================================
  // ช่วง Ramp-up: ยังไม่เริ่มจอง
  // ==========================================

  if (elapsedMs < BOOK_START_OFFSET_MS) {
    browseStep({ phase: 'ramp_up' }, 1, 3);
    return;
  }

  // ==========================================
  // เริ่ม Booking Journey เพียงครั้งเดียวต่อ VU
  // ==========================================

  if (!hasStartedBooking) {
    hasStartedBooking = true;

    const { zoneId, seats } = getBookingSeatAllocation(
      __VU,
      SEATS_PER_USER,
      null,
      false,
      TARGET_VUS * SEATS_PER_USER,
    );

    // คำนวณ Deadline โดยอิงจากเวลาที่เริ่มจองจริง
    const retryUntilMs =
      Date.now() +
      Math.max(
        0,
        RETRY_DEADLINE_OFFSET_MS - elapsedMs,
      );

    executeBookingJourney({
      zoneId,
      seats,

      // จองอย่างเดียว ไม่ยกเลิก และไม่ชำระเงิน
      shouldCancelFirst: false,
      skipPayment: true,

      // ส่ง Deadline ให้ Journey จัดการ Retry
      retryUntilMs,

      tags: {
        phase: 'booking_contention',
      },

      // ไม่หน่วงเวลาก่อนส่ง Request
      thinkMin: 0,
      thinkMax: 0,
    });

    // เมื่อจองสำเร็จหรือหมด Deadline
    // VU นี้จะไม่ทำงานต่อ
    return;
  }

  // VU ที่จองสำเร็จแล้วจะไม่ทำอะไรอีก
  return;
}
