/**
 * k6-concurrent-test.js
 * สคริปต์ k6 สำหรับทดสอบความถูกต้องของ Business Logic และ Data Integrity
 * เมื่อมีหลาย Request / Transaction ทำงานทับซ้อนกัน (Concurrent Correctness Test)
 * ครอบคลุม Test Case ทั้งหมดจากเอกสาร Excel (Concurrent_Correctness_Test_Specification_V1_2_0.xlsx)
 * หมายเหตุ: นี่ไม่ใช่ Performance Test ไม่ใช้ p95, throughput เป็นเกณฑ์ Pass/Fail
 *
 * Author : 67160300 มนพัทธ์
 * Created : 17/12/2569
 * Updated : 17/12/2569 67160300 มนพัทธ์
 */

/* ========================================================================
   การนำเข้าโมดูลและค่าคงที่
   ======================================================================== */
import http from 'k6/http';
import { sleep, check, fail } from 'k6';
import { SharedArray } from 'k6/data';

/* --- Start: ค่าคงที่สำหรับ environment variable --- */
const ENV_BASE_URL = 'BASE_URL';
const ENV_VUS = 'VUS';
const ENV_ITERATIONS = 'ITERATIONS';
const ENV_TEST_CASE = 'TEST_CASE';
const ENV_BARRIER_URL = 'BARRIER_URL';
const ENV_RESET_URL = 'RESET_URL';
const ENV_VERIFY_URL = 'VERIFY_URL';
const ENV_CONCERT_ID = 'CONCERT_ID';
const ENV_ZONE_ID = 'ZONE_ID';
/* --- End: ค่าคงที่สำหรับ environment variable --- */

/* --- Start: ค่าคงที่ตัวเลข (Magic Number) --- */
const DEFAULT_VUS = 1;
const DEFAULT_ITERATIONS = 1;
const BARRIER_TIMEOUT_MS = 20000;
const BARRIER_RETRY_INTERVAL_S = 0.1;
const RESET_WAIT_S = 0.3;
const VERIFY_WAIT_S = 0.5;
const LOOP_SLEEP_S = 0.2;
/* --- End: ค่าคงที่ตัวเลข (Magic Number) --- */

/* --- Start: ค่าคงที่สำหรับสถานะ HTTP --- */
const HTTP_OK = 200;
const HTTP_CREATED = 201;
const HTTP_CONFLICT = 409;
/* --- End: ค่าคงที่สำหรับสถานะ HTTP --- */

/* ========================================================================
   โหลดข้อมูล Session (SharedArray อ่านครั้งเดียว แชร์อ่านได้ทุก VU)
   ======================================================================== */
const sessions = new SharedArray('sessions', () => {
  try {
    const data = JSON.parse(open('./sessions.json'));
    if (!Array.isArray(data) || data.length === 0) {
      throw new Error('sessions.json ต้องเป็น array และต้องไม่ว่างเปล่า');
    }
    return data;
  } catch (error) {
    // Placeholder ใช้สำหรับทดสอบเบื้องต้นเท่านั้น ต้องแทนที่ด้วย session จริงก่อนรันจริง
    return [
      {
        userId: 'user_placeholder_1',
        cookieHeader: 'concert-ticket-system-session=REPLACE_ME_1',
        csrfToken: 'REPLACE_ME_CSRF_1',
      },
    ];
  }
});

/* ========================================================================
   อ่านค่าจาก environment variable
   ======================================================================== */
const baseUrl = __ENV[ENV_BASE_URL] || 'http://localhost:8080';
const barrierUrl = __ENV[ENV_BARRIER_URL] || '';
const testCaseId = __ENV[ENV_TEST_CASE] || 'CONC-003';
const resetUrl = __ENV[ENV_RESET_URL] || '';
const verifyUrl = __ENV[ENV_VERIFY_URL] || '';
const concertId = parseInt(__ENV[ENV_CONCERT_ID] || '0', 10);
const zoneId = parseInt(__ENV[ENV_ZONE_ID] || '0', 10);
const vus = parseInt(__ENV[ENV_VUS] || String(DEFAULT_VUS), 10);
const iterations = parseInt(__ENV[ENV_ITERATIONS] || String(DEFAULT_ITERATIONS), 10);

/* ========================================================================
   รายละเอียดแต่ละ Test Case (ตรงกับเอกสาร Excel ทุกข้อ)
   ======================================================================== */
