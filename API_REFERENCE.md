# PayMock
### Mock Payment Gateway — API Reference v1.3.1
> เอกสารสำหรับนักพัฒนาระบบคอนเสิร์ต (ฝั่งต้นทาง)

---

## เนื้อหาในเอกสาร
1. [ภาพรวมและการเชื่อมต่อ](#1-ภาพรวมและการเชื่อมต่อ) — ข้อมูลเชื่อมต่อ สรุป Endpoint ทั้งหมด และ Public ID
2. [สร้างรายการชำระเงิน](#2-สร้างรายการชำระเงิน) — POST /payments — ฟิลด์ ตัวอย่าง PromptPay / บัตรเครดิต และ Idempotency
3. [Endpoints อื่น ๆ](#3-endpoints-อื่น-ๆ) — ตรวจสถานะ ยกเลิก และหน้า UI จำลอง
4. [สถานะ รหัสผิดพลาด และ Error Format](#4-สถานะ-รหัสผิดพลาด-และ-error-format) — Status, Failure Codes, HTTP Error และตัวอย่าง response
5. [Webhook — สิ่งที่ PayMock ส่งมาหาคุณ](#5-webhook-สิ่งที่-paymock-ส่งมาหาคุณ) — สิ่งที่ PayMock ส่งมา การตรวจ Signature โค้ดตัวอย่าง Retry และ payment.expired
6. [Flow ฝั่งระบบคอนเสิร์ต](#6-flow-ฝั่งระบบคอนเสิร์ต) — Retry หลัง Timeout, Reconcile และ Scheduler
7. [การทดสอบด้วย PayMock Admin](#7-การทดสอบด้วย-paymock-admin) — ลำดับชั้น Chaos Mode, Webhook Mode และ Magic Card Numbers

---

# 1. ภาพรวมและการเชื่อมต่อ

## 1.1 ข้อมูลเชื่อมต่อ

| รายการ | ค่า |
|---|---|
| **Base URL** | `http://localhost:8081` |
| **API Key** | `pm_test_key_concert_system_2024` |
| **Webhook Secret** | `whsec_concert_super_secret_2024` |
| **Admin Panel** | `http://localhost:8081/admin` (ตั้งค่า Chaos Mode และ Webhook Mode — ดูหัวข้อ 7) |

## 1.2 Flow การทำงาน

ลำดับการทำงานจริงของ Concert กับ PayMock:
* ① ผู้ใช้จองที่นั่ง → Concert สร้าง booking ที่ `PENDING_PAYMENT` พร้อมล็อกที่นั่ง และสร้าง `payment_intent`/`payment_attempt` ฝั่ง Concert
* ② Concert server ส่ง `POST /payments` พร้อมยอด THB (หน่วยบาท), วิธีจ่าย, callback/return URL, `expires_in`, metadata ของ intent/attempt และ `Idempotency-Key` ของ attempt นั้น
* ③ Card: เบราว์เซอร์ไปหน้า Hosted Checkout ของ PayMock; ข้อมูลบัตรส่งจากเบราว์เซอร์ไป PayMock โดยตรง ไม่ผ่าน Concert. PromptPay: Concert แสดง QR ที่ได้จาก PayMock; `bank_simulator_url` แสดงเฉพาะ environment `local`.
* ④ Bank Simulator เป็นหน้าเว็บจำลอง ไม่ใช่การโอนเงินจริงหรือการเชื่อมต่อกับธนาคาร. การกดยืนยันในหน้านี้ทำให้ PayMock เปลี่ยนรายการเป็น `COMPLETED`.
* ⑤ PayMock ส่ง Webhook ไป `POST /webhooks/paymock`; browser redirect กลับ Concert สำหรับ Card เป็นเพียงทางกลับหน้าเว็บ Concert จะอ่านสถานะจาก PayMock ซ้ำก่อนตัดสินผล
* ⑥ ระหว่างแสดง QR, browser ถาม `GET /bookings/{bookingId}/status` ของ Concert ทุก 3 วินาที; Concert server จะเรียก `GET /payments/{providerId}` เพื่อ sync สถานะกับ PayMock

> **Source of truth:** Concert ไม่ยืนยันการจ่ายจาก redirect หรือผลที่ browser แจ้งเอง. Webhook และการอ่านสถานะจาก PayMock (`GET /payments/{id}`) เป็นช่องทางยืนยัน; การ poll ของหน้าเว็บเรียก API ของ Concert ไม่ได้เรียก PayMock โดยตรง.

## 1.3 สรุป Endpoint

| Method | Path | ใช้เมื่อ | ต้องส่ง | ผลลัพธ์สำเร็จ | กรณีผิดพลาด |
| --- | --- | --- | --- | --- | --- |
| `GET` | `/payments` | ตรวจ health และรายการล่าสุด (Concert ปัจจุบันไม่ได้เรียก) | Bearer token | 200 JSON: service, status, chaos_mode, webhook_mode, recent[] | 401, 429, 503 |
| `POST` | `/payments` | สร้าง payment transaction | Bearer, JSON; `Idempotency-Key` optional | 201 JSON พร้อม `id`, status และ URL ตาม method | 401, 422, 429, 503 |
| `GET` | `/payments/{publicId}` | อ่านสถานะเพื่อ poll / reconcile | Bearer token | 200 JSON payment | 401, 404, 429, 503 |
| `POST` | `/payments/{publicId}/cancel` | ยกเลิกรายการที่ยัง PENDING | Bearer token; ไม่มี body | 200 พร้อม status `FAILED`, failure_code `cancelled` | 401, 404, 409, 429, 503 |
| `GET` | `/payments/{publicId}/qr.svg` | โหลด QR SVG สำหรับ PromptPay | ไม่ต้องใช้ API key | 200 `image/svg+xml` | 404 |
| `GET` | `/checkout/{publicId}` | หน้า Hosted Checkout / หน้าจำลองเดิม | Browser URL; ไม่ต้องใช้ API key | HTML | 404; Chaos mode อาจตอบ 429/503 |
| `POST` | `/payments/{publicId}` | ส่งฟอร์มบัตรจาก Hosted Checkout | Browser form + session/CSRF; ไม่ใช่ API call ของ Concert | Redirect กลับหน้า checkout/receipt | Chaos mode อาจตอบ 429/503 |
| `GET` | `/bank-simulate/{publicId}` | เปิดหน้า Mobile Banking จำลอง | Browser URL; ไม่ต้องใช้ API key | HTML | 404 |
| `POST` | `/bank-simulate/{publicId}/pay` | ยืนยันจ่ายใน Bank Simulator (สำเร็จเท่านั้น) | Browser form; ไม่ต้องใช้ Bearer token | Redirect กลับหน้า simulator | รายการที่ไม่ PENDING แสดงสถานะเดิม |

`GET /payments` และ API สร้าง/อ่าน/ยกเลิกใช้ `Authorization: Bearer <PAYMOCK_API_KEY>`. QR SVG และหน้าชำระเงินเป็น URL สำหรับ browser และไม่ใช้ API key. `GET /payments/{id}/qr.svg` และ `/bank-simulate/{id}` เป็น simulator URL ไม่ใช่ PromptPay settlement จริง.

## 1.4 Public ID

**Public ID** คือ provider transaction ID ที่ขึ้นต้นด้วย `txn_...` อยู่ในฟิลด์ `id` ของ response จาก `POST /payments`. ใช้เป็น `{publicId}` ใน path ของ GET / cancel / QR / checkout และเป็น `provider_transaction_id` ที่ Concert เก็บไว้.

## 1.5 การตั้งค่า URL

Concert แยก URL ที่ backend ใช้เรียก PayMock กับ URL ที่ browser เปิดได้:

| ค่า | Environment/config | ใช้สำหรับ |
|---|---|---|
| PayMock internal URL | `PAYMOCK_URL` | API calls จาก Concert server |
| PayMock browser URL | `PAYMOCK_PUBLIC_URL` | `checkout_url`, QR URL และ Bank Simulator ที่ browser เปิด |
| Concert webhook callback | `PAYMOCK_CALLBACK_URL` | PayMock POST ไปยัง `/webhooks/paymock` |
| API key / webhook secret | `PAYMOCK_API_KEY`, `PAYMOCK_WEBHOOK_SECRET` | Bearer auth และ HMAC; เก็บใน environment ไม่ commit secret จริง |
| Concert return URL | `APP_URL` | Browser กลับไป `/bookings/{bookingId}/payment-return`; Concert sync สถานะก่อน redirect ต่อ |

ตั้งค่า URL ภายใน Docker ให้ service ติดต่อกันได้ และตั้ง `PAYMOCK_PUBLIC_URL` ให้ browser ของผู้ใช้เข้าถึงได้. Postman ใช้ collection variable `baseUrl` เป็น URL ที่เครื่อง Postman เปิดถึงได้.

# 2. สร้างรายการชำระเงิน

`POST /payments` — สร้าง payment (PromptPay / บัตรเครดิต)

Endpoint เดียวใช้สร้างทั้งสองช่องทาง เลือกช่องทางด้วยฟิลด์ `method` ส่วนอื่น ๆ ของ request/response ใช้ร่วมกัน

## 2.1 Request Body Fields

| Field | Type | Required | ค่าที่ยอมรับ | คำอธิบาย |
| --- | --- | --- | --- | --- |
| `amount` | number | จำเป็น | min: 1 | ยอดเงิน (บาท, ทศนิยมได้) |
| `method` | string | จำเป็น | "card" หรือ "promptpay" | วิธีชำระเงิน |
| `callback_url` | string | จำเป็น | URL ที่ถูกต้อง | URL รับ Webhook จาก PayMock |
| `return_url` | string | ไม่จำเป็น | URL ที่ถูกต้อง | Gateway redirect กลับหลัง submit บัตร |
| `expires_in` | integer | ไม่จำเป็น | min: 60 (วินาที) | อายุก่อนหมดเวลา ใช้ได้ทั้งบัตรและ PromptPay (default: 600) |
| `currency` | string | ไม่จำเป็น | 3 ตัวอักษร | สกุลเงิน (default: "THB") |
| `metadata` | object | ไม่จำเป็น | JSON object | ข้อมูลเพิ่มเติม; Gateway ไม่ตรวจโครงสร้างและส่งกลับตามที่รับมา |

## 2.2 Response Fields

| Field | Type | ความหมาย |
| --- | --- | --- |
| `id` | string (txn_...) | Provider transaction ID ใช้ใน path ของ GET / cancel / QR / checkout และ correlate กับ webhook |
| `metadata` | JSON value | Optional; ข้อมูลจาก request โดยไม่ตรวจหรือแก้ไข |
| `status` | string | PENDING / COMPLETED / FAILED / EXPIRED |
| `failure_code` | string \| null | รหัสเหตุผลเมื่อล้มเหลว (ดูตาราง Failure Codes) |
| `checkout_url` | string (Card) | URL Hosted Checkout; ส่งคืนเฉพาะเมื่อ method=card |
| `qrcode_url` | string (PromptPay) | URL รูปภาพ SVG QR Code; ส่งคืนเฉพาะเมื่อ method=promptpay |
| `bank_simulator_url` | string (PromptPay) | URL หน้าจำลอง Mobile Banking; ส่งคืนเฉพาะเมื่อ method=promptpay |
| `expires_at` | ISO 8601 \| null | เวลาหมดอายุ = created_at + expires_in (นาฬิกาเซิร์ฟเวอร์) |
| `paid_at` | ISO 8601 \| null | เวลาจ่ายสำเร็จจริง (เฉพาะ COMPLETED) — ไม่มีฟิลด์ completed_at |
| `created_at` | ISO 8601 | เวลาสร้างรายการจริง (timezone Asia/Bangkok) |

## 2.3 ตัวอย่าง: PromptPay

* **Auth:** Bearer Token = `pm_test_key_concert_system_2024`
* **Headers:** (ไม่ต้องส่ง header เพิ่มเติม นอกจาก `Authorization` และ `Content-Type: application/json`)

**Request Body:**
```json
{
  "amount":       1200.00,
  "method":       "promptpay",
  "callback_url": "http://localhost:8080/webhooks/paymock",
  "expires_in":   600,
  "currency":     "THB",
  "metadata":     { "source": "concert-app", "context": { "campaign": "summer" } }
}
```

**Response Body:**
```json
{
  "id":                 "txn_01jcxyz1234567890",
  "amount":             1200.00,
  "currency":           "THB",
  "method":             "promptpay",
  "status":             "PENDING",
  "failure_code":       null,
  "expires_at":         "2026-10-13T10:10:00+07:00",
  "paid_at":            null,
  "created_at":         "2026-10-13T10:00:00+07:00",
  "qrcode_url":         "http://localhost:8081/payments/txn_01jcxyz1234567890/qr.svg",
  "bank_simulator_url": "http://localhost:8081/bank-simulate/txn_01jcxyz1234567890",
  "metadata": { "source": "concert-app", "context": { "campaign": "summer" } }
}
```

## 2.4 ตัวอย่าง: บัตรเครดิต

* **Auth:** Bearer Token = `pm_test_key_concert_system_2024`
* **Headers:**
  * `Content-Type: application/json`
  * `Idempotency-Key: 405`

**Request Body:**
```json
{
  "amount":       1200.00,
  "method":       "card",
  "callback_url": "http://localhost:8080/webhooks/paymock",
  "return_url":   "http://localhost:5000/booking/TK-260101-ABCDE",
  "expires_in":   600,
  "metadata":     { "source": "concert-app", "context": { "campaign": "summer" } }
}
```

**Response Body:**
```json
{
  "id":          "txn_01jcxyz1234567890",
  "amount":      1200.00,
  "currency":    "THB",
  "method":      "card",
  "status":      "PENDING",
  "failure_code": null,
  "expires_at":  "2026-10-13T10:10:00+07:00",
  "paid_at":     null,
  "created_at":  "2026-10-13T10:00:00+07:00",
  "checkout_url":"http://localhost:8081/checkout/txn_01jcxyz1234567890",
  "return_url":  "http://localhost:5000/booking/TK-260101-ABCDE",
  "metadata": { "source": "concert-app", "context": { "campaign": "summer" } }
}
```

## 2.5 Idempotency

`Idempotency-Key` header เป็นวิธีเดียวที่ใช้ deduplicate POST; ไม่มีการอ่าน `idempotency_key` จาก JSON body หรือ metadata. Gateway ค้นหาด้วย key อย่างเดียวและคืนรายการเดิมเมื่อพบ key ซ้ำ (ไม่ได้ตรวจว่า body เหมือนเดิม) ดังนั้นให้ใช้ key เดิมเฉพาะ retry ของ request เดิม และใช้ key ใหม่เมื่อสร้าง attempt ใหม่. หากไม่ส่ง header แต่ละครั้งจะสร้างรายการใหม่. Concert ส่ง `payment_intent_id`, `payment_attempt_id` และ `booking_ref` ผ่าน metadata; ค่าเหล่านี้เป็นข้อมูลประกอบ ไม่ใช่ idempotency key.

# 3. Endpoints อื่น ๆ

## 3.1 API สำหรับ Backend ระบบคอนเสิร์ต

### `GET /payments` — Health check

| หัวข้อ | รายละเอียด |
|---|---|
| **Auth** | Bearer Token = pm_test_key_concert_system_2024 |
| **ใช้เมื่อ** | ตรวจ health และรายการล่าสุด |
| **Response** | 200 JSON: service, status, chaos_mode, webhook_mode, recent[] |
| **Error** | 401 token ผิด; 429 / 500 / 502 / 503 เมื่อ Chaos Mode |

### `GET /payments/{publicId}` — ตรวจสถานะ (poll / reconcile)

* **Auth:** Bearer Token = `pm_test_key_concert_system_2024`
* **Headers:** — (ไม่มี)
* **Request Body:** — (ไม่มี)

**Response Body:**
```json
{
    "id": "txn_01m5pa0jrebhspq6gfn55ac0rg",
    "amount": 2200,
    "currency": "THB",
    "method": "promptpay",
    "status": "FAILED",
    "failure_code": "cancelled",
    "expires_at": "2026-10-24T06:46:46+00:00",
    "paid_at": null,
    "created_at": "2026-10-24T06:36:46+00:00",
    "return_url": null,
    "metadata": {
        "source": "postman",
        "context": {
            "attempt": "202"
        }
    },
    "qrcode_url": "http://localhost:8081/payments/txn_01m5pa0jrebhspq6gfn55ac0rg/qr.svg",
    "bank_simulator_url": "http://localhost:8081/bank-simulate/txn_01m5pa0jrebhspq6gfn55ac0rg"
}
```

| HTTP | สาเหตุ |
|---|---|
| `401` | API Key ผิด |
| `404` | ไม่พบ Payment ID นี้ |
| `503` | gateway อยู่ในโหมด down |

### `POST /payments/{publicId}/cancel` — ยกเลิกรายการที่ยัง PENDING

* **Auth:** Bearer Token = `pm_test_key_concert_system_2024`
* **Headers:** ไม่ต้องส่ง header เพิ่มเติม (นอกจาก Authorization)
* **Request Body:** — (ไม่มี)

**Response Body:**
```json
{
  "ok": true,
  "status": "FAILED",
  "failure_code": "cancelled"
}
```

* **Error:** 401(API Key ผิด), 404(ไม่พบ Payment ID), 409 (รายการ settle แล้ว),code error จาก chaos

---

## 3.2 Hosted Checkout และ Bank Simulator (Browser)

URL กลุ่มนี้เป็นหน้าสำหรับ browser ไม่ใช่ backend API ของ Concert และไม่ใช้ Bearer API key:

| Method / path | พฤติกรรมจริง |
|---|---|
| `GET /checkout/{publicId}` | สำหรับ Card แสดง Hosted Checkout ของ PayMock; เมื่อจ่ายสำเร็จ/หมดอายุจะแสดง receipt. หน้า PromptPay แบบเก่ามีอยู่ใน gateway แต่ Concert ปัจจุบันไม่ได้ใช้ |
| `POST /payments/{publicId}` | รับฟอร์ม Hosted Checkout ของ Card และใช้ `card_number` เทียบกับ magic-card rules; PayMock ไม่สร้าง payment ใหม่จากฟอร์มนี้ |
| `POST /checkout/{publicId}/retry-card` | Route สำหรับเริ่ม Card retry ผ่าน callback ภายในของ Concert; การส่งฟอร์มซ้ำบน Hosted Checkout ปัจจุบันใช้ `POST /payments/{publicId}` |
| `GET /bank-simulate/{publicId}` | แสดง K-Mock Bank Simulator; QR SVG ของ PayMock เข้ารหัส URL มายัง simulator นี้ ไม่ใช่ QR สำหรับโอนเงินจริง |
| `POST /bank-simulate/{publicId}/pay` | ยืนยันการจ่ายจำลองและเปลี่ยนสถานะเป็น `COMPLETED`; หน้าจอนี้ไม่มีปุ่ม FAILED |
| `POST /checkout/{publicId}/promptpay` | Route จำลอง PromptPay แบบเดิม รองรับ `action=pay` หรือ `action=fail`; ไม่ใช่เส้นทางที่ Concert ใช้ในปัจจุบัน |

Card form รับข้อมูลบัตรที่ browser แล้วส่งตรงไปยัง PayMock ไม่ได้ส่งผ่าน Concert. ปัจจุบันกฎจำลองใช้เฉพาะ `card_number`; expiry, CVC และชื่อบนบัตรไม่ได้ใช้ตัดสินผลใน backend.

# 4. สถานะ รหัสผิดพลาด และ Error Format

## 4.1 สถานะ Payment

| status | ความหมาย |
| --- | --- |
| `PENDING` | รอชำระเงิน |
| `COMPLETED` | จ่ายสำเร็จ |
| `FAILED` | ล้มเหลว / ถูกปฏิเสธ / ยกเลิก |
| `EXPIRED` | หมดเวลาก่อนจ่าย |

## 4.2 Failure Codes

| failure_code | ความหมาย | ระบบควรแสดงอะไร |
| --- | --- | --- |
| `card_declined` | Magic card ถูกปฏิเสธ | Hosted Checkout แสดง “บัตรถูกปฏิเสธ กรุณาลองบัตรอื่น”; Concert แสดงข้อความรวมเมื่อกลับจาก gateway |
| `insufficient_funds` | Magic card จำลองวงเงินไม่พอ | Hosted Checkout แสดง “วงเงินในบัตรไม่เพียงพอ” |
| `expired_card` | Magic card จำลองบัตรหมดอายุ | Hosted Checkout แสดง “บัตรหมดอายุ” |
| `incorrect_cvc` | Magic card จำลอง CVC ผิด (backend ตัดสินจากเลขบัตร ไม่ได้ตรวจ CVC จริง) | Hosted Checkout แสดง “รหัส CVC ไม่ถูกต้อง” |
| `processing_error` | Magic card จำลอง gateway error | Hosted Checkout แสดงข้อความระบบขัดข้อง |
| `fraud_suspected` | Magic card จำลองผลที่สงสัย fraud | Hosted Checkout แสดงข้อความให้ติดต่อผู้ให้บริการ; ไม่พบการสร้าง System Anomaly/การแจ้ง Admin จาก flow นี้ |
| `admin_forced` | Admin กดบังคับ FAILED | Hosted Checkout ใช้ข้อความ fallback ทั่วไป |
| `cancelled` | ยกเลิก payment ที่ยัง PENDING | Payment ถูกเปลี่ยนเป็น `FAILED`; เป็นการยกเลิก payment ไม่ได้ยกเลิก booking โดยตัวมันเอง |
| `payment_expired` | ค่า fallback ฝั่ง Concert เมื่อพบสถานะ EXPIRED | PayMock scheduler ส่ง `EXPIRED` โดย `failure_code` เป็น null |

## 4.3 HTTP Error Responses

| HTTP | error | สาเหตุ |
| --- | --- | --- |
| `401` | `unauthorized` | API Key ผิดหรือไม่มี |
| `404` | — | ไม่พบ `publicId` |
| `409` | `cannot_cancel` | ยกเลิกไม่ได้ เพราะรายการไม่อยู่ในสถานะ PENDING |
| `422` | `validation_error` | Request body ไม่ผ่าน validation |
| `429` | `too_many_requests` | Chaos mode = `rate_limit`; ส่ง `Retry-After: 30` |
| `503` | `service_unavailable` | Chaos mode = `down` |
| `500` | — | Internal error ที่ไม่ได้กำหนด response format เฉพาะ; `502` เป็น response ที่ Concert ใช้เมื่อสร้าง payment กับ PayMock ไม่สำเร็จ ไม่ใช่ status ที่ PayMock Chaos middleware ส่ง |

## 4.4 ตัวอย่าง Error Response

รูปแบบขึ้นกับ endpoint/status; ตัวอย่างที่กำหนดไว้:

**401 Unauthorized**
```json
{ "error": "unauthorized", "message": "Invalid or missing API key." }
```

**409 Conflict**
```json
{ "error": "cannot_cancel", "message": "Payment is already settled." }
```

**422 Validation Error**
```json
{
  "error": "validation_error",
  "details": {
    "amount": ["The amount field is required."],
    "method": ["The selected method is invalid."]
  }
}
```

**429 Rate Limited**
```http
HTTP/1.1 429 Too Many Requests
Retry-After: 30
 
{ "error": "too_many_requests", "message": "Too many requests. Please retry after 30 seconds." }
```

**503 Service Unavailable**
```json
{ "error": "service_unavailable", "message": "Gateway มีปัญหา โปรดลองอีกครั้ง" }
```

# 5. Webhook — สิ่งที่ PayMock ส่งมาหาคุณ <a id="5-webhook-สิ่งที่-paymock-ส่งมาหาคุณ"></a><a id="5-webhook--สิ่งที่-paymock-ส่งมาหาคุณ"></a>

เมื่อสถานะ payment เปลี่ยน PayMock จะ POST ไปที่ `callback_url` ที่คุณให้ไว้ ไม่มี fixed 10-second HTTP timeout; หาก delivery ล้มเหลว queue จะ retry ตาม backoff schedule (ดูหัวข้อ 5.6)

## 5.1 Headers ที่ PayMock ส่งมา

```http
POST {callback_url} HTTP/1.1
Content-Type: application/json
X-Signature: t=1728810332,v1=a3f9c2b1d8e4f7a0b5c6d9e2f1a4b7c0d3e6f9a2b5c8d1e4f7a0b3c6d9e2f5
X-Event-Id: 01JCABC9876543210ZYXWVUTS
```

| Header | ความหมาย |
| --- | --- |
| `Content-Type` | application/json เสมอ |
| `X-Signature` | ลายเซ็น HMAC-SHA256 ใช้ยืนยันว่า webhook มาจาก PayMock จริง |
| `X-Event-Id` | ULID ไม่ซ้ำของแต่ละ delivery ใช้ป้องกัน duplicate (idempotency) |

## 5.2 Webhook Body

```json
{
  "id":           "txn_01JCXYZ1234567890ABCDEFGH",
  "event":        "payment.completed",
  "amount":       1200.00,
  "currency":     "THB",
  "method":       "promptpay",
  "status":       "COMPLETED",
  "failure_code": null,
  "paid_at":      "2026-10-13T10:05:32+07:00",
  "created_at":   "2026-10-13T10:00:00+07:00",
  "metadata": { "source": "concert-app", "context": { "campaign": "summer" } }
}
```

| Field | Type | ความหมาย |
| --- | --- | --- |
| `id` | string (txn_...) | Provider transaction ID ใช้เรียก GET และ deduplicate สถานะ |
| `event` | string | ชื่อ event: payment.completed / payment.failed / payment.expired |
| `metadata` | JSON value | Optional; metadata จาก request โดยไม่ตรวจหรือแก้ไข |
| `amount` | float | ยอดเงินที่ชำระ |
| `currency` | string | สกุลเงิน เช่น THB |
| `method` | string | ช่องทางชำระเงิน: promptpay หรือ card |
| `status` | string | สถานะรายการ: COMPLETED / FAILED / EXPIRED |
| `failure_code` | string \| null | รหัสเหตุผลความล้มเหลว (มีเฉพาะสถานะ FAILED เช่น card_declined, insufficient_funds) |
| `paid_at` | ISO 8601 \| null | เวลาที่ชำระเงินสำเร็จ (มีเฉพาะสถานะ COMPLETED) |
| `created_at` | ISO 8601 | เวลาที่สร้างรายการชำระเงิน |

## 5.3 Webhook Events

| event | เมื่อไหร่ | status ใน body |
| --- | --- | --- |
| `payment.completed` | จ่ายสำเร็จ | `COMPLETED` |
| `payment.failed` | ถูกปฏิเสธ / ยกเลิก | `FAILED` |
| `payment.expired` | หมดเวลาก่อนจ่าย | `EXPIRED` |

## 5.4 การตรวจ Signature (สำคัญมาก)

ต้องตรวจก่อน process webhook ทุกครั้ง เพื่อป้องกัน Replay Attack และ Forgery

### ใครตรวจ และใครปฏิเสธ
* **Gateway ส่งข้อมูลและลายเซ็น:** PayMock ส่ง Header `X-Signature: t={timestamp},v1={hmac}` มาพร้อมกับ Webhook Payload เสมอ
* **Backend เป็นผู้ตรวจสอบลายเซ็น:** ระบบคอนเสิร์ต (Backend ของคุณ) มีหน้าที่คำนวณ HMAC-SHA256 ด้วยตัวเอง โดยใช้ Webhook Secret ที่เก็บไว้เป็นความลับ
* **กรณี Invalid Signature (ลายเซ็นปลอม):** Gateway ไม่ได้เป็นคนบอกว่า "ไม่ผ่าน" แต่ผู้ไม่ประสงค์ดีอาจส่ง Body ที่อ้างว่า status: COMPLETED เข้ามาหลอก! ฝั่ง Backend เมื่อตรวจพบว่า HMAC ไม่ตรง ต้อง "ปฏิเสธไม่ออกตั๋ว" และ "ตอบกลับ HTTP 401 Unauthorized" ด้วยตัวเอง

### ขั้นตอนการตรวจสอบในโค้ดของระบบคอนเสิร์ต
1. อ่าน `X-Signature` header แล้วแยก `t` (timestamp) และ `v1` (signature hex)
2. คำนวณ HMAC-SHA256 ด้วย raw request body (ก่อน decode JSON) ด้วย secret key ของคุณ
3. เปรียบเทียบด้วย `hash_equals()` (constant-time comparison) เพื่อป้องกัน Timing Attack
4. หากลายเซ็นถูกต้อง อัปเดตสถานะตั๋วและตอบ HTTP 200 — หากไม่ถูกต้อง ปฏิเสธไม่ออกตั๋วและตอบ HTTP 401

## 5.5 ลำดับการทำงานของ Webhook ใน Concert ปัจจุบัน

```php
$raw = $request->getContent();
if (! $paymock->verifySignature($request->header('X-Signature'), $raw)) return 401;
$payload = json_decode($raw, true);
$eventId = $request->header('X-Event-Id');
if (! is_array($payload) || ! $eventId) return 400;

// Current code inserts payment_webhook_receipt before applyResult().
// Duplicate event_id and unknown provider transaction IDs return 200.
// applyResult() locks the payment_attempt and updates payment/order state.
// A thrown processing error returns 500.
```

**ข้อแตกต่าง/ความเสี่ยงของ implementation ปัจจุบัน:** Webhook handler ใช้ payload ที่เซ็นแล้วกับ `applyResult()` โดยตรง ไม่ได้เรียก `GET /payments/{id}` เพื่อตรวจสถานะล่าสุดก่อนตัดสิน. Receipt ถูก insert ก่อน `applyResult()` และอยู่นอก transaction; ถ้า processing ล้มเหลว handler ตอบ 500 แต่ retry ที่ใช้ `X-Event-Id` เดิมจะพบ receipt แล้วตอบ duplicate 200 โดยไม่ลองประมวลผลซ้ำ. ปัจจุบัน handler ยังไม่ได้เติม `pwr_attempt_id` หรือ `processed_at`. ควรแก้ receipt lifecycle/transaction แยกต่างหากก่อนพึ่ง retry เป็น recovery.

## 5.6 Retry Policy ของ Payment Gateway

PayMock retry delivery เดิมเมื่อ receiver ตอบ non-2xx หรือ connection ล้มเหลว. Retry ใช้ `X-Event-Id` เดิม; `webhook_dup:N` สร้าง delivery แยกกันและแต่ละ delivery มี event ID ของตัวเอง. ไม่มีการรับประกันลำดับ event ระหว่าง delivery/queue worker.

| ครั้งที่ | หน่วงก่อน retry (วินาที) |
| --- | --- |
| retry 1 | 5 |
| retry 2 | 30 |
| retry 3 | 120 |
| retry 4 | 300 |
| retry 5 | 600 |
| สูงสุด | 6 ครั้ง |

## 5.7 การหมดอายุของ QR Code (payment.expired)

PayMock ใช้ `expires_in` เป็นวินาที (ค่าเริ่มต้น 600; ขั้นต่ำ 60). Scheduler เรียก `payments:expire` ทุก 10 วินาที; รายการที่ยัง PENDING และเลย `expires_at` จะเปลี่ยนเป็น EXPIRED และส่ง `payment.expired` (`failure_code`/`paid_at` เป็น null). Queue retry ตาม backoff 5, 30, 120, 300 และ 600 วินาที รวมสูงสุด 6 attempts.

Concert ตั้ง `expires_in` จากเวลาคงเหลือของ booking (โดย clamp ขั้นต่ำ 60 วินาที; booking lock ตั้งต้น 10 นาที). หากเหลือเวลาน้อยกว่า 60 วินาที PayMock transaction อาจมีอายุเกินเวลาหมดอายุ booking ได้. `GET /payments/{id}` อ่านสถานะที่บันทึกไว้และไม่สั่ง expire เอง.

QR ที่ PayMock ส่งให้ Concert เป็นภาพ QR ที่ชี้ไปยัง Bank Simulator ของ PayMock ไม่ใช่ QR PromptPay ที่โอนเงินจริงได้. หน้าจำลองจะแสดงข้อความหมดอายุเมื่อ payment เป็น EXPIRED.

### สิ่งที่ระบบคอนเสิร์ตต้องทำเมื่อได้รับ payment.expired

| ขั้นตอน | ตารางใน schema ปัจจุบัน | การเปลี่ยนแปลง |
| --- | --- | --- |
| 1. ปิดการจอง | `booking` | เปลี่ยนสถานะเป็น EXPIRED และปลดล็อกเมื่อถึง deadline |
| 2. บันทึกผลธุรกรรม | `payment_intent`, `payment_attempt` | บันทึก EXPIRED ที่ attempt; intent กลับ REQUIRES_PAYMENT_METHOD ตาม logic ปัจจุบัน |
| 3. ปลดล็อก/คืน inventory | `seat`, `seat_lock_log`, `zone_inventory` | คืนที่นั่งและ held inventory ตาม booking |
| 4. หากจ่ายสำเร็จหลังหมดอายุ/ยอดไม่ตรง | `system_anomaly` | โค้ดเรียก `LATE_PAYMENT` และ `PAYMENT_AMOUNT_MISMATCH`; แต่ whitelist ที่กำหนดไว้ก่อนหน้าระบุให้ CHECK รับเฉพาะ `PAYMENT_FRAUD_CARD_TESTING`/`SEAT_HOARDING_ABUSE` ขณะที่ schema/migration ปัจจุบันอนุญาตเพิ่มอีกสองค่า จึงยังไม่ตรง requirement และต้องตัดสินใจก่อน merge |

# 6. Flow ฝั่งระบบคอนเสิร์ต

## 6.1 Retry หลัง Timeout

1. Concert สร้าง attempt แล้วส่ง `POST /payments` พร้อม `Idempotency-Key` ของ attempt นั้น; metadata เก็บ `payment_intent_id`, `payment_attempt_id` และ `booking_ref`
2. หมดเวลา (timeout) ไม่ได้ response
3. ส่ง `POST /payments` อีกครั้งด้วย `Idempotency-Key` header เดิม
4. PayMock คืน payment เดิม (ไม่สร้างซ้ำ)
5. ใช้ผลลัพธ์เดิมสำหรับ attempt เดิม; retry หลัง FAILED/EXPIRED ต้องเป็น attempt ใหม่และใช้ key ใหม่

Concert ปัจจุบันส่ง `Idempotency-Key` จาก attempt. PayMock จะสร้างรายการใหม่ทุกครั้งที่ไม่มี key และคืนรายการเดิมเมื่อ key ซ้ำ โดยไม่ตรวจ body ว่าเหมือนกันหรือไม่.

## 6.2 Reconcile (Webhook หาย)

Reconcile ทำฝั่งระบบคอนเสิร์ตเพื่ออ่านสถานะจริงจาก PayMock (`GET /payments/{id}`) และอัปเดตฐานข้อมูลของคอนเสิร์ตเมื่อ webhook หายหรือมาช้า

## 6.3 Polling / Reconcile / Expiry ใน Concert ปัจจุบัน

* ขณะหน้า PromptPay เปิดอยู่ frontend เรียก `GET /bookings/{bookingId}/status` ทุก 3 วินาที; endpoint นี้เรียก PayMock `GET /payments/{id}` เมื่อ attempt ยัง PENDING.
* เมื่อ Card กลับจาก Hosted Checkout, `GET /bookings/{bookingId}/payment-return` เรียก PayMock เพื่อ sync ก่อนแสดงผล.
* Booking หมดอายุจากฝั่ง Concert แล้ว redirect กลับ `/booking?concert_id=...` ให้เลือกที่นั่งใหม่.
* Concert มี `payments:reconcile` scheduler ทุก 5 นาที; คำสั่งตรวจ attempt ที่ PENDING, มี `provider_transaction_id`, อายุอย่างน้อย 1 นาที และสร้างไม่เกิน 1 วัน แล้วเรียก PayMock `GET /payments/{id}`. ใช้ `withoutOverlapping`.
* Booking ที่หมดเวลาและปล่อยที่นั่งถูกตรวจทุก 1 นาทีผ่าน `Booking::releaseExpired()`; หน้าเลือกที่นั่ง/จอง/ชำระเงินยังเรียก cleanup เพิ่มได้.

# 7. การทดสอบด้วย PayMock Admin

Concert server เรียก `POST /payments`, `GET /payments/{id}`, `GET /payments/{id}/qr.svg` และ `POST /payments/{id}/cancel`. Browser ไปยัง Hosted Checkout/Bank Simulator โดยตรง. PayMock ส่ง webhook เข้า `POST /webhooks/paymock`; Card retry bridge เรียก Concert `POST /internal/paymock/card-retry`. Concert ไม่เรียก `GET /payments` และไม่ส่ง scenario header.

## 7.1 ลำดับชั้นการตัดสินใจของ PayMock

| ชั้น | Setting | เมื่อไหร่มีผล |
| --- | --- | --- |
| 1 (ใหญ่สุด) | Chaos Mode | API `/payments/*` และ `/checkout/*` รวมถึง form submit Card; ไม่ครอบ `/bank-simulate/*` หรือ QR SVG |
| 2 (รอง) | Webhook Mode | การส่ง webhook หลัง transition; global กับทุก method |

รายละเอียด Execution Hierarchy แบ่งเป็น 4 ชั้นอย่างเด็ดขาด:
* **Layer 1 — Chaos (ใหญ่สุด):** Admin `chaos_mode` ครอบ API `/payments/*` และ route `/checkout/*` (รวม submit Card) ด้วย 503, slow หรือ 429; ไม่ครอบ Bank Simulator
* **Layer 2 — Request & Idempotency:** ใช้ `Idempotency-Key` header ถ้ามี
* **Layer 3 — การชำระเงิน:** Magic Card / PromptPay confirm / cancel — ระบบคอนเสิร์ตอ้างอิงด้วย provider `id` (`txn_...`)
* **Layer 4 — Webhook (รอง):** Admin `webhook_mode` แบบ global — lost / delay / dup / bad_sig / replay

**ลำดับความสำคัญ:** Chaos Mode (inbound) > เลขบัตรวิเศษ (ผลจ่าย) > Webhook Mode (outbound)

## 7.2 Chaos Mode (ชั้น 1 — ตั้งจาก Admin Panel)

| mode | พฤติกรรม | ระบบคอนเสิร์ตควรทำ |
| --- | --- | --- |
| `normal` | ทำงานปกติ | — |
| `down` | API/Checkout ที่ครอบ middleware ตอบ 503; endpoint อื่นไม่โดน | Concert แสดงข้อความรวมเมื่อสร้างรายการไม่สำเร็จ; status polling จะลองรอบถัดไป |
| `slow:N` | หน่วง N วินาที | แสดง loading ไม่กดซ้ำ |
| `rate_limit` | API/Checkout ที่ครอบ middleware ตอบ 429 + `Retry-After: 30` | Concert แสดงข้อผิดพลาดทั่วไปตอนสร้างรายการ; status polling จะลองรอบถัดไป |

## 7.3 Webhook Mode (ชั้น 2 — ตั้งจาก Admin)

Webhook Mode เป็นค่า **global** เดียวจาก Admin และมีผลกับทุก method. `webhook_delay:N` มีใน code แต่ไม่มีตัวเลือกใน Admin dropdown. `webhook_dup:N` สร้าง delivery หลายรายการที่มี event ID แยกกัน; ไม่มีการรับประกันลำดับ. Concert ไม่ต้องส่ง scenario/header.

| Scenario | สิ่งที่ Gateway ส่งมา | สิ่งที่ Backend ต้องตอบ | ผลต่อตั๋วคอนเสิร์ต | การรับมือ / วัตถุประสงค์ |
| --- | --- | --- | --- | --- |
| `normal` | ส่ง Webhook พร้อม Signature ถูกต้อง | 2xx เมื่อ Concert รับ | Concert ใช้ webhook หรือ poll/return เพื่อ sync | กรณีปกติ |
| `webhook_lost` | ไม่สร้าง/ส่ง delivery | ไม่ได้รับ | Concert อาจ sync ผ่าน status poll/return หรือ `payments:reconcile` ทุก 5 นาที | ทดสอบ recovery เมื่อ webhook หาย |
| `webhook_delay:N` | Queue หน่วง N วินาที (code รองรับ แต่ Admin UI ไม่มีตัวเลือก) | 2xx เมื่อ Concert รับ | Poll/return อาจ sync ก่อน webhook | ทดสอบ race ระหว่าง webhook กับ poll |
| `webhook_dup:N` | สร้าง delivery แยก N รายการพร้อม event ID แยกกัน | 2xx ต่อ delivery | State transition ต้อง idempotent | ไม่ใช่ event_id เดิมซ้ำ; ทดสอบ receipt dedup และ transition lock |
| `webhook_bad_sig` | ส่ง HMAC ผิด | Concert ปัจจุบันตอบ 401; PayMock retry | Poll/return อาจ sync สถานะจาก PayMock | ทดสอบ signature rejection และ recovery |
| `webhook_replay` | ใช้ timestamp เก่ากว่า 1 ชั่วโมง | Concert ปัจจุบันปฏิเสธ timestamp เก่า | Poll/return อาจ sync สถานะจาก PayMock | ทดสอบ replay window; retry ยังคงใช้ timestamp เก่า |

### รายละเอียดเชิงลึกของแต่ละ Scenario

#### 1) `webhook_lost` — Webhook สูญหายระหว่างทาง
* **พฤติกรรม:** PayMock ไม่สร้าง/ส่ง webhook delivery; payment ใน PayMock ยังคงสถานะล่าสุด
* **ผลกระทบ:** หากไม่มี browser poll/return ที่กำลังทำงาน สถานะ Concert จะยังรอจน reconcile job ทำงาน.
* **วิธี sync ปัจจุบัน:** หน้า QR เรียก Concert status endpoint ซึ่ง sync PayMock ทุก 3 วินาที; Card return sync ก่อน redirect; `payments:reconcile` ไล่ sync ทุก 5 นาที.

#### 2) `webhook_delay:N` — หน่วงเวลาส่ง Webhook
* **พฤติกรรม:** PayMock queue หน่วง delivery ตาม N วินาที; code รองรับ แต่ Admin dashboard ไม่มีตัวเลือกนี้
* **สิ่งที่ Backend ทำปัจจุบัน:** หน้า QR อาจ sync สถานะผ่าน `GET /payments/{id}` ก่อน webhook มาถึง; Card return ก็ sync ก่อนแสดงผล. ดังนั้น order/ticket อาจเปลี่ยนก่อน delivery จะถูกส่งถึง webhook handler.

#### 3) `webhook_dup:N` — ส่ง Webhook ซ้ำหลายครั้ง
* **พฤติกรรม:** PayMock สร้าง delivery แยก N รายการ แต่ละรายการมี `X-Event-Id` ของตัวเอง; retry ของ delivery เดียวกันใช้ event ID เดิม.
* **สิ่งที่ Backend ต้องทำ:** กันซ้ำทั้งระดับ event ID และระดับสถานะ attempt/order/ticket เพราะ delivery คนละ event ID ยังอาจอ้าง transaction เดียวกัน.

#### 4) `webhook_bad_sig` — ลายเซ็นไม่ถูกต้อง
* **พฤติกรรม:** Payload ของ event ยังคงเป็นสถานะจริงของ payment แต่ PayMock ส่ง `X-Signature` เป็นค่า `0` ซ้ำ 64 ตัว
* **การตรวจสอบ:** Backend ต้องนำ Secret Key มาคำนวณ HMAC-SHA256 ด้วยตัวเอง เมื่อพบว่าไม่ตรงกัน ต้องสั่ง "ไม่ให้ผ่าน"
* **สิ่งที่ Backend ต้องทำ:** ตอบกลับ HTTP 401 Unauthorized ทันที และ **ห้ามอัปเดตสถานะตั๋วเป็น PAID โดยเด็ดขาด**

#### 5) `webhook_replay` — Timestamp เก่า
PayMock เซ็นด้วย timestamp เก่ากว่า 1 ชั่วโมง. Concert ตั้ง tolerance 300 วินาที จึงปฏิเสธ; PayMock จะ retry delivery ด้วย timestamp เก่าเดิม.

## 7.4 Magic Card Numbers

ใช้ที่ Hosted Checkout เมื่อเลือก method = `card`. ผลจำลองตัดสินจากเลขบัตร; วันหมดอายุ/CVC ที่กรอกไม่ได้ถูกตรวจใน backend (browser ยังตรวจรูปแบบพื้นฐาน). เลข 0069 จำลองบัตรหมดอายุ.

| หมายเลขบัตร | ผล | failure_code | ระบบควรทำ |
| --- | --- | --- | --- |
| `4242 4242 4242 4242` | COMPLETED | — | ออกตั๋ว seat → SOLD |
| `4000 0000 0000 0002` | FAILED | `card_declined` | แจ้งผู้ใช้ ให้ลองบัตรอื่น |
| `4000 0000 0000 9995` | FAILED | `insufficient_funds` | แจ้งวงเงินไม่พอ |
| `4000 0000 0000 0069` | FAILED | `expired_card` | แจ้งบัตรหมดอายุ |
| `4000 0000 0000 0127` | FAILED | `incorrect_cvc` | แจ้ง CVC ผิด |
| `4000 0000 0000 0119` | FAILED | `processing_error` | แจ้งระบบขัดข้อง ลองใหม่ |
| `4100 0000 0000 0019` | FAILED | `fraud_suspected` | Hosted Checkout แสดงคำแนะนำติดต่อผู้ให้บริการ; ไม่พบการสร้าง anomaly/แจ้ง Admin จาก Concert flow |

### ความครอบคลุมหน้าจอและข้อความแจ้งผู้ใช้ (ผลตรวจปัจจุบัน)

| กรณี | Card Hosted Checkout | Concert | Bank Simulator (PromptPay) |
|---|---|---|---|
| Magic card FAILED | แสดงเหตุผลตาม failure_code และเปิดให้ลองบัตรใหม่; attempt ใหม่เกิดผ่าน retry bridge | ถ้ากลับเข้า Concert จะแสดงข้อความรวม ไม่ได้ส่งรายละเอียด failure_code | ไม่เกี่ยว |
| Admin `down` / `rate_limit` / `slow` | มีผลกับ Checkout/API; หน้า gateway อาจแสดง error/loading | ตอนสร้าง payment แสดงข้อความทั่วไป; poll ที่ผิดพลาดเงียบและลองใหม่รอบถัดไป | ไม่ครอบ `/bank-simulate/*` |
| Webhook lost/delay/dup/bad_sig/replay | Receipt แสดงผลฝั่ง PayMock; webhook error ไม่แสดงให้ผู้ใช้ | QR modal poll ทุก 3 วินาที; Card return sync; FAILED ใน QR แสดงข้อความทั่วไป | แสดง success/expired แต่ไม่มีข้อความ FAILED จาก Admin transition |
| หมดอายุ | Checkout แสดง receipt หมดอายุ | Booking ที่ EXPIRED ส่งผู้ใช้กลับหน้าเลือกที่นั่ง | แสดงข้อความหมดอายุ แต่ไม่มีปุ่มกลับไป Concert โดยตรง |

Admin dashboard มีปุ่มบังคับ `COMPLETED`/`FAILED`; แม้ controller รับ `EXPIRED` แต่ไม่มีปุ่มดังกล่าวใน dashboard. หน้า Bank Simulator มีแต่ปุ่มจำลองจ่ายสำเร็จ. การจำลอง PromptPay FAILED มีในหน้าเก่า `/checkout/{id}` แต่ Concert ปัจจุบันไม่ได้ใช้หน้านั้น.
