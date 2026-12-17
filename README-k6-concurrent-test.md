# k6 Concurrent Correctness Test (จากเอกสาร Excel)

ไฟล์ในชุดนี้สร้างจาก `Concurrent_Correctness_Test_Specification_V1_2_0.xlsx` (Sheet "Concurrent Test") เพื่อทดสอบความถูกต้องของ Business Logic และ Data Integrity เมื่อมีหลาย Request / Transaction ทำงานทับซ้อนกัน (ไม่ใช่ Performance Test)

## โครงสร้างไฟล์

| ไฟล์ | คำอธิบาย |
|------|----------|
| `k6-concurrent-test.js` | สคริปต์ k6 ครอบคลุม Test Case ทั้ง 3 กรณี |
| `barrier-coordinator.js` | เซิร์ฟเวอร์ Synchronization Barrier (รันคู่กับ k6 เพื่อให้ทุก VU ปล่อย request พร้อมกันจริง) |
| `sessions.example.json` | ตัวอย่างไฟล์ session (ต้องแทนที่ด้วยจริงก่อนรัน) |
| `app/Http/Controllers/Test/TestController.php` | Controller สำหรับ endpoint reset และ verify (ต้อง deploy บน server) |
| `README-k6-concurrent-test.md` | เอกสารนี้ |

## Test Case ที่ครอบคลุม (ตรงกับ Excel)

| Test Case ID | Scenario | ชื่อ | Concurrency | Endpoint |
|-------------|----------|-----|-------------|----------|
| CONC-003 | TS-CONC-01 | ตรวจสอบการแย่งจองที่นั่งเดียวกันพร้อมกัน | 20 request / 1 ที่นั่ง | POST /bookings |
| CONC-001 | TS-CONC-02 | จองหลายที่นั่งทับซ้อน + ตรวจ Atomicity | 2 request | POST /bookings |
| CONC-002 | TS-CONC-02 | จองที่นั่งชุดเดียวกันแต่สลับลำดับ + ตรวจ Deadlock | 2 request | POST /bookings |

## เตรียมการก่อนรัน

### 1. ติดตั้ง k6
https://k6.io/docs/getting-started/installation

### 2. Deploy Test Controller บน server
ต้อง deploy `app/Http/Controllers/Test/TestController.php` และ routes ใน `routes/web.php` ขึ้นบน server ก่อน แล้วระบุ `RESET_URL` และ `VERIFY_url` ตามจริง

Endpoint ที่พร้อมใช้งานหลัง deploy:
- `POST /test/reset` — รีเซ็ตที่นั่ง/booking/lock ก่อนแต่ละรอบ (ส่ง concert_id, zone_id)
- `POST /test/verify` — ตรวจสอบฐานข้อมูลหลังแต่ละรอบ (ส่ง concert_id, zone_id, caseId, expectSuccess, expectConflict)

### 3. เตรียม sessions จริง
คัดลอก `sessions.example.json` → `sessions.json` แทนที่ `REPLACE_WITH_REAL_*` ด้วย Cookie + X-CSRF-TOKEN จริงที่ได้จากการล็อกอินเป็นผู้ใช้ role USER (แต่ละ VU ต้องมี session ของตัวเอง ตาม Session Isolation ในเอกสาร)

จำนวนแถวใน `sessions.json` ต้องมากกว่าหรือเท่ากับ `--env VUS` ของเคสที่รัน

หมายเหตุ: field 名称คือ `cookieHeader` (ค่าเต็มของ cookie เช่น `concert-ticket-system-session=...`) ไม่ใช่ `cookie` เฉยๆ

### 4. ตัวแปรสภาพแวดล้อมที่ต้องตั้ง

```bash
export BASE_URL=http://10.80.7.17:9171
export CONCERT_ID=<ไอดีคอนเสิร์ตที่มีที่นั่งจริง เช่น 16>
export ZONE_ID=<รหัสโซนที่ใช้ทดสอบ เช่น 1>
export K6_SESSIONS_FILE=./sessions.json
```

## วิธีรัน

### ขั้นตอนที่ 1: รัน barrier coordinator (เปิดทิ้งไว้ในเทอร์มินัลแยก)

สำหรับ CONC-003 (ต้องการ 20 clients):
```bash
REQUIRED=20 node barrier-coordinator.js
```

สำหรับ CONC-001 / CONC-002 (ต้องการ 2 clients):
```bash
REQUIRED=2 node barrier-coordinator.js
```

ค่าเริ่มต้นฟังที่ `http://localhost:8090/gate`

### ขั้นตอนที่ 2: รัน k6 ตามแต่ละ Test Case (รันทีละเคส อย่ารันพร้อมกันหลายเคส)

**เคสที่ 1 — CONC-003 (แย่งที่นั่งเดียวกัน 20 request, 50 รอบ)**
```bash
k6 run \
  --env TEST_CASE=CONC-003 \
  --env VUS=20 \
  --env ITERATIONS=50 \
  --env BARRIER_URL=http://localhost:8090/gate \
  --env RESET_URL=http://10.80.7.17:9171/test/reset \
  --env VERIFY_URL=http://10.80.7.17:9171/test/verify \
  --env CONCERT_ID=16 \
  --env ZONE_ID=1 \
  k6-concurrent-test.js
```

**เคสที่ 2 — CONC-001 (จองหลายที่นั่งทับซ้อน + Atomicity, 2 request, 50 รอบ)**
```bash
k6 run \
  --env TEST_CASE=CONC-001 \
  --env VUS=2 \
  --env ITERATIONS=50 \
  --env BARRIER_URL=http://localhost:8090/gate \
  --env RESET_URL=http://10.80.7.17:9171/test/reset \
  --env VERIFY_URL=http://10.80.7.17:9171/test/verify \
  --env CONCERT_ID=16 \
  --env ZONE_ID=1 \
  k6-concurrent-test.js
```

**เคสที่ 3 — CONC-002 (สลับลำดับ + ตรวจ Deadlock, 2 request, 50 รอบ)**
```bash
k6 run \
  --env TEST_CASE=CONC-002 \
  --env VUS=2 \
  --env ITERATIONS=50 \
  --env BARRIER_URL=http://localhost:8090/gate \
  --env RESET_URL=http://10.80.7.17:9171/test/reset \
  --env VERIFY_URL=http://10.80.7.17:9171/test/verify \
  --env CONCERT_ID=16 \
  --env ZONE_ID=1 \
  k6-concurrent-test.js
```

ถ้ายังไม่มี barrier coordinator ให้เว้น `--env BARRIER_URL` ไว้ → สคริปต์จะใช้ sleep แบบ best-effort (ใช้ทดสอบเบื้องต้นได้ แต่ไม่แม่นยำ 100%)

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
- สถานะเริ่มต้นในเอกสารคือ "Not Run"/"Blocked" หลังรันจริงแล้วให้นำผลไปอัปเดตใน Sheet "Execution Log" ของเอกสาร Excel
- endpoint `/test/reset` และ `/test/verify` ต้อง deploy บน server ก่อนจึงจะใช้งานได้
