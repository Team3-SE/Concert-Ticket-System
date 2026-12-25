# Sequence Diagram PERF-003 ถึง PERF-006

อิงจาก perf003–006.js (ปิดการยกเลิก) และ booking-journey.js ฉบับที่ยังไม่ได้แก้การนับ 409

## PERF-003 Endurance / Soak

200 VU ต่อเนื่อง 30 นาที กระจายเวลาจอง

```mermaid
sequenceDiagram
    participant V as k6 VU
    participant B as Browser Probe (5)
    participant W as Web App :9171
    participant P as PayMock :9170
    Note over V: ramp 3m ถึง 200 VU, คง 27m, ลง 1m
    loop ก่อนถึงเวลาจอง
        V->>W: GET /concerts
        V->>W: GET seat-status
    end
    rect rgba(128,128,128,0.12)
    Note over V: เวลาสุ่มของแต่ละ VU ในนาทีที่ 3–25 (จอง 1 ครั้งต่อ VU)
        V->>W: GET /concerts
        break ไม่ได้ 200
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: GET /concerts/{id}/seat-status
        break ไม่ได้ 200 หรือไม่มี zones
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        Note over V: ที่นั่งตามเลข VU โซนเดียว
        loop จนได้ 201 หรือถึง นาทีที่ 29
            V->>W: POST /bookings (4 ที่นั่ง)
            W-->>V: 201 booking_id / 409 / error
            opt ยังจองไม่ได้และยังไม่หมดเวลา
                Note over V: พัก 1–3s แล้วตัดที่นั่งชุดเดิมออก
                V->>W: GET seat-status
                Note over V: สุ่มที่นั่งว่างชุดใหม่ในโซนเดิม
            end
        end
        break จองไม่ได้ (หมดเวลาหรือไม่มีที่ว่าง)
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: POST /payments (credit)
        break ไม่ได้ checkout_url
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>P: GET checkout page
        break ไม่ได้ 200 หรือไม่มี CSRF token
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>P: POST /payments/{publicId} (บัตร 4242)
        break ไม่ได้ใบเสร็จสำเร็จ
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: GET /bookings/{bookingId}/payment-return
        V->>W: GET /bookings/{bookingId}/status
        alt payment-return 200 และ CONFIRMED + COMPLETED
            V->>V: booking_success_rate = 1
        else อื่น ๆ
            V->>V: booking_success_rate = 0
        end
    end
    loop หลังจบ journey จนจบเทสต์
        V->>W: ดูหน้าอื่น 1 หน้าต่อรอบ (หน้าแรก, คอนเสิร์ต, รายละเอียด, seat-status, โปรไฟล์, ตั๋ว, ประวัติ)
    end
    opt ENABLE_BROWSER_PROBE=true
        Note over B: นาทีที่ 3–30
        B->>W: เปิดหน้า /booking วัดเวลาโหลดและผังที่นั่ง
    end
```

## PERF-004 Load

ครบ 200 VU แล้วจองพร้อมกัน

```mermaid
sequenceDiagram
    participant V as k6 VU
    participant B as Browser Probe (5)
    participant W as Web App :9171
    participant P as PayMock :9170
    Note over V: ramp 2m ถึง 200 VU, คง 10m, ลง 30s
    loop ก่อนถึงเวลาจอง
        V->>W: GET /concerts
        V->>W: GET seat-status
    end
    rect rgba(128,128,128,0.12)
    Note over V: นาทีที่ 2 (จอง 1 ครั้งต่อ VU)
        V->>W: GET /concerts
        break ไม่ได้ 200
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: GET /concerts/{id}/seat-status
        break ไม่ได้ 200 หรือไม่มี zones
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        Note over V: ที่นั่งตามเลข VU โซนเดียว
        loop จนได้ 201 หรือถึง 11:30
            V->>W: POST /bookings (4 ที่นั่ง)
            W-->>V: 201 booking_id / 409 / error
            opt ยังจองไม่ได้และยังไม่หมดเวลา
                Note over V: พัก 1–3s แล้วตัดที่นั่งชุดเดิมออก
                V->>W: GET seat-status
                Note over V: สุ่มที่นั่งว่างชุดใหม่ในโซนเดิม
            end
        end
        break จองไม่ได้ (หมดเวลาหรือไม่มีที่ว่าง)
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: POST /payments (credit)
        break ไม่ได้ checkout_url
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>P: GET checkout page
        break ไม่ได้ 200 หรือไม่มี CSRF token
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>P: POST /payments/{publicId} (บัตร 4242)
        break ไม่ได้ใบเสร็จสำเร็จ
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: GET /bookings/{bookingId}/payment-return
        V->>W: GET /bookings/{bookingId}/status
        alt payment-return 200 และ CONFIRMED + COMPLETED
            V->>V: booking_success_rate = 1
        else อื่น ๆ
            V->>V: booking_success_rate = 0
        end
    end
    loop หลังจบ journey จนจบเทสต์
        V->>W: ดูหน้าอื่น 1 หน้าต่อรอบ (หน้าแรก, คอนเสิร์ต, รายละเอียด, seat-status, โปรไฟล์, ตั๋ว, ประวัติ)
    end
    opt ENABLE_BROWSER_PROBE=true
        Note over B: นาทีที่ 2–12
        B->>W: เปิดหน้า /booking วัดเวลาโหลดและผังที่นั่ง
    end
```

