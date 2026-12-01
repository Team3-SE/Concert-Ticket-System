const NORMAL_POLL_MS = 30000;
const FALLBACK_POLL_MS = 3000;
const MAX_POLL_FAILURES = 5;

function startAvailabilityUpdates(root) {
    const status = root.querySelector('[data-realtime-status]');
    const zones = new Map();
    const versions = new Map();
    const subscriptions = [];
    let connected = false;
    let pollTimer = null;
    let gapTimer = null;
    let failures = 0;
    let requestInFlight = false;
    let lastUpdatedAt = 0;

    const setStatus = (message) => {
        if (status) status.textContent = message;
    };

    const publishZone = (zone, snapshot = false) => {
        const zoneId = Number(zone.zone_id);
        const row = root.querySelector(`[data-availability-row][data-zone-id="${zoneId}"]`);
        zones.set(zoneId, zone);

        if (row) {
            const count = Math.max(0, Number(zone.available_count ?? zone.seats) || 0);
            const capacity = Number(zone.capacity) || Number(row.dataset.capacity) || 0;
            const badge = row.querySelector('[data-available-count]');

            if (badge) {
                badge.textContent = count === 0 ? 'Sold out' : count.toLocaleString();
                badge.classList.remove('bg-[#E6483C]', 'bg-[#E79B1F]', 'bg-[#1FA855]');
                badge.classList.add(count === 0
                    ? 'bg-[#E6483C]'
                    : (capacity > 0 && count / capacity <= 0.3 ? 'bg-[#E79B1F]' : 'bg-[#1FA855]'));
            }
        }

        window.dispatchEvent(new CustomEvent('concert:availability-updated', {
            detail: { zone_id: zoneId, zone, snapshot },
        }));
    };

    const applySeatEvent = (payload) => {
        const zoneId = Number(payload.zone_id);
        const sequence = Number(payload.sequence);
        const current = versions.get(zoneId);

        if (!Number.isInteger(sequence) || current === undefined) {
            queueSnapshot();
            return;
        }
        if (sequence <= current) return;
        if (sequence > current + 1) {
            versions.set(zoneId, sequence);
            queueSnapshot();
            return;
        }

        const zone = zones.get(zoneId);
        if (!zone) {
            queueSnapshot();
            return;
        }

        let states = Array.isArray(payload.snapshot)
            ? payload.snapshot
            : [...(zone.states || [])];

        if (!Array.isArray(payload.snapshot)) {
            const stateBySeat = new Map(states.map((seat) => [seat.seat, seat.state]));
            for (const change of payload.changes || []) {
                stateBySeat.set(change.seat, change.state);
            }
            states = [...stateBySeat.entries()].map(([seat, state]) => ({ seat, state }));
        }

        versions.set(zoneId, sequence);
        publishZone({
            ...zone,
            states,
            available_count: Number(payload.available_count),
            seats: Number(payload.available_count),
            occupied: states
                .filter((seat) => ['RESERVED', 'SOLD', 'UNAVAILABLE'].includes(seat.state))
                .map((seat) => seat.seat),
            pending: states.filter((seat) => seat.state === 'LOCKED').map((seat) => seat.seat),
        });
    };

    const applyAvailabilityEvent = (payload) => {
        const zoneId = Number(payload.zone_id);
        const sequence = Number(payload.sequence);
        const current = versions.get(zoneId);

        if (!Number.isInteger(sequence) || current === undefined) {
            queueSnapshot();
            return;
        }
        if (sequence <= current) return;
        if (sequence > current + 1) {
            versions.set(zoneId, sequence);
            queueSnapshot();
            return;
        }

        const zone = zones.get(zoneId);
        if (!zone) {
            queueSnapshot();
            return;
        }

        versions.set(zoneId, sequence);
        publishZone({
            ...zone,
            available_count: Number(payload.available_count),
            seats: Number(payload.available_count),
            capacity: Number(payload.capacity),
        });
    };

    const refresh = async () => {
        if (requestInFlight) return;
        requestInFlight = true;

        try {
            const response = await fetch(root.dataset.availabilityUrl, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) throw new Error(`Availability request failed (${response.status}).`);

            const data = await response.json();
            for (const zone of data.zones || []) {
                versions.set(Number(zone.zone_id), Number(zone.sequence) || 0);
                publishZone(zone, true);
            }

            failures = 0;
            lastUpdatedAt = Date.now();
            setStatus(connected
                ? 'เชื่อมต่อ Reverb แล้ว'
                : 'กำลังใช้ polling สำรองเพื่อตรวจสอบที่นั่ง');
        } finally {
            requestInFlight = false;
        }
    };

    const schedulePoll = (delay = connected ? NORMAL_POLL_MS : FALLBACK_POLL_MS) => {
        clearTimeout(pollTimer);
        if (document.hidden || failures >= MAX_POLL_FAILURES) return;

        pollTimer = setTimeout(async () => {
            try {
                await refresh();
                schedulePoll();
            } catch (error) {
                failures += 1;
                console.error('Seat availability refresh failed.', error);

                if (failures >= MAX_POLL_FAILURES) {
                    setStatus('ไม่สามารถเชื่อมต่อข้อมูลที่นั่งได้ กรุณารีโหลดหน้า');
                    return;
                }

                setStatus('อัปเดตที่นั่งไม่สำเร็จ กำลังลองใหม่...');
                const backoff = Math.min(30000, 1000 * (2 ** (failures - 1)));
                const jitter = 0.8 + (Math.random() * 0.4);
                schedulePoll(Math.round(backoff * jitter));
            }
        }, delay);
    };

    const queueSnapshot = () => {
        if (gapTimer) return;
        gapTimer = setTimeout(() => {
            gapTimer = null;
            refresh().then(() => schedulePoll()).catch((error) => {
                console.error('Seat availability resync failed.', error);
                setStatus('อัปเดตผังที่นั่งไม่สำเร็จ กำลังใช้ polling สำรอง');
                schedulePoll(FALLBACK_POLL_MS);
            });
        }, 500);
    };

    for (const row of root.querySelectorAll('[data-availability-row][data-zone-id]')) {
        const zoneId = Number(row.dataset.zoneId);
        if (!Number.isInteger(zoneId) || !window.Echo) continue;

        const channel = window.Echo.channel(`zone.${zoneId}`)
            .listen('.ZoneSeatsChanged', applySeatEvent)
            .listen('.ZoneAvailabilityChanged', applyAvailabilityEvent);
        subscriptions.push(`zone.${zoneId}`);
    }

    const connection = window.Echo?.connector?.pusher?.connection;
    if (connection) {
        connected = connection.state === 'connected';
        connection.bind('state_change', ({ current }) => {
            connected = current === 'connected';
            failures = 0;

            if (connected) {
                setStatus('เชื่อมต่อ Reverb แล้ว กำลังตรวจสอบข้อมูลล่าสุด...');
                refresh().then(() => schedulePoll()).catch((error) => {
                    console.error('Seat availability reconnect refresh failed.', error);
                    setStatus('กำลังใช้ polling สำรองเพื่อตรวจสอบที่นั่ง');
                    schedulePoll(FALLBACK_POLL_MS);
                });
            } else {
                setStatus('Reverb หลุด กำลังใช้ polling สำรอง');
                schedulePoll(FALLBACK_POLL_MS);
            }
        });
    } else {
        setStatus('Reverb ยังไม่พร้อม กำลังใช้ polling สำรอง');
    }

    refresh().then(() => schedulePoll()).catch((error) => {
        console.error('Initial seat availability refresh failed.', error);
        setStatus('โหลดข้อมูลที่นั่งล่าสุดไม่สำเร็จ กำลังลองใหม่...');
        schedulePoll(FALLBACK_POLL_MS);
    });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearTimeout(pollTimer);
            return;
        }

        if (Date.now() - lastUpdatedAt > 5000) {
            refresh().then(() => schedulePoll()).catch((error) => {
                console.error('Seat availability refresh after visibility change failed.', error);
                schedulePoll(FALLBACK_POLL_MS);
            });
            return;
        }

        schedulePoll();
    });

    window.addEventListener('pagehide', () => {
        clearTimeout(pollTimer);
        clearTimeout(gapTimer);
        for (const channel of subscriptions) window.Echo?.leaveChannel(channel);
    }, { once: true });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-availability-root][data-availability-url]')
        .forEach(startAvailabilityUpdates);
});
