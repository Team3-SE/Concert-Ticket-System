/**
 * realtime.js
 * ตัวเชื่อม Real-time ของทุกหน้า (Laravel Echo + Reverb) ใช้ร่วมกันทั้งฝั่ง User และหลังบ้าน
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 15/12/2569 67160292 ธีรเมธ พลสาย
 */

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/*
 * หลักการ:
 * - event ที่ส่งมาเป็นแค่ "สัญญาณว่ามีอะไรเปลี่ยน" แล้วหน้าเว็บดึงข้อมูลล่าสุดจากเซิร์ฟเวอร์ใหม่ (รวมสัญญาณถี่ ๆ เป็นครั้งเดียว)
 *   ข้อมูลจึงตรงกับฐานข้อมูลเสมอ แม้พลาดบาง event ไประหว่างเน็ตหลุด
 * - ถ้าเชื่อม WebSocket ไม่ได้ (ไม่มี key, Reverb ไม่ทำงาน, เน็ตหลุด) จะรอ reconnect RECONNECT_WAIT_MS (10 วินาที)
 *   ถ้ายังไม่สำเร็จจึงเปิด polling fallback และเมื่อเชื่อมกลับได้จะดึงข้อมูลใหม่ทันที
 * - เมื่อ WebSocket ปกติ ยังดึงซ้ำตามช่วง "ปกติ" เพื่อรับการเปลี่ยนแปลงที่เกิดตามเวลา (เช่น ล็อกที่นั่งหมดอายุ)
 * - ช่วง polling เป็นค่ากลางตามประเภทข้อมูล (POLL_PROFILES): seat 30/3 วินาที, checkout 10/3, dashboard 10/5 (ปกติ/fallback)
 * - ทุก event แนบ sequence ต่อ channel: ถ้าไม่ต่อเนื่อง (ขาด/ย้อน) จะดึงข้อมูลจริงใหม่ 1 ครั้ง (debounce 500 ms)
 * - หยุด polling เมื่อแท็บถูกซ่อน และเมื่อกลับมาแล้วข้อมูลเก่าเกิน STALE_MS (5 วินาที) จะดึงใหม่
 * - ถ้าดึงข้อมูลไม่สำเร็จ (onSignal โยน error/reject) จะลองใหม่แบบ backoff 1 → 2 → 4 → 8 → 30 วินาที (สุ่มเพิ่ม/ลด ±20%)
 *   สูงสุด MAX_RETRIES ครั้ง แล้วแสดงแถบแจ้งว่าการเชื่อมต่อมีปัญหา และหยุดลองถี่ ๆ (การดึงตามรอบปกติยังทำงานต่อ
 *   เมื่อสำเร็จอีกครั้งแถบจะหายเอง)
 */

const DEBOUNCE_MS = 150;
const GAP_DEBOUNCE_MS = 500;
const RECONNECT_WAIT_MS = 10000;
const STALE_MS = 5000;

// ช่วง polling กลาง (มิลลิวินาที): normal = WebSocket ปกติ, fallback = WebSocket หลุดเกิน RECONNECT_WAIT_MS
const POLL_PROFILES = {
    seat: { normal: 30000, fallback: 3000 },        // Seat Map / จำนวนที่นั่งว่าง (GA)
    checkout: { normal: 10000, fallback: 3000 },    // หน้ารอชำระเงิน
    dashboard: { normal: 10000, fallback: 5000 },   // Dashboard / Staff
};
const BACKOFF_MS = [1000, 2000, 4000, 8000, 30000];
const MAX_RETRIES = BACKOFF_MS.length;
const JITTER = 0.2;
const BANNER_ID = 'realtime-connection-banner';

let echoInstance = null;
let serverOffsetMs = 0;   // เวลาเซิร์ฟเวอร์ลบเวลาเครื่อง (อัปเดตจาก server_time ของ event)

/**
 * getEcho()
 * สร้าง Echo ครั้งเดียวต่อหน้า โดยใช้ host/port ของหน้าปัจจุบัน (nginx ส่งต่อ /app ไปที่ Reverb)
 *
 * @return Echo|null ตัวเชื่อม หรือ null ถ้าไม่ได้ตั้งค่า key
 */
