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
  randomThinkTime,
} from './config.js';

assertLoadProfile(200);
assertSeatPool(50);
assertSessionPool(200);
acceptBookingConflicts(http);

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '3m', target: 200 },
    { duration: '30m', target: 200 },
    { duration: '1m', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<=0.01'],
    http_req_duration: ['p(95)<=2000'],
  },
};

export default function () {
  const concerts = http.get(`${BASE_URL}/concerts`, { tags: { name: 'GET_concerts_page' } });
  check(concerts, { 'concert list page returns 200': (response) => response.status === 200 });
  sleep(randomThinkTime(1, 3));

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
  sleep(randomThinkTime(1, 3));

  if (__ITER === 0 && __VU % 10 < 3) {
    const booking = http.post(
      `${BASE_URL}/bookings`,
      JSON.stringify(buildBookingPayload([getTargetSeat(__VU - 1)])),
      authenticatedJsonParams('POST_bookings'),
    );
    check(booking, {
      'booking returns created or seat-conflict status': (response) => (
        response.status === 201 || response.status === 409
      ),
    });
  }
}
