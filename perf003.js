import http from 'k6/http';
import { check, sleep } from 'k6';
import { BASE_URL, CONCERT_ID, SUMMARY_STATS, assertLoadProfile } from './config.js';

assertLoadProfile(400);

// PERF-003: API spike only.  Booking traffic belongs to the endurance/release cases.
export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '1m', target: 20 },
    { duration: '30s', target: 400 },
    { duration: '2m20s', target: 400 },
    { duration: '10s', target: 20 },
    { duration: '2m', target: 20 },
  ],
  thresholds: { http_req_failed: ['rate<=0.01'], http_req_duration: ['p(95)<=2000'] },
};

export default function () {
  const response = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, { tags: { name: 'GET_seat_status' } });
  const seatData = response.status === 200 ? response.json() : null;
  check(response, {
    'seat status returns 200 with zone data': (result) => result.status === 200
      && seatData !== null && Array.isArray(seatData.zones),
  });
  sleep(1);
}