function getEcho() {
    if (echoInstance) {
        return echoInstance;
    }

    const key = document.querySelector('meta[name="realtime-key"]')?.content;
    if (!key) {
        return null;
    }

    const secure = window.location.protocol === 'https:';
    const port = Number(window.location.port) || (secure ? 443 : 80);

    window.Pusher = Pusher;
    try {
        echoInstance = new Echo({
            broadcaster: 'reverb',
            key,
            wsHost: window.location.hostname,
            wsPort: port,
            wssPort: port,
            forceTLS: secure,
            enabledTransports: ['ws', 'wss'],
            authEndpoint: '/broadcasting/auth',
            auth: {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
            },
        });
    } catch (error) {
        console.error('Realtime connection could not be created.', error);
        echoInstance = null;
    }

    return echoInstance;
}

/**
 * backoffDelay(attempt)
 * เวลารอก่อนลองใหม่ครั้งที่ attempt (เริ่มที่ 0) พร้อมสุ่ม ±JITTER กันหลายหน้าลองพร้อมกัน
 *
 * @param Number attempt ลำดับการลองใหม่ เริ่มที่ 0
 * @return Number มิลลิวินาที
 */
function backoffDelay(attempt) {
    const base = BACKOFF_MS[Math.min(attempt, BACKOFF_MS.length - 1)];
    return Math.round(base * (1 + (Math.random() * 2 - 1) * JITTER));
}

/**
 * showConnectionProblem(show)
 * แสดง/ซ่อนแถบแจ้งว่าดึงข้อมูลล่าสุดไม่ได้ และส่ง event "concert:realtime-status" ให้หน้าอื่นใช้ต่อได้
 *
 * @param Boolean show true = มีปัญหา
 * @return void
 */
function showConnectionProblem(show) {
    let banner = document.getElementById(BANNER_ID);

    if (show && !banner) {
        banner = document.createElement('div');
        banner.id = BANNER_ID;
        banner.setAttribute('role', 'status');
        banner.textContent = 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ ข้อมูลที่แสดงอาจไม่ใช่ล่าสุด ระบบจะลองใหม่ให้อัตโนมัติ';
        banner.style.cssText = 'position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:9999;max-width:90vw;'
            + 'padding:10px 16px;border-radius:8px;background:#7a1f1f;color:#fff;font-size:14px;box-shadow:0 2px 8px rgba(0,0,0,.3);';
        document.body.appendChild(banner);
    } else if (!show && banner) {
        banner.remove();
    }

    window.dispatchEvent(new CustomEvent('concert:realtime-status', { detail: { ok: !show } }));
}

/**
 * connect(options)
 * ฟังช่องที่ต้องการ แล้วเรียก onSignal เมื่อมีอะไรเปลี่ยน
 *
 * @param Object options channels ([{ name, isPrivate, events }] ฟังได้หลายช่อง) หรือ channel/isPrivate/events สำหรับช่องเดียว,
 *                       profile (seat | checkout | dashboard กำหนดช่วง polling), onSignal (ฟังก์ชันดึงข้อมูลใหม่
 *                       ต้องโยน error/reject เมื่อดึงไม่สำเร็จ เพื่อให้ลองใหม่แบบ backoff)
 * @return Object { stop() } สำหรับหยุดฟัง
 */
