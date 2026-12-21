# คู่มือการรัน Performance Test k6 (V1.6.0)

เป้าหมาย: `http://dekdee2.informatics.buu.ac.th:9171/` (หรือ `http://127.0.0.1:8080`)
PayMock Gateway: `http://dekdee2.informatics.buu.ac.th:9170/` (หรือ `http://127.0.0.1:8081`)
อ้างอิงจาก: `Performance_Test_Case_Specification_V1_6_0.xlsx`

## ไฟล์สคริปต์ k6 (PERF-001 ถึง PERF-007 ตามเอกสาร V1.6.0)

| ไฟล์ | Test Case ID (V1.6.0) | ID เดิม (V1.4.5) | Scenario | ชนิดการทดสอบ | Flow / Endpoint หลัก |
|---|---|---|---|---|---|
| `perf001.js` | PERF-001 | PERF-006 | TS-PERF-01 | Seat Release Load 200 VU + Browser Probe | `POST /bookings` → `POST /payments` (credit) → poll `seat-status` |
| `perf002.js` | PERF-002 | PERF-007 | TS-PERF-01 | Seat Release Stress 500→3,000 + Browser Probe | `POST /bookings` → `POST /payments` (credit) → poll `seat-status` (multi-zone) |
| `perf003.js` | PERF-003 | PERF-004 | TS-PERF-02 | Booking Journey Endurance 200 VU 30 นาที | Full Booking Journey + Browse 30 นาที (บัตร `4242 4242 4242 4242`) |
| `perf004.js` | PERF-004 | PERF-008 | TS-PERF-02 | Booking Journey Load 200 VU (4 ที่นั่ง/คน) | `GET /concerts` → `seat-status` → `POST /bookings` → `POST /payments` (`credit`) → PayMock `4242 4242 4242 4242` → `payment-return` → `status` |
| `perf005.js` | PERF-005 | PERF-010 | TS-PERF-02 | Booking Journey Spike 20→400→20 (2 Hot Zones) | Full Booking Journey ทันทีหลังเข้าระบบ (บัตร `4242 4242 4242 4242`) |
| `perf006.js` | PERF-006 | PERF-011 | TS-PERF-02 | Booking Journey Stress 200→1,000 (3 Zones) | Full Booking Journey + Browse เพิ่มโหลด 5 ขั้น (บัตร `4242 4242 4242 4242`) |
| `perf007.js` | PERF-007 | - (เพิ่มใหม่) | TS-PERF-01 | Seat Release Spike 0→1,000 ใน 10 วินาที + Browser Probe | `POST /bookings` → `POST /payments` (credit) → รอ 10 นาที → poll `seat-status` (multi-zone) |

## ตัวแปรสภาพแวดล้อมหลัก

```bash
export BASE_URL=http://dekdee2.informatics.buu.ac.th:9171
export PAYMOCK_URL=http://dekdee2.informatics.buu.ac.th:9170
export K6_ALLOW_DEPLOYED_TARGET=true
export K6_ALLOW_HIGH_LOAD=true
export CONCERT_ID=14
export ZONE_ID=40
export K6_SESSIONS_FILE=./k6-sessions.json
export ZONE_SEATS_FILE=./k6-zone-seats.json
# เปิด Browser Probe (ต้องมี Chromium ติดตั้งบนเครื่องรันเทส)
export ENABLE_BROWSER_PROBE=true
```

หรือใช้สคริปต์ตัวช่วย `./run-k6.sh`:

```bash
./run-k6.sh 001
./run-k6.sh 003 004
ENABLE_BROWSER_PROBE=true ./run-k6.sh 004
```

## ข้อเท็จจริงจากโค้ดระบบจริง (สรุปจากการเทียบเอกสารกับ Backend)

1. **Flow ชำระเงินบัตรเครดิต (PayMock):**
   - Concert Backend: `POST /payments` รับ `method: "credit"` แล้วเรียก PayMock `POST /v1/payments` (`method: "card"`) คืน `gateway.checkout_url`
   - PayMock Hosted Checkout: `GET /checkout/{publicId}` (รับ session/CSRF `_token`) → `POST /payments/{publicId}` ส่ง `card_number=4242 4242 4242 4242` → สถานะ `COMPLETED` และส่ง webhook `POST /webhooks/paymock`
   - ยืนยันการจอง: `GET /bookings/{bookingId}/payment-return` (reconcile กับ PayMock อัตโนมัติหาก webhook ยังรอ queue) และตรวจ `GET /bookings/{bookingId}/status` (`status === "CONFIRMED"`)
2. **Browser Probe (`booking.blade.php`):**
   - หน้า `/booking?concert_id={id}` เริ่มต้นด้วย `selectedZone = null`; กล่อง `.seat-map-transparent-box` จะแสดงเฉพาะเมื่อคลิกเลือกโซนที่นั่งแล้วเท่านั้น (`browser-probe.js` คลิกเลือกโซนนั่งให้อัตโนมัติก่อนจับเวลา)
3. **Rate Limit (`seat-status`):**
   - `AppServiceProvider` ตั้งค่าเริ่มต้น `RATE_LIMIT_SEAT_STATUS=0` (ไม่จำกัด)
4. **Hold 45 วินาที vs 10 นาที (`Booking.php` & `routes/console.php`):**
   - `POST /bookings` ล็อกใน Redis เบื้องต้น 45 วินาที (`PRESENCE_HOLD_SECONDS=45`); เมื่อเรียก `POST /payments` ระบบจะล็อกยาวถึง `expiry_time` 10 นาที (`SEAT_LOCK_MINUTES=10`) และ scheduler รัน `releaseExpired` / `releaseAbandoned` ทุก 5 วินาที