## PERF-005 Spike

พุ่งจาก 20 เป็น 400 VU แล้วแย่งจอง

```mermaid
sequenceDiagram
    participant V as k6 VU
    participant B as Browser Probe (5)
    participant W as Web App :9171
    participant P as PayMock :9170
    Note over V: 20 VU 1m, ขึ้น 400 ใน 30s, คง 2m20s, ลง 20 ใน 10s, คง 2m
    loop ก่อนถึงเวลาจอง
        V->>W: GET /concerts
        V->>W: GET seat-status
    end
    rect rgba(128,128,128,0.12)
    Note over V: นาทีที่ 1:30 (จอง 1 ครั้งต่อ VU)
        V->>W: GET /concerts
        break ไม่ได้ 200
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: GET /concerts/{id}/seat-status
        break ไม่ได้ 200 หรือไม่มี zones
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        Note over V: สุ่มที่นั่ง 2 โซน (ค่าเริ่มต้น SPIKE_RANDOM_CONTENTION)
        loop จนได้ 201 หรือถึง 3:35
            V->>W: POST /bookings (4 ที่นั่ง)
            W-->>V: 201 booking_id / 409 / error
            opt ยังจองไม่ได้และยังไม่หมดเวลา
                Note over V: พัก 1s แล้วตัดที่นั่งชุดเดิมออก
                V->>W: GET seat-status
                Note over V: สุ่มที่นั่งว่างชุดใหม่ในโซนเดิม
            end
        end
        break จองไม่ได้ (หมดเวลาหรือไม่มีที่ว่าง)
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: POST /payments (credit)
        break ไม่ได้ checkout_url
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>P: GET checkout page
        break ไม่ได้ 200 หรือไม่มี CSRF token
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>P: POST /payments/{publicId} (บัตร 4242)
        break ไม่ได้ใบเสร็จสำเร็จ
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: GET /bookings/{bookingId}/payment-return
        V->>W: GET /bookings/{bookingId}/status
        alt payment-return 200 และ CONFIRMED + COMPLETED
            V->>V: booking_success_rate = 1
        else อื่น ๆ
            V->>V: booking_success_rate = 0
        end
    end
    loop หลังจบ journey จนจบเทสต์
        V->>W: GET /concerts แล้ว GET seat-status
    end
    opt ENABLE_BROWSER_PROBE=true
        Note over B: 1:30–3:50
        B->>W: เปิดหน้า /booking วัดเวลาโหลดและผังที่นั่ง
    end
```

## PERF-006 Stress

เพิ่มโหลดเป็นขั้นถึง 1,000 VU (ค่าเริ่มต้น STRESS_MAX_VU)

```mermaid
sequenceDiagram
    participant V as k6 VU
    participant B as Browser Probe (5)
    participant W as Web App :9171
    participant P as PayMock :9170
    Note over V: 200, 400, 600, 800, 1000 ขั้นละ ramp 1m + คง 2m
    loop ก่อนถึงเวลาจอง
        V->>W: GET /concerts
        V->>W: GET seat-status
    end
    rect rgba(128,128,128,0.12)
    Note over V: นาทีที่ 13 (จอง 1 ครั้งต่อ VU)
        V->>W: GET /concerts
        break ไม่ได้ 200
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: GET /concerts/{id}/seat-status
        break ไม่ได้ 200 หรือไม่มี zones
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        Note over V: ที่นั่งตามเลข VU แบ่ง 5 โซน
        loop จนได้ 201 หรือถึง 14:30
            V->>W: POST /bookings (4 ที่นั่ง)
            W-->>V: 201 booking_id / 409 / error
            opt ยังจองไม่ได้และยังไม่หมดเวลา
                Note over V: พัก 1–3s แล้วตัดที่นั่งชุดเดิมออก
                V->>W: GET seat-status
                Note over V: สุ่มที่นั่งว่างชุดใหม่ในโซนเดิม
            end
        end
        break จองไม่ได้ (หมดเวลาหรือไม่มีที่ว่าง)
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: POST /payments (credit)
        break ไม่ได้ checkout_url
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>P: GET checkout page
        break ไม่ได้ 200 หรือไม่มี CSRF token
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>P: POST /payments/{publicId} (บัตร 4242)
        break ไม่ได้ใบเสร็จสำเร็จ
            V->>V: booking_success_rate = 0 แล้วจบ journey
        end
        V->>W: GET /bookings/{bookingId}/payment-return
        V->>W: GET /bookings/{bookingId}/status
        alt payment-return 200 และ CONFIRMED + COMPLETED
            V->>V: booking_success_rate = 1
        else อื่น ๆ
            V->>V: booking_success_rate = 0
        end
    end
    loop หลังจบ journey จนจบเทสต์
        V->>W: ดูหน้าอื่น 1 หน้าต่อรอบ (หน้าแรก, คอนเสิร์ต, รายละเอียด, seat-status, โปรไฟล์, ตั๋ว, ประวัติ)
    end
    opt ENABLE_BROWSER_PROBE=true
        Note over B: นาทีที่ 13–15
        B->>W: เปิดหน้า /booking วัดเวลาโหลดและผังที่นั่ง
    end
```