const testCases = {
  CONC_003: {
    id: 'CONC-003',
    scenario: 'TS-CONC-01',
    name: 'ตรวจสอบการแย่งจองที่นั่งเดียวกันพร้อมกัน',
    requirement: 'REQ-NFR-05, REQ-BR-01',
    concurrency: 20,
    rounds: 50,
    users: Array.from({ length: 20 }, () => ({ seats: ['A1'] })),
    expectedSuccessCount: 1,
    expectedConflictCount: 19,
    expectedWinnerSeats: ['A1'],
  },
  CONC_001: {
    id: 'CONC-001',
    scenario: 'TS-CONC-02',
    name: 'จองหลายที่นั่งทับซ้อนบางที่นั่ง + ตรวจ Atomicity',
    requirement: 'REQ-NFR-05, REQ-BR-01',
    concurrency: 2,
    rounds: 50,
    users: [
      { seats: ['A1', 'A2'] },
      { seats: ['A2', 'A3'] },
    ],
    expectedSuccessCount: 1,
    expectedConflictCount: 1,
    expectedWinnerSeats: ['A1', 'A2'],
  },
  CONC_002: {
    id: 'CONC-002',
    scenario: 'TS-CONC-02',
    name: 'จองที่นั่งชุดเดียวกันแต่สลับลำดับ + ตรวจ Deadlock',
    requirement: 'REQ-NFR-05, REQ-BR-01',
    concurrency: 2,
    rounds: 50,
    users: [
      { seats: ['A1', 'A2'] },
      { seats: ['A2', 'A1'] },
    ],
    expectedSuccessCount: 1,
    expectedConflictCount: 1,
    expectedWinnerSeats: ['A1', 'A2'],
  },
};

const caseKey = testCaseId.replace(/-/g, '_');
const currentCase = testCases[caseKey] || testCases.CONC_003;

/* ========================================================================
   ตัวแปรส่วนกลางสำหรับเก็บผลการทดสอบ (ใช้ใน handleSummary)
   ======================================================================== */
const globalData = { results: [] };

/* ========================================================================
   ฟังก์ชันสนับสนุน
   ======================================================================== */

/**
 * awaitBarrier(concurrency, tag)
 * รอจนกว่าทุก VU จะมาถึง barrier gate แล้วค่อยปล่อยพร้อมกันจริง
 * ถ้าไม่มี barrierUrl จะใช้ sleep แบบ best-effort แทน
 *
 * @param {number} concurrency จำนวน VU ที่ต้องมาถึงก่อนปล่อย
 * @param {string} tag รหัสเคสทดสอบสำหรับบันทึก Log
 * @returns {void}
 */
function awaitBarrier(concurrency, tag) {
  if (!barrierUrl) {
    sleep(0.5);
    return;
  }

  const body = JSON.stringify({ vu: __VU, tag });
  let released = false;
  const deadline = Date.now() + BARRIER_TIMEOUT_MS;

  while (!released && Date.now() < deadline) {
    let response;
    try {
      response = http.post(barrierUrl, body, {
        headers: { 'Content-Type': 'application/json' },
      });
    } catch (error) {
      sleep(BARRIER_RETRY_INTERVAL_S);
      continue;
    }

    if (response && response.status === HTTP_OK) {
      released = true;
    } else {
      sleep(BARRIER_RETRY_INTERVAL_S);
    }
  }

  if (!released) {
    fail(
      `[${tag}] Barrier timeout — VU ${__VU} round ${__ITER} ไม่ได้รับการปล่อยจาก coordinator`
    );
  }
}

/**
 * buildBookingBody(seats)
 * สร้าง request body สำหรับ POST /bookings
 * ต้องมี concert_id และ zone_id ตามที่ reserveBooking() ใน BookingController กำหนด
 *
 * @param {string[]} seats รายชื่อป้ายที่นั่งที่ต้องการจอง (เช่น ["A1", "A2"])
 * @returns {string} JSON string สำหรับส่งใน request body
 */
function buildBookingBody(seats) {
  if (!concertId || !zoneId) {
    throw new Error('CONCERT_ID และ ZONE_ID ต้องถูกตั้งค่าก่อนสร้าง request body');
  }
  return JSON.stringify({
    concert_id: concertId,
    zone_id: zoneId,
    seats,
  });
}

/**
 * resetTestData()
 * เรียก endpoint รีเซ็ตที่นั่ง / booking / lock ก่อนแต่ละรอบ
 * ให้ VU 0 ทำเพียงครั้งเดียวต่อรอบ
 * ส่ง concert_id และ zone_id ตามที่ TestController::reset() กำหนด
 *
 * @returns {void}
 */