function connect({ channels = null, channel = null, isPrivate = false, events = [], profile = 'seat', onSignal }) {
    const list = channels ?? (channel ? [{ name: channel, isPrivate, events }] : []);
    const polling = POLL_PROFILES[profile] ?? POLL_PROFILES.seat;

    let timer = null;
    let retryTimer = null;
    let retryCount = 0;
    let connected = false;
    let disconnectedSince = Date.now();
    let lastFetchAt = 0;
    let problemShown = false;
    let stopped = false;
    const lastSequence = {};

    // เรียก onSignal แล้วจัดการผล: สำเร็จ = ล้างตัวนับและแถบแจ้งปัญหา, ล้มเหลว = นัดลองใหม่แบบ backoff
    const run = async () => {
        clearTimeout(retryTimer);
        try {
            await onSignal();
            lastFetchAt = Date.now();
            retryCount = 0;
            if (problemShown) {
                problemShown = false;
                showConnectionProblem(false);
            }
        } catch (error) {
            if (retryCount >= MAX_RETRIES) {
                if (!problemShown) {
                    problemShown = true;
                    showConnectionProblem(true);
                }
                return;   // ลองครบแล้ว: รอการดึงตามรอบปกติหรือเมื่อมี event ใหม่
            }

            retryTimer = setTimeout(() => {
                if (!document.hidden) {
                    run();
                }
            }, backoffDelay(retryCount));
            retryCount += 1;
        }
    };

    const signal = (delay = DEBOUNCE_MS) => {
        if (stopped) {
            return;   // หยุดฟังแล้ว (เช่น ปิด popup): ไม่ดึงข้อมูลอีก
        }
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!document.hidden && !stopped) {
                run();
            }
        }, delay);
    };

    // รับ event: บันทึกเวลาเซิร์ฟเวอร์ และตรวจ sequence ของช่องนั้น (ขาด/ย้อน = ดึงข้อมูลจริงใหม่ debounce 500 ms)
    const onEvent = (channelName) => (payload) => {
        if (payload?.server_time) {
            serverOffsetMs = Date.parse(payload.server_time) - Date.now();
        }

        const sequence = Number(payload?.sequence);
        let delay = DEBOUNCE_MS;
        if (Number.isFinite(sequence) && payload?.sequence !== null) {
            const previous = lastSequence[channelName];
            if (previous !== undefined && sequence !== previous + 1) {
                delay = GAP_DEBOUNCE_MS;
            }
            lastSequence[channelName] = sequence;
        }

        signal(delay);
    };

    const echo = getEcho();
    const subscribed = [];
    let pusher = null;
    let onStateChange = null;

    if (echo) {
        list.forEach(({ name, isPrivate: priv = false, events: names = [] }) => {
            const subscription = priv ? echo.private(name) : echo.channel(name);
            names.forEach((eventName) => subscription.listen(`.${eventName}`, onEvent(name)));
            subscribed.push(name);
        });

        pusher = echo.connector?.pusher ?? null;
        if (pusher?.connection) {
            onStateChange = ({ current }) => {
                const nowConnected = current === 'connected';
                if (nowConnected && !connected) {
                    // เชื่อมได้/เชื่อมกลับได้: ดึงข้อมูลจริง 1 ครั้งก่อนกลับไปรับ event ต่อ (ลำดับ event ขาดช่วงจึงเริ่มนับใหม่)
                    Object.keys(lastSequence).forEach((key) => delete lastSequence[key]);
                    signal();
                }
                if (!nowConnected && connected) {
                    disconnectedSince = Date.now();
                }
                connected = nowConnected;
            };
            pusher.connection.bind('state_change', onStateChange);
            connected = pusher.connection.state === 'connected';
        }
    } else {
        disconnectedSince = 0;   // ไม่มี WebSocket เลย: ไม่ต้องรอ reconnect ใช้ polling fallback ทันที
    }

    const pollTimer = setInterval(() => {
        // ไม่ได้เชื่อม WebSocket เกิน RECONNECT_WAIT_MS: ดึงถี่ ๆ แทน
        if (!connected && !document.hidden && Date.now() - disconnectedSince >= RECONNECT_WAIT_MS) {
            run();
        }
    }, polling.fallback);

    const safetyTimer = setInterval(() => {
        if (connected && !document.hidden) {
            run();
        }
    }, polling.normal);

    // กลับมาเปิดแท็บ: ดึงใหม่ถ้าข้อมูลเก่าเกิน STALE_MS
    const onVisible = () => {
        if (!document.hidden && Date.now() - lastFetchAt > STALE_MS) {
            signal();
        }
    };
    document.addEventListener('visibilitychange', onVisible);

    return {
        stop() {
            stopped = true;
            clearTimeout(timer);
            clearTimeout(retryTimer);
            clearInterval(pollTimer);
            clearInterval(safetyTimer);
            document.removeEventListener('visibilitychange', onVisible);
            if (echo) {
                subscribed.forEach((name) => echo.leave(name));
            }
            if (pusher?.connection && onStateChange) {
                pusher.connection.unbind('state_change', onStateChange);
            }
        },
    };
}

/**
 * serverNow()
 * เวลาปัจจุบันตามเซิร์ฟเวอร์ (มิลลิวินาที) คำนวณจาก server_time ของ event ล่าสุด ใช้ปรับตัวนับถอยหลัง
 *
 * @return Number มิลลิวินาที
 */
function serverNow() {
    return Date.now() + serverOffsetMs;
}

window.ConcertRealtime = { connect, serverNow };

export { connect, serverNow };
