# k6 Concurrent Correctness Test (จากเอกสาร Excel)

ไฟล์ในชุดนี้สร้างจาก `Concurrent_Correctness_Test_Specification_V1_2_0.xlsx` (Sheet "Concurrent Test") เพื่อทดสอบความถูกต้องของ Business Logic และ Data Integrity เมื่อมีหลาย Request / Transaction ทำงานทับซ้อนกัน (ไม่ใช่ Performance Test)

## โครงสร้างไฟล์

| ไฟล์ | คำอธิบาย |
|------|----------|
| `k6-concurrent-test.js` | สคริปต์ k6 ครอบคลุม Test Case ทั้ง 3 กรณี |
| `barrier-coordinator.js` | เซิร์ฟเวอร์ Synchronization Barrier (รันคู่กับ k6 เพื่อให้ทุก VU ปล่อย request พร้อมกันจริง) |
| `sessions.example.json` | ตัวอย่างไฟล์ session (ต้องแทนที่ด้วยจริงก่อนรัน) |
| `README-k6-concurrent-test.md` | เอกสารนี้ |

## Test Case ที่ครอบคลุม (ตรงกับ Excel)

| Test Case ID | Scenario | ชื่อ | Concurrency | Endpoint |
|-------------|----------|-----|-------------|----------|
| CONC-003 | TS-CONC-01 | แย่งจองที่นั่งเดียวกันพร้อมกัน | 20 request / 1 ที่นั่ง | POST /bookings |
| CONC-001 | TS-CONC-02 | จองหลายที่นั่งทับซ้อน + ตรวจ Atomicity | 2 request | POST /bookings |
| CONC-002 | TS-CONC-02 | จองชุดที่นั่งเดียวกันสลับลำดับ + ตรวจ Deadlock | 2 request | POST /bookings |

## เตรียมการก่อนรัน

### 1. ติดตั้ง k6
https://k6.io/docs/getting-started/installation

### 2. เตรียม sessions จริง
คัดลอก `sessions.example.json` → `sessions.json` แทนที่ `REPLACE_WITH_REAL_*` ด้วย Cookie + X-CSRF-TOKEN จริงที่ได้จากการล็อกอินเป็นผู้ใช้ role USER (แต่ละ VU ต้องมี session ของตัวเอง ตาม Session Isolation ในเอกสาร)

จำนวนแถวใน `sessions.json` ต้องมากกว่าหรือเท่ากับ `--env VUS` ของเคสที่รัน

### 3. เตรียม endpoint เสริม (ตัวเลือกแนะนำ)
- `RESET_URL` — endpoint รีเซ็ตที่นั่ง/booking/lock ก่อนแต่ละรอบ (เช่น `POST /test/reset`)
- `VERIFY_URL` — endpoint ตรวจสอบฐานข้อมูลหลังแต่ละรอบ (เช่น `POST /test/verify`) คืน HTTP 200 เมื่อ Invariant ผ่าน (ไม่มี Double Booking, ไม่มีข้อมูลบางส่วน/lock ค้าง)
- `BARRIER_URL` — endpoint ของ barrier-coordinator ด้านล่าง

## วิธีรัน

### ขั้นตอนที่ 1: รัน barrier coordinator (เปิดทิ้งไว้ในเทอร์มินัลแยก)
```bash
node barrier-coordinator.js
```
ค่าเริ่มต้นฟังที่ `http://localhost:8090/gate` กำหนดพอร์ตได้ด้วย `PORT=8090 REQUIRED=20 node barrier-coordinator.js`

### ขั้นตอนที่ 2: รัน k6 ตามแต่ละ Test Case (รันทีละเคส อย่ารันพร้อมกันหลายเคส)

**เคสที่ 1 — CONC-003 (แย่งที่นั่งเดียวกัน 20 request)**
```bash
k6 run \
  --env TEST_CASE=CONC-003 \
  --env VUS=20 \
  --env ITERATIONS=50 \
  --env BARRIER_URL=http://localhost:8090/gate \
  --env RESET_URL=http://localhost:8080/test/reset \
  --env VERIFY_URL=http://localhost:8080/test/verify \
  k6-concurrent-test.js
```

**เคสที่ 2 — CONC-001 (จองหลายที่นั่งทับซ้อน + Atomicity)**
```bash
k6 run \
  --env TEST_CASE=CONC-001 \
  --env VUS=2 \
  --env ITERATIONS=50 \
  --env BARRIER_URL=http://localhost:8090/gate \
  --env RESET_URL=http://localhost:8080/test/reset \
  --env VERIFY_URL=http://localhost:8080/test/verify \
  k6-concurrent-test.js
```

**เคสที่ 3 — CONC-002 (สลับลำดับ + ตรวจ Deadlock)**
```bash
k6 run \
  --env TEST_CASE=CONC-002 \
  --env VUS=2 \
  --env ITERATIONS=50 \
  --env BARRIER_URL=http://localhost:8090/gate \
  --env RESET_URL=http://localhost:8080/test/reset \
  --env VERIFY_URL=http://localhost:8080/test/verify \
  k6-concurrent-test.js
```

ถ้ายังไม่มี barrier coordinator ให้เว้น `--env BARRIER_URL` ไว้ → スクリプต์จะใช้ sleep แบบ best-effort (ใช้ทดสอบเบื้องต้นได้ แต่ไม่แม่นยำ 100%)

## เกณฑ์ Pass/Fail (จากเอกสาร Excel)

สคริปต์จะตัดสินผ่านเมื่อทุกรอบเป็นไปตาม Invariant ดังนี้ และเขียนผลลง `k6-result-<TestCaseID>.json`:

1. **ไม่มี HTTP 5xx / Timeout** (409 คือ Seat Conflict ที่ถูกต้อง ไม่นับเป็น error)
2. **แต่ละรอบมี Booking สำเร็จ exactamente 1 รายการ** (2xx/201)
3. **คำขอที่เหลือถูกปฏิเสธด้วย HTTP 409** (จำนวน = concurrency − 1)
4. **ไม่มี Double Booking** (seat เดียวผูกกับ booking active เกิน 1 รายการ) — ตรวจผ่าน `VERIFY_URL`
5. **ไม่มีข้อมูลบางส่วน (partial) หรือ lock ค้าง** ของคำขอที่แพ้ — ตรวจผ่าน `VERIFY_URL`
6. **กรณีจองหลายที่นั่ง:** ผู้ชนะต้องได้ครบทุกที่นั่งที่ขอ ผู้แพ้ไม่ได้ที่นั่งใดเลย

## หมายเหตุ

- k6 ตรวจสอบได้เฉพาะ HTTP response การยืนยันฐานข้อมูลจริง (bookings, booking_seat, seat_lock_log) ต้องทำผ่าน endpoint `VERIFY_URL` ที่ระบบเตรียมไว้ และชื่อ table/column ต้องตรงกับ schema เวอร์ชันที่ใช้ทดสอบ
- อย่ารันหลัง `TEST_CASE` พร้อมกันใน k6 ครั้งเดียว เพราะอาจแช่งกันที่ seat/lock เดียวกัน ให้รันทีละเคส
- สถานะเริ่มต้นในเอกสารคือ "Not Run"/"Blocked"  หลังรันจริงแล้วให้นำผลไปอัปเดตใน Sheet "Execution Log" ของเอกสาร Excel
