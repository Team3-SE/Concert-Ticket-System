import http from 'k6/http';
import { check, sleep } from 'k6';
import {
  BASE_URL,
  CONCERT_ID,
  SUMMARY_STATS,
  acceptBookingConflicts,
  assertLoadProfile,
  assertSeatPool,
  assertSessionPool,
  authenticatedJsonParams,
  buildBookingPayload,
  getTargetSeat,
} from './config.js';

assertLoadProfile(400);
assertSeatPool(50);
assertSessionPool(400);
acceptBookingConflicts(http);

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '1m', target: 20 },
    { duration: '30s', target: 400 },
    { duration: '2m20s', target: 400 },
    { duration: '10s', target: 20 },
    { duration: '2m', target: 20 },
  ],
  thresholds: {
    http_req_failed: ['rate<=0.01'],
    http_req_duration: ['p(95)<=2000'],
  },
};

export default function () {
  const seatStatus = http.get(
    `${BASE_URL}/concerts/${CONCERT_ID}/seat-status`,
    { tags: { name: 'GET_seat_status' } },
  );
  const seatData = seatStatus.status === 200 ? seatStatus.json() : null;
  check(seatStatus, {
    'seat status returns 200 with zone data': (response) => (
      response.status === 200 && seatData !== null && Array.isArray(seatData.zones)
    ),
  });

  if (__ITER === 0) {
    const seatLabel = getTargetSeat(__VU - 1);
    const booking = http.post(
      `${BASE_URL}/bookings`,
      JSON.stringify(buildBookingPayload([seatLabel])),
      authenticatedJsonParams('POST_bookings'),
    );
    check(booking, {
      'booking returns created or seat-conflict status': (response) => (
        response.status === 201 || response.status === 409
      ),
    });
  }

  sleep(1);
}
