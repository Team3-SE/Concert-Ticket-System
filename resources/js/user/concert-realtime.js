/**
 * concert-realtime.js
 * อัปเดตตารางโซน "ที่นั่งว่าง" ในหน้ารายละเอียดคอนเสิร์ตและหน้าจองแบบ Real-time
 * และส่งข้อมูลล่าสุดต่อให้ผังที่นั่งในหน้าจอง (event "concert:snapshot" บน window)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 01/12/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย (โยน error เมื่อดึงไม่สำเร็จ ให้ตัวเชื่อมลองใหม่แบบ backoff)
 * Updated : 02/12/2569 67160292 ธีรเมธ พลสาย (ฟังช่องรายโซน concert.{id}.zones.{zoneId})
 */

import { connect } from '../shared/realtime.js';

const SOLD_OUT_CLASS = 'bg-[#E6483C]';
const LOW_CLASS = 'bg-[#E79B1F]';
const OK_CLASS = 'bg-[#1FA855]';

/**
 * applyZoneBadge(row, seats)
 * ปรับตัวเลขและสีป้ายที่ว่างของโซนหนึ่งแถว (แดง = หมด, เหลือง = เหลือไม่เกิน 30%, เขียว = ที่เหลือ)
 *
 * @param HTMLElement row แถวของโซนในตาราง
 * @param Number seats จำนวนที่ว่างล่าสุด
 * @return void
 */
function applyZoneBadge(row, seats) {
    const badge = row.querySelector('[data-zone-badge]');
    if (!badge) {
        return;
    }

    const capacity = Number(row.dataset.capacity) || 0;
    badge.textContent = seats === 0 ? 'Sold out' : seats.toLocaleString('en-US');
    badge.classList.remove(SOLD_OUT_CLASS, LOW_CLASS, OK_CLASS);
    badge.classList.add(seats === 0 ? SOLD_OUT_CLASS : (capacity > 0 && seats / capacity <= 0.3 ? LOW_CLASS : OK_CLASS));
}

/**
 * initConcertRealtime()
 * ถ้าหน้านี้มีตารางโซน (data-realtime-concert) ให้ฟังการเปลี่ยนแปลงแล้วดึงสถานะล่าสุดมาแสดง
 *
 * @return void
 */
function initConcertRealtime() {
    const root = document.querySelector('[data-realtime-concert]');
    if (!root) {
        return;
    }

    const concertId = root.dataset.realtimeConcert;
    const url = root.dataset.seatStatusUrl;

    const refresh = async () => {
        try {
            const response = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) {
                throw new Error(`Seat status refresh failed: ${response.status}`);
            }

            const payload = await response.json();
            (payload.zones || []).forEach((zone) => {
                const row = root.querySelector(`[data-zone-id="${zone.zone_id}"]`);
                if (row) {
                    applyZoneBadge(row, Number(zone.seats) || 0);
                }
            });

            window.dispatchEvent(new CustomEvent('concert:snapshot', { detail: payload }));
        } catch (error) {
            console.error('Seat status refresh failed.', error);
            throw error;
        }
    };

    // ฟังช่องของทุกโซนในตาราง: concert.{id}.zones.{zoneId} (โซนนั่ง = ZoneSeatsChanged, โซนยืน = ZoneAvailabilityChanged)
    const zoneIds = [...root.querySelectorAll('[data-zone-id]')]
        .map((row) => row.dataset.zoneId)
        .filter(Boolean);

    connect({
        channels: zoneIds.map((zoneId) => ({
            name: `concert.${concertId}.zones.${zoneId}`,
            events: ['ZoneSeatsChanged', 'ZoneAvailabilityChanged'],
        })),
        profile: 'seat',
        onSignal: refresh,
    });
}

document.addEventListener('DOMContentLoaded', initConcertRealtime);
