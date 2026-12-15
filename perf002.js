import http from 'k6/http';
import { check, sleep } from 'k6';
import {
  BASE_URL,
  CONCERT_ID,
  SUMMARY_STATS,
  assertLoadProfile,
  randomThinkTime,
} from './config.js';

assertLoadProfile(200);

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '2m', target: 200 },
    { duration: '10m', target: 200 },
    { duration: '30s', target: 0 },
  ],
  thresholds: {
    http_req_duration: ['p(95)<=2000'],
    http_req_failed: ['rate<=0.01'],
  },
};

export default function () {
  const concerts = http.get(`${BASE_URL}/concerts`, { tags: { name: 'GET_concerts_page' } });
  check(concerts, {
    'concert list page returns 200': (response) => response.status === 200,
    'concert list page has a body': (response) => response.body && response.body.length > 0,
  });

  sleep(randomThinkTime(1, 3));

  const seatStatus = http.get(
    `${BASE_URL}/concerts/${CONCERT_ID}/seat-status`,
    { tags: { name: 'GET_seat_status' } },
  );
  const seatData = seatStatus.status === 200 ? seatStatus.json() : null;
  check(seatStatus, {
    'seat status returns 200': (response) => response.status === 200,
    'seat status contains zone snapshots': () => seatData !== null && Array.isArray(seatData.zones),
  });

  sleep(randomThinkTime(1, 3));
}