function resetTestData() {
  if (!resetUrl || __VU !== 1) {
    return;
  }

  try {
    http.post(resetUrl, JSON.stringify({
      concert_id: concertId,
      zone_id: zoneId,
    }), { headers: { 'Content-Type': 'application/json' } });
  } catch (error) {
    // ถ้ารีเซ็ตไม่สำเร็จ จะถูกจับที่ขั้นตอน verify แทน
  }
}

/**
 * sendBookingRequest(user)
 * ส่งคำขอจองที่นั่ง (Auth: role USER + Cookie + X-CSRF-TOKEN)
 *
 * @param {Object} user ข้อมูลผู้ใช้ที่มี property seats
 * @returns {Object} HTTP response จาก k6
 */
function sendBookingRequest(user) {
  const session = sessions[(__VU - 1) % sessions.length];

  return http.post(`${baseUrl}/bookings`, buildBookingBody(user.seats), {
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      Cookie: session.cookieHeader,
      'X-CSRF-TOKEN': session.csrfToken,
    },
  });
}

/**
 * verifyDatabaseAfterRound()
 * เรียก endpoint ตรวจฐานข้อมูลหลังแต่ละรอบ (VU 0 เรียกเพียงครั้งเดียว)
 *
 * @param {number} roundNumber รอบที่ทดสอบอยู่
 * @returns {Object|null} HTTP response หรือ null ถ้าไม่มี verifyUrl
 */
function verifyDatabaseAfterRound(roundNumber) {
  if (!verifyUrl || __VU !== 1) {
    return null;
  }

  sleep(VERIFY_WAIT_S);

  try {
    return http.post(
      verifyUrl,
      JSON.stringify({
        concert_id: concertId,
        zone_id: zoneId,
        caseId: currentCase.id,
        scenario: currentCase.scenario,
        round: roundNumber,
        concurrency: currentCase.concurrency,
        expectSuccess: currentCase.expectedSuccessCount,
        expectConflict: currentCase.expectedConflictCount,
      }),
      { headers: { 'Content-Type': 'application/json' } }
    );
  } catch (error) {
    return { status: 0 };
  }
}

/**
 * recordResult(iteration, vu, response, user)
 * เก็บผลการทดสอบลงตัวแปรส่วนกลาง
 *
 * @param {number} iteration รอบที่ทดสอบ
 * @param {number} vu หมายเลข VU
 * @param {Object} response HTTP response
 * @param {Object} user ข้อมูลผู้ใช้ที่ส่งจอง
 * @returns {void}
 */
function recordResult(iteration, vu, response, user) {
  if (!globalData.results) {
    globalData.results = [];
  }

  const isSuccess = response.status === HTTP_OK || response.status === HTTP_CREATED;
  const isConflict = response.status === HTTP_CONFLICT;

  globalData.results.push({
    caseId: currentCase.id,
    iteration: iteration,
    vu: vu,
    status: response.status,
    seats: user.seats,
    success: isSuccess,
    conflict: isConflict,
  });
}

/**
 * checkHttpResponse(response, iteration)
 * ตรวจสอบผลตอบกลับ HTTP ว่าถูกต้องตามกฎของเอกสาร
 *
 * @param {Object} response HTTP response
 * @param {number} iteration รอบที่ทดสอบ
 * @returns {void}
 */
function checkHttpResponse(response, iteration) {
  const isSuccess = response.status === HTTP_OK || response.status === HTTP_CREATED;
  const isConflict = response.status === HTTP_CONFLICT;

  check(response, {
    [`[${currentCase.id}] ไม่มี HTTP 5xx/Timeout (รอบ ${iteration})`]: (r) =>
      r.status < 500 && r.status > 0,
    [`[${currentCase.id}] status เป็น 2xx หรือ 409 เท่านั้น (รอบ ${iteration})`]: (r) =>
      isSuccess || isConflict,
  });
}

/* ========================================================================
   Default function — วิ่งซ้ำตาม iterations
   ======================================================================== */
