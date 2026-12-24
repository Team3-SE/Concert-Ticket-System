# คู่มือการรัน Performance Test k6 (V1.15.0)

เป้าหมาย: `http://dekdee2.informatics.buu.ac.th:9171/` (หรือ `http://127.0.0.1:8080`)
PayMock Gateway: `http://dekdee2.informatics.buu.ac.th:9170/` (หรือ `http://127.0.0.1:8081`)
อ้างอิงจาก: `2569-12-22_PTC_V1_15_0.xlsx`

## ไฟล์สคริปต์ k6 (PERF-001 ถึง PERF-007 ตามเอกสาร V1.15.0)

| ไฟล์ | Test Case ID | Scenario | ชนิดการทดสอบ | Flow / Endpoint หลัก | Browser Probe |
|---|---|---|---|---|---|
| `perf001.js` | PERF-001 | TS-PERF-01 | Seat Release Load 200 VU (12 นาที) | `POST /bookings` (อย่างเดียว ไม่ชำระเงิน) → รอ 10 นาที → poll `seat-status` | ไม่มี (ตัดออกตาม V1.10.0) |
| `perf002.js` | PERF-002 | TS-PERF-01 | Seat Release Stress 500→3,000 (16 นาที, ≥15 โซน, ≤200 VU/โซน) | `POST /bookings` (อย่างเดียว ไม่ชำระเงิน) → รอ 10 นาที → poll `seat-status` | ไม่มี (ตัดออกตาม V1.10.0) |
| `perf007.js` | PERF-007 | TS-PERF-01 | Seat Release Spike 0→1,000 ใน 10 วิ (13 นาที, ≥5 โซน, ≤200 VU/โซน) | `POST /bookings` (อย่างเดียว ไม่ชำระเงิน) → รอ 10 นาที → poll `seat-status` | ไม่มี (ตัดออกตาม V1.10.0) |
| `perf003.js` | PERF-003 | TS-PERF-02 | Endurance / Soak 200 VU (30 นาที) | สุ่มจองนาที 3–25 (retry จนสำเร็จ) → 30% ยกเลิกแล้วจองใหม่ → 100% PayMock → ดูหน้าอื่นต่อ | เปิดเมื่อครบ 200 VU (นาที 3–30) |
| `perf004.js` | PERF-004 | TS-PERF-02 | Load 200 VU (ramp 2 นาที + steady 10 นาที) | ครบ 200 VU จองพร้อมกัน (retry จนสำเร็จ) → 30% ยกเลิกแล้วจองใหม่ → 100% PayMock → ดูหน้าอื่นต่อ | เปิดเมื่อครบ 200 VU (นาที 2–12) |
| `perf005.js` | PERF-005 | TS-PERF-02 | Spike 20→400→20 (6 นาที, 2 โซน × 200 VU) | ครบ 400 VU จองพร้อมกัน (retry จนสำเร็จ) → 30% ยกเลิกแล้วจองใหม่ → 100% PayMock → ดู `/concerts` + `seat-status` | เปิดเฉพาะช่วงยอด 400 VU (นาที 1:30–3:50) |
| `perf006.js` | PERF-006 | TS-PERF-02 | Stress 200→400→600→800→1,000 (15 นาที, 5 โซน × 200 VU) | ครบ VU สูงสุดจองพร้อมกัน (retry จนสำเร็จ) → 30% ยกเลิกแล้วจองใหม่ → 100% PayMock → ดูหน้าอื่นต่อ | เปิดเฉพาะขั้นสูงสุด (นาที 13–15 @ 1,000 VU) |

## เกณฑ์ตัดสินมาตรฐาน (V1.15.0)

- Error Rate ≤ 1% (`http_req_failed: rate<=0.01`, **HTTP 409 ไม่นับเป็น Error**)
- API Response Time: **เฉพาะ** `GET /concerts/{concertId}/seat-status` `p95 ≤ 2,000 ms` (`http_req_duration{step:seat_status}`)
- TS-PERF-01 (`PERF-001`, `002`, `007`): `seat_release_time_ms: max<=60000`, `seat_release_success: rate==1`
- TS-PERF-02 (`PERF-003`–`006`): `booking_success_rate: rate>=0.99`
- Browser Probe (`PERF-003`–`006` เมื่อ `ENABLE_BROWSER_PROBE=true`):
  - `booking_initial_load_duration: p(95)<2000`
  - `seat_map_render_duration: p(95)<2000`
  - `all_zones_render_complete: rate==1`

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

