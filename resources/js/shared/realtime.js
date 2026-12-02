/**
 * realtime.js
 * ตัวเชื่อม Real-time ของทุกหน้า (Laravel Echo + Reverb) ใช้ร่วมกันทั้งฝั่ง User และหลังบ้าน
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย (backoff เมื่อดึงข้อมูลไม่สำเร็จ)
 */

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/*
 * หลักการ:
 * - event ที่ส่งมาเป็นแค่ "สัญญาณว่ามีอะไรเปลี่ยน" แล้วหน้าเว็บดึงข้อมูลล่าสุดจากเซิร์ฟเวอร์ใหม่ (รวมสัญญาณถี่ ๆ เป็นครั้งเดียว)
 *   ข้อมูลจึงตรงกับฐานข้อมูลเสมอ แม้พลาดบาง event ไประหว่างเน็ตหลุด
 * - ถ้าเชื่อม WebSocket ไม่ได้ (ไม่มี key, Reverb ไม่ทำงาน, เน็ตหลุด) จะดึงข้อมูลซ้ำทุก FALLBACK_POLL_MS แทน
 *   และเมื่อเชื่อมกลับได้จะดึงข้อมูลใหม่ทันที
 * - เมื่อ WebSocket ปกติ ยังดึงซ้ำทุก SAFETY_POLL_MS เพื่อรับการเปลี่ยนแปลงที่เกิดตามเวลา (เช่น ล็อกที่นั่งหมดอายุ)
 * - ถ้าดึงข้อมูลไม่สำเร็จ (onSignal โยน error/reject) จะลองใหม่แบบ backoff 1 → 2 → 4 → 8 → 30 วินาที (สุ่มเพิ่ม/ลด ±20%)
 *   สูงสุด MAX_RETRIES ครั้ง แล้วแสดงแถบแจ้งว่าการเชื่อมต่อมีปัญหา และหยุดลองถี่ ๆ (การดึงตามรอบปกติยังทำงานต่อ
 *   เมื่อสำเร็จอีกครั้งแถบจะหายเอง)
 */

const FALLBACK_POLL_MS = 5000;
const SAFETY_POLL_MS = 30000;
const DEBOUNCE_MS = 150;
const BACKOFF_MS = [1000, 2000, 4000, 8000, 30000];
const MAX_RETRIES = BACKOFF_MS.length;
const JITTER = 0.2;
const BANNER_ID = 'realtime-connection-banner';

let echoInstance = null;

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
 * @param Object options channel (ชื่อช่อง), isPrivate (ช่อง private ไหม), events (ชื่อ event ที่ฟัง),
 *                       onSignal (ฟังก์ชันดึงข้อมูลใหม่ ต้องโยน error/reject เมื่อดึงไม่สำเร็จ เพื่อให้ลองใหม่แบบ backoff)
 * @return Object { stop() } สำหรับหยุดฟัง
 */
function connect({ channel, isPrivate = false, events = [], onSignal }) {
    let timer = null;
    let retryTimer = null;
    let retryCount = 0;
    let connected = false;
    let problemShown = false;

    // เรียก onSignal แล้วจัดการผล: สำเร็จ = ล้างตัวนับและแถบแจ้งปัญหา, ล้มเหลว = นัดลองใหม่แบบ backoff
    const run = async () => {
        clearTimeout(retryTimer);
        try {
            await onSignal();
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

    const signal = () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!document.hidden) {
                run();
            }
        }, DEBOUNCE_MS);
    };

    const echo = getEcho();
    let subscription = null;

    if (echo) {
        subscription = isPrivate ? echo.private(channel) : echo.channel(channel);
        events.forEach((name) => subscription.listen(`.${name}`, signal));

        const pusher = echo.connector?.pusher;
        if (pusher?.connection) {
            pusher.connection.bind('state_change', ({ current }) => {
                const nowConnected = current === 'connected';
                if (nowConnected && !connected) {
                    signal();   // เชื่อมได้/เชื่อมกลับได้ ดึงข้อมูลใหม่กันพลาด event
                }
                connected = nowConnected;
            });
            connected = pusher.connection.state === 'connected';
        }
    }

    const pollTimer = setInterval(() => {
        // ไม่ได้เชื่อม WebSocket: ดึงถี่ ๆ แทน
        if (!connected && !document.hidden) {
            run();
        }
    }, FALLBACK_POLL_MS);

    const safetyTimer = setInterval(() => {
        if (connected && !document.hidden) {
            run();
        }
    }, SAFETY_POLL_MS);

    // กลับมาเปิดแท็บ: ดึงข้อมูลใหม่ทันที
    const onVisible = () => {
        if (!document.hidden) {
            signal();
        }
    };
    document.addEventListener('visibilitychange', onVisible);

    return {
        stop() {
            clearTimeout(timer);
            clearTimeout(retryTimer);
            clearInterval(pollTimer);
            clearInterval(safetyTimer);
            document.removeEventListener('visibilitychange', onVisible);
            if (echo && subscription) {
                echo.leave(channel);
            }
        },
    };
}

window.ConcertRealtime = { connect };

export { connect };