export default function () {
  /* --- Start: เตรียมข้อมูลผู้ใช้และ session --- */
  const userIndex = __VU - 1;
  const user = currentCase.users[userIndex % currentCase.users.length];
  /* --- End: เตรียมข้อมูลผู้ใช้และ session --- */

  /* --- Start: รีเซ็ตข้อมูลก่อนแต่ละรอบ --- */
  resetTestData();
  /* --- End: รีเซ็ตข้อมูลก่อนแต่ละรอบ --- */

  /* --- Start: Synchronization Barrier --- */
  awaitBarrier(currentCase.concurrency, currentCase.id);
  /* --- End: Synchronization Barrier --- */

  /* --- Start: ส่งคำขอจองที่นั่ง --- */
  const response = sendBookingRequest(user);
  /* --- End: ส่งคำขอจองที่นั่ง --- */

  /* --- Start: ตรวจสอบ HTTP response --- */
  const iteration = __ITER;
  checkHttpResponse(response, iteration);
  recordResult(iteration, __VU, response, user);
  /* --- End: ตรวจสอบ HTTP response --- */

  /* --- Start: ตรวจสอบฐานข้อมูลหลังแต่ละรอบ --- */
  const verifyResponse = verifyDatabaseAfterRound(iteration);

  if (verifyResponse && verifyResponse.status !== HTTP_OK) {
    fail(
      `[${currentCase.id}] DB Verification ไม่ผ่านรอบ ${iteration} (HTTP ${
        verifyResponse.status
      })`
    );
  }
  /* --- End: ตรวจสอบฐานข้อมูลหลังแต่ละรอบ --- */

  sleep(LOOP_SLEEP_S);
}

/* ========================================================================
   handleSummary — สรุปผลท้ายการรัน
   ======================================================================== */

/**
 * handleSummary(data)
 * สรุปผลการทดสอบทั้งหมด เขียนเป็นไฟล์ JSON และแสดงผลทางคอนโซล
 *
 * @param {Object} data ข้อมูล metrics จาก k6
 * @returns {Object} ผลลัพธ์สำหรับ k6 (ไฟล์ + stdout)
 */
export function handleSummary(data) {
  /* --- Start: สรุปผล HTTP --- */
  const results = globalData.results;
  const successCount = results.filter((item) => item.success).length;
  const conflictCount = results.filter((item) => item.conflict).length;
  const serverErrorCount = results.filter(
    (item) => item.status >= 500 || item.status === 0
  ).length;
  /* --- End: สรุปผล HTTP --- */

  /* --- Start: ตรวจ Invariant ระดับภาพรวม --- */
  const expectedSuccess = currentCase.expectedSuccessCount * currentCase.rounds;
  const expectedConflict = currentCase.expectedConflictCount * currentCase.rounds;

  const invariantPassed =
    serverErrorCount === 0 &&
    successCount === expectedSuccess &&
    conflictCount === expectedConflict;

  const summary = {
    testCase: currentCase.id,
    scenario: currentCase.scenario,
    name: currentCase.name,
    requirement: currentCase.requirement,
    concurrency: currentCase.concurrency,
    roundsPlanned: currentCase.rounds,
    vus: vus,
    iterations: iterations,
    results: results,
    summaryCounts: {
      total: results.length,
      success: successCount,
      conflict409: conflictCount,
      serverError5xx: serverErrorCount,
    },
    invariant: {
      expectedSuccessCount: expectedSuccess,
      expectedConflictCount: expectedConflict,
      actualSuccess: successCount,
      actualConflict: conflictCount,
      pass: invariantPassed,
    },
    timestamp: new Date().toISOString(),
  };
  /* --- End: ตรวจ Invariant ระดับภาพรวม --- */

  /* --- Start: แสดงผลทางคอนโซล --- */
  if (!invariantPassed) {
    console.log(
      `\n>>> [${currentCase.id}] INVARIANT ตรวจไม่ผ่าน! ` +
        `คาดว่า success=${expectedSuccess} conflict409=${expectedConflict} ` +
        `แต่ได้ success=${successCount} conflict409=${conflictCount} ` +
        `serverError=${serverErrorCount}`
    );
  } else {
    console.log(
      `\n>>> [${currentCase.id}] INVARIANT ผ่าน: success=${successCount} ` +
        `(คาด ${expectedSuccess}), 409=${conflictCount} (คาด ${expectedConflict}), ` +
        'serverError=0'
    );
  }
  /* --- End: แสดงผลทางคอนโซล --- */

  /* --- Start: เขียนผลลงไฟล์ JSON --- */
  const fileName = `k6-result-${currentCase.id}.json`;
  return {
    [fileName]: JSON.stringify(summary, null, 2),
    stdout: `k6 result written to ${fileName}`,
  };
  /* --- End: เขียนผลลงไฟล์ JSON --- */
}
