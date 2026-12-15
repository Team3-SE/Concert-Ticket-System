import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';
import {
  BASE_URL,
  CONCERT_ID,
  SEAT_LOCK_MINUTES,
  SUMMARY_STATS,
  ZONE_ID,
  acceptBookingConflicts,
  assertLoadProfile,
  assertSeatPool,
  assertSessionPool,
  assertZoneConfigured,
  authenticatedJsonParams,
  buildBookingPayload,
  getTargetSeat,
} from './config.js';

assertLoadProfile(200);
assertZoneConfigured();
assertSeatPool(200);
assertSessionPool(200);
acceptBookingConflicts(http);

const seatReleaseTime = new Trend('seat_release_time_ms', true);
const seatReleaseSuccess = new Rate('seat_release_success');

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios: {
    seat_release_flow: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '1m', target: 200 },
        { duration: '12m', target: 200 },
      ],
      gracefulStop: '1m',
    },
  },
  thresholds: {
    seat_release_time_ms: ['max<=60000'],
    seat_release_success: ['rate==1'],
    http_req_failed: ['rate<=0.01'],
  },
};

export default function () {
  if (__ITER > 0) {
    sleep(60);
    return;
  }

  const seatLabel = getTargetSeat(__VU - 1);
  const requestedAt = Date.now();
  const booking = http.post(
    `${BASE_URL}/bookings`,
    JSON.stringify(buildBookingPayload([seatLabel])),
    authenticatedJsonParams('POST_bookings'),
  );
  const bookingCreated = check(booking, {
    'booking created with HTTP 201': (response) => response.status === 201,
  });

  if (!bookingCreated) {
    seatReleaseSuccess.add(false);
    return;
  }

  const expectedExpiry = requestedAt + SEAT_LOCK_MINUTES * 60 * 1000;
  const waitBeforePolling = Math.max(0, expectedExpiry - Date.now() - 10000);
  if (waitBeforePolling > 0) {
    sleep(waitBeforePolling / 1000);
  }

  const pollDeadline = expectedExpiry + 60000;
  let released = false;

  while (Date.now() <= pollDeadline) {
    const response = http.get(
      `${BASE_URL}/concerts/${CONCERT_ID}/seat-status`,
      { tags: { name: 'GET_seat_status_poll' } },
    );
    check(response, {
      'seat status poll returns 200': (result) => result.status === 200,
    });

    if (response.status === 200) {
      const data = response.json();
      const zone = Array.isArray(data.zones)
        ? data.zones.find((item) => Number(item.zone_id) === ZONE_ID)
        : null;

      if (zone && Array.isArray(zone.occupied) && Array.isArray(zone.pending)) {
        const stillUnavailable = zone.occupied.includes(seatLabel) || zone.pending.includes(seatLabel);
        if (!stillUnavailable) {
          seatReleaseTime.add(Math.max(0, Date.now() - expectedExpiry));
          released = true;
          break;
        }
      }
    }

    sleep(5);
  }

  seatReleaseSuccess.add(released);
  check(released, {
    'seat is available within 60 seconds of hold expiry': (value) => value,
  });
}
