import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter } from 'k6/metrics';
import {
  BASE_URL,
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

const bookingSuccess = new Counter('booking_success_count');
const seatUnavailable = new Counter('seat_unavailable_409_count');

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '1m', target: 200 },
    { duration: '5m', target: 200 },
    { duration: '20s', target: 0 },
  ],
  thresholds: {
    http_req_duration: ['p(95)<=2000'],
    http_req_failed: ['rate<=0.01'],
    booking_success_count: ['count<=50'],
  },
};

export default function () {
  const seatLabel = getTargetSeat(Math.floor(Math.random() * 50));
  const response = http.post(
    `${BASE_URL}/bookings`,
    JSON.stringify(buildBookingPayload([seatLabel])),
    authenticatedJsonParams('POST_bookings'),
  );

  if (response.status === 201) {
    bookingSuccess.add(1);
  } else if (response.status === 409) {
    seatUnavailable.add(1);
  }

  check(response, {
    'booking returns created or seat-conflict status': (result) => (
      result.status === 201 || result.status === 409
    ),
  });

  sleep(randomThinkTime(0, 1));
}
