/**
 * barrier-coordinator.js
 * เซิร์ฟเวอร์ HTTP "gate" สำหรับทำ Synchronization Barrier ร่วมกับ k6
 * ใช้เพื่อให้ทุก VU ปล่อย request พร้อมกันจริง (k6 Open Source ไม่มี barrier ในตัว)
 *
 * วิธีการ:
 *   1. รันคู่กับ k6: node barrier-coordinator.js
 *   2. รัน k6 โดยระบุ --env BARRIER_URL=http://localhost:8090/gate
 *   3. แต่ละ VU จะ POST ไปที่ /gate เซิร์ฟเวอร์จะค้างการตอบไว้
 *      จนกว่าจะมีลูกค้าครบตามจำนวนที่กำหนด จากนั้นจะตอบ 200 ให้ทุกคนพร้อมกัน
 *
 * Author : 67160300 มนพัทธ์
 * Created : 17/12/2569
 * Updated : 17/12/2569 67160300 มนพัทธ์
 */

/* ========================================================================
   ค่าคงที่สำหรับการกำหนดค่าเซิร์ฟเวอร์
   ======================================================================== */
const DEFAULT_PORT = 8090;
const DEFAULT_TIMEOUT_MS = 20000;
const HEALTH_PATH = '/health';
const GATE_PATH = '/gate';
const HTTP_OK = 200;
const HTTP_NO_CONTENT = 204;
const HTTP_NOT_FOUND = 404;

const port = parseInt(process.env.PORT || String(DEFAULT_PORT), 10);
const requiredClients =
  process.env.REQUIRED && process.env.REQUIRED !== ''
    ? parseInt(process.env.REQUIRED, 10)
    : 0;
const timeoutMs =
  process.env.TIMEOUT_MS && process.env.TIMEOUT_MS !== ''
    ? parseInt(process.env.TIMEOUT_MS, 10)
    : DEFAULT_TIMEOUT_MS;

/* ========================================================================
   สถานะของ Gate ปัจจุบัน
   ======================================================================== */
let gate = null;

/**
 * startNewGate()
 * เริ่มต้น gate รอบใหม่
 *
 * @returns {void}
 */
function startNewGate() {
  gate = {
    count: 0,
    responders: [],
    timer: null,
  };
}

/**
 * releaseAll()
 * ปล่อยลูกค้าที่รออยู่ทั้งหมดพร้อมกัน แล้วรีเซ็ต gate
 *
 * @returns {void}
 */
function releaseAll() {
  if (!gate) {
    return;
  }

  if (gate.timer) {
    clearTimeout(gate.timer);
    gate.timer = null;
  }

  const responders = gate.responders;
  gate = null;

  responders.forEach((response) => {
    try {
      if (!response.writableEnded) {
        response.writeHead(HTTP_OK, { 'Content-Type': 'application/json' });
        response.end(
          JSON.stringify({ ok: true, releasedAt: Date.now() })
        );
      }
    } catch (error) {
      // responder อาจถูกปิดไปแล้ว ไม่ต้องทำอะไร
    }
  });
}

/* ========================================================================
   ตัวจัดการคำขอ HTTP
   ======================================================================== */

/**
 * onGateRequest(request, response)
 * จัดการคำขอ POST ไปที่ /gate เพื่อรอ barrier
 *
 * @param {Object} request オブジェกต์คำขอ HTTP
 * @param {Object} response オブジェกต์คำตอบ HTTP
 * @returns {void}
 */
function onGateRequest(request, response) {
  let body = '';
  request.on('data', (chunk) => {
    body += chunk;
  });

  request.on('end', () => {
    let payload = {};
    try {
      payload = JSON.parse(body || '{}');
    } catch (error) {
      payload = {};
    }

    if (!gate) {
      startNewGate();
    }

    const maxNeeded = requiredClients > 0 ? requiredClients : 1;
    gate.count += 1;
    gate.responders.push(response);

    if (!gate.timer) {
      gate.timer = setTimeout(() => {
        console.log(
          `[coordinator] gate timeout — release ${
            gate.responders.length
          } client(s) after ${timeoutMs}ms`
        );
        releaseAll();
        startNewGate();
      }, timeoutMs);
    }

    if (gate.count >= maxNeeded) {
      console.log(
        `[coordinator] gate released ${gate.count} client(s) (tag=${
          payload.tag || '-'
        })`
      );
      releaseAll();
      startNewGate();
    }
  });
}

/**
 * handleRequest(request, response)
 * ตัวจัดการคำขอ HTTP หลักของเซิร์ฟเวอร์
 *
 * @param {Object} request オブジェกต์คำขอ HTTP
 * @param {Object} response オブジェกต์คำตอบ HTTP
 * @returns {void}
 */
function handleRequest(request, response) {
  /* --- Start: ตั้งค่า CORS header --- */
  response.setHeader('Access-Control-Allow-Origin', '*');
  response.setHeader('Access-Control-Allow-Methods', 'POST, OPTIONS');
  response.setHeader('Access-Control-Allow-Headers', 'Content-Type');
  /* --- End: ตั้งค่า CORS header --- */

  /* --- Start: จัดการ preflight OPTIONS --- */
  if (request.method === 'OPTIONS') {
    response.writeHead(HTTP_NO_CONTENT);
    response.end();
    return;
  }
  /* --- End: จัดการ preflight OPTIONS --- */

  /* --- Start: เส้นทาง /gate (POST) --- */
  if (request.url === GATE_PATH && request.method === 'POST') {
    onGateRequest(request, response);
    return;
  }
  /* --- End: เส้นทาง /gate (POST) --- */

  /* --- Start: เส้นทาง /health (GET) --- */
  if (request.url === HEALTH_PATH && request.method === 'GET') {
    response.writeHead(HTTP_OK, { 'Content-Type': 'application/json' });
    response.end(
      JSON.stringify({ ok: true, waiting: gate ? gate.count : 0 })
    );
    return;
  }
  /* --- End: เส้นทาง /health (GET) --- */

  /* --- Start: เส้นทางที่ไม่พบ --- */
  response.writeHead(HTTP_NOT_FOUND, { 'Content-Type': 'application/json' });
  response.end(JSON.stringify({ ok: false, error: 'not found' }));
  /* --- End: เส้นทางที่ไม่พบ --- */
}

/* ========================================================================
   เริ่มต้นเซิร์ฟเวอร์
   ======================================================================== */
const server = require('http').createServer(handleRequest);

server.listen(port, () => {
  console.log(
    `[coordinator] listening on http://localhost:${port}${GATE_PATH} ` +
      `(REQUIRED=${requiredClients || 'auto'}, timeout=${timeoutMs}ms)`
  );
});

/* ========================================================================
   จัดการสัญญาณปิดโปรแกรม
   ======================================================================== */
process.on('SIGINT', () => {
  console.log('\n[coordinator] shutting down');
  if (gate && gate.timer) {
    clearTimeout(gate.timer);
  }
  server.close();
  process.exit(0);
});
