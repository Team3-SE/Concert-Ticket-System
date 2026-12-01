/**
 * realtime.js
 * ตัวเชื่อม Real-time ของทุกหน้า (Laravel Echo + Reverb) ใช้ร่วมกันทั้งฝั่ง User และหลังบ้าน
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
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
 */

const FALLBACK_POLL_MS = 5000;
const SAFETY_POLL_MS = 30000;
const DEBOUNCE_MS = 150;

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
 * connect(options)
 * ฟังช่องที่ต้องการ แล้วเรียก onSignal เมื่อมีอะไรเปลี่ยน
 *
 * @param Object options channel (ชื่อช่อง), isPrivate (ช่อง private ไหม), events (ชื่อ event ที่ฟัง), onSignal (ฟังก์ชันดึงข้อมูลใหม่)
 * @return Object { stop() } สำหรับหยุดฟัง
 */
function connect({ channel, isPrivate = false, events = [], onSignal }) {
    let timer = null;
    let connected = false;

    const signal = () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!document.hidden) {
                onSignal();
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
            onSignal();
        }
    }, FALLBACK_POLL_MS);

    const safetyTimer = setInterval(() => {
        if (connected && !document.hidden) {
            onSignal();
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
