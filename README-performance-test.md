# คู่มือการรัน Performance Test k6 กับเซิร์ฟเวอร์จริง

เป้าหมาย: `http://10.80.7.17:9171/`
อ้างอิงจาก: `Performance_Test_Case_Specification_V1_0_0_renumbered.xlsx`

## ไฟล์สคริปต์ k6 (ตรงกับ Test Case ทั้ง 7 กรณี)

| ไฟล์ | Test Case ID | Scenario | ชนิดการทดสอบ | Endpoint หลัก |
|------|-------------|----------|---------------|--------------|
| `perf001.js` | PERF-001 | TS-PERF-01 | Load Test 200 VU (Browse + Seat Map) | GET /concerts, GET /concerts/{id}/seat-status |
| `perf002.js` | PERF-002 | TS-PERF-01 | Load Test + Browser Render (5 browser + 200 API) | GET /booking?concert_id={id} |
| `perf003.js` | PERF-003 | TS-PERF-01 | Spike Test (20 → 400 → 20 VU) | GET /concerts/{id}/seat-status |
| `perf004.js` | PERF-004 | TS-PERF-01 | Endurance / Soak Test 200 VU 30 นาที | Mixed: GET + POST /bookings |
| `perf005.js` | PERF-005 | TS-PERF-01 | Stress Test (200 → 1,000 VU) | GET /concerts/{id}/seat-status |
| `perf006.js` | PERF-006 | TS-PERF-02 | Seat Release Load Test (200 VU) | POST /bookings → poll seat-status |
| `perf007.js` | PERF-007 | TS-PERF-02 | Seat Release Stress Test (500 → 3,000 VU) | POST /bookings → poll seat-status |

## ตัวแปรสภาพแวดล้อมที่ต้องตั้งก่อนรันทุกครั้ง

```bash
# 1. ชี้ไปที่เซิร์ฟเวอร์จริง (ต้องตั้ง K6_ALLOW_DEPLOYED_TARGET=true ถึงจะผ่าน config.js)
export BASE_URL=http://10.80.7.17:9171
export K6_ALLOW_DEPLOYED_TARGET=true

# 2. คอนเสิร์ตที่มีผังที่นั่งจริงใน DB (ต้องมีที่นั่งไม่น้อยกว่า 15,000 ที่นั่ง ตาม spec)
export CONCERT_ID=<คอนเสิร์ตที่มีผัง 15,000 ที่นั่ง>

# 3. โซนที่ใช้ทดสอบจอง / คืนสถานะ (ต้องมีจำนวนที่นั่งพอตาม VU ของแต่ละเคส)
export ZONE_ID=<รหัสโซน>

# 4. รายชื่อที่นั่งในโซน (คั่นด้วยเครื่องหมายจุลภาค ไม่เว้นวรรค)
export SEAT_LABELS=A1,A2,A3,...,A3000

# 5. ไฟล์ session ที่ล็อกอินแล้ว (ต้องมีจำนวน sessions ≥ VU สูงสุดของเคสนั้น)
export K6_SESSIONS_FILE=./k6-sessions.json

# 6. อนุญาตโหลดสูง (>10 VU) ตามที่ config.js กำหนด
export K6_ALLOW_HIGH_LOAD=true
```

## คำสั่งรันแต่ละ Test Case (รันทีละเคส)

```bash
# PERF-001: Load Test 200 VU
k6 run perf001.js

# PERF-002: Load Test + Browser Render (ต้องมี Chromium ติดตั้งในเครื่องที่รัน k6)
k6 run perf002.js

# PERF-003: Spike Test 20 → 400 → 20 VU
k6 run perf003.js

# PERF-004: Endurance Test 200 VU 30 นาที
k6 run perf004.js

# PERF-005: Stress Test 200 → 1,000 VU
k6 run perf005.js

# PERF-006: Seat Release Load Test 200 VU
k6 run perf006.js

# PERF-007: Seat Release Stress Test 500 → 3,000 VU
k6 run perf007.js
```

## หมายเหตุสำคัญ (อ่านก่อนทดสอบจริง)

1. **การตั้งค่าเซิร์ฟเวอร์จริง** — `config.js` บล็อก URL ที่ไม่ใช่ `localhost`/`127.0.0.1` เว้นแต่จะตั้ง `K6_ALLOW_DEPLOYED_TARGET=true` และ `BASE_URL` ต้องเป็น `http://10.80.7.17:9171` เท่านั้น (ไม่มี path ท้าย)

2. **ข้อมูลทดสอบใน DB** — spec กำหนดให้ใช้คอนเสิร์ตที่มีผังที่นั่ง 15,000 ที่นั่ง ปัจจุบัน DatabaseSeeder เริ่มต้นมีเพียง 39 ที่นั่ง และคอนเสิร์ต `concert_id=16` มี 8,540 ที่นั่ง ต้อง seed ข้อมูลเพิ่มก่อนทดสอบ PERF-001 ถึง PERF-005 มิฉะนั้นจะไม่ผ่านเกณฑ์

3. **Sessions** — ไฟล์ `k6-sessions.json` มีอยู่แล้ว (มากกว่า 400 sessions) แต่ต้องเป็น session ที่ล็อกอินเป็น role USER แล้ว และมี Cookie + CSRF Token ถูกต้อง ตรวจสอบว่าจำนวน sessions พอต่อ VU ของแต่ละเคส (PERF-007 ต้องการสูงสุด 3,000 sessions)

4. **HTTP 409 ไม่ใช่ Error** — ตาม spec ในชีท Definitions: "HTTP 409 Seat Conflict เป็นผลลัพธ์ทางธุรกิจที่ถูกต้อง ไม่นับเป็น Error" สคริปต์ที่เกี่ยวข้องกับการจอง (perf004, perf006, perf007) ใช้ `acceptBookingConflicts()` แล้ว ซึ่งถือว่า 409 เป็นสถานะปกติ

5. **Browser Test (PERF-002)** — ต้องมี Chrome/Chromium ติดตั้งในเครื่องที่รัน k6 และใช้ k6 เวอร์ชันที่รองรับ `k6/browser` หากไม่มีเบราว์เซอร์ จะรันเฉพาะ scenario `api_load` ไม่ได้ ต้องรันแยกหรือข้ามส่วน browser

6. **Seat Release Test (PERF-006, PERF-007)** — ต้องรัน `php artisan schedule:work` แยกต่างหากบนเซิร์ฟเวอร์ เพื่อให้ scheduler คืนสถานะที่นั่งเมื่อ Hold หมดเวลา (10 นาที) มิฉะนั้นการทดสอบจะไม่สามารถวัดการคืนสถานะได้

7. **Throttle** — Route `seat-status` ติด `throttle:seat-status` (จากข้อมูลใน spec ระบุ `throttle:120,1`) อาจทำให้ได้ HTTP 429 ในกรณีโหลดสูง ต้องประสานกับทีม backend ให้ปรับหรือยกเว้น throttle ในสภาพแวดล้อมทดสอบก่อนวัดผลจริง

8. **รายงานผล** — หลังรันแต่ละครั้ง ให้นำผลไปบันทึกใน Sheet "k6 Report" ของเอกสาร Excel และอย่าเขียนทับรายงานเดิม