# เปิด Browser Probe (มีผลเฉพาะ PERF-003 ถึง PERF-006)
export ENABLE_BROWSER_PROBE=true

# เฉพาะ PERF-006: ถ้าระบบไปไม่ถึง 1,000 VU สามารถกำหนดขั้นสูงสุดได้ (200|400|600|800|1000)
export STRESS_MAX_VU=1000

# เฉพาะ PERF-001/002/007: ค่าเริ่มต้น false (ล็อกด้วย POST /bookings อย่างเดียวตาม V1.15.0)
# หากต้องการคงล็อกใน Redis เต็ม 10 นาทีบน backend ปัจจุบัน (PRESENCE_HOLD_SECONDS=45) ตั้งเป็น true
export HOLD_WITH_PAYMENT=false
```

## ข้อเท็จจริงจากโค้ดระบบจริง

1. **Endpoint ยกเลิกการจอง (30% Cancel & Re-book ใน PERF-003–006):**
   - `POST /bookings/{bookingId}/cancel` (`PaymentController::cancel`) คืน HTTP 200 `{ "cancelled": true }` เมื่อยังไม่มี pending payment attempt
2. **หน้าดูต่อหลังจองสำเร็จ (PERF-003, 004, 006):**
   - วนดู `GET /`, `GET /concerts`, `GET /concert-detail?concert_id={id}`, `GET /concerts/{id}/seat-status`, `GET /profile/edit`, `GET /tickets`, `GET /orders/history`
3. **ข้อควรระวังสำหรับ TS-PERF-01 (`PERF-001`, `002`, `007`):**
   - ในโค้ด Backend ปัจจุบัน `POST /bookings` ตั้ง `expiry_time` = 10 นาที (`SEAT_LOCK_MINUTES=10`) แต่ Redis presence hold เริ่มต้น = **45 วินาที** (`PRESENCE_HOLD_SECONDS=45`) และ `routes/console.php` รันทั้ง `releaseExpired()` และ `releaseAbandoned()` ทุก 5 วินาที
   - ดังนั้นเมื่อล็อกด้วย `POST /bookings` อย่างเดียว (`HOLD_WITH_PAYMENT=false` ตาม V1.15.0) ที่นั่งอาจถูกปล่อยโดย `releaseAbandoned()` ตั้งแต่ประมาณ 45 วินาทีแรกแทนที่จะรอครบ 10 นาที หากต้องการทดสอบการปล่อยเมื่อครบ `SEAT_LOCK_MINUTES=10` จริง สามารถตั้ง `HOLD_WITH_PAYMENT=true` หรือปรับ `PRESENCE_HOLD_SECONDS` บนฝั่งทดสอบได้
4. **ข้อกำหนดโซนและที่นั่ง:**
   - ที่นั่งว่างขั้นต่ำ 1,040 ที่นั่ง (รวมหรือต่อโซนตามเคส) และสคริปต์กระจาย VU ไม่เกิน 200 ต่อโซนโดยเลือกโซนที่มีที่นั่งเพียงพอจาก `k6-zone-seats.json` อัตโนมัติ
   - `PERF-006`: 5 โซน (`VU 1–200`, `201–400`, `401–600`, `601–800`, `801–1,000`)
   - `PERF-007`: อย่างน้อย 5 โซน (โซนละไม่เกิน 200 VU)
   - `PERF-002`: อย่างน้อย 15 โซน (โซนละไม่เกิน 200 VU)
5. **การอัปเดตผลลง Excel:**
   - `update_excel_results.py` ชี้ไปที่ `2569-12-22_PTC_V1_15_0.xlsx` และอัปเดตตำแหน่งคอลัมน์ตามโครงสร้าง 25 คอลัมน์ใหม่ (`P`–`Y`) เรียบร้อยแล้ว
