import http from 'k6/http';
import { check, sleep } from 'k6';
import {
  BASE_URL,
  CONCERT_ID,
  SUMMARY_STATS,
  ZONE_ID,
  assertLoadProfile,
  assertZoneConfigured,
} from './config.js';

assertLoadProfile(200);
assertZoneConfigured();

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  stages: [
    { duration: '1m', target: 200 },
    { duration: '10m', target: 200 },
    { duration: '30s', target: 0 },
  ],
  thresholds: {
    http_req_duration: ['p(95)<=2000'],
    http_req_failed: ['rate<=0.01'],
  },
};

export default function () {
  const response = http.get(
    `${BASE_URL}/concerts/${CONCERT_ID}/seat-status`,
    { tags: { name: 'GET_seat_status' } },
  );
  const data = response.status === 200 ? response.json() : null;
  const zone = data && Array.isArray(data.zones)
    ? data.zones.find((item) => Number(item.zone_id) === ZONE_ID)
    : null;

  check(response, {
    'seat status returns 200': (result) => result.status === 200,
    'selected zone exists in the response': () => zone !== null,
    'selected zone reports capacity and availability': () => (
      zone !== null
      && Number.isFinite(zone.capacity)
      && Number.isFinite(zone.seats)
      && zone.capacity > 0
    ),
  });

  sleep(1);
}
