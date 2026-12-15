import http from 'k6/http';
import { browser } from 'k6/browser';
import { check, sleep } from 'k6';
import { Trend } from 'k6/metrics';
import {
  BASE_URL,
  CONCERT_ID,
  SUMMARY_STATS,
  assertLoadProfile,
  randomThinkTime,
} from './config.js';

assertLoadProfile(200);

const seatMapRenderTime = new Trend('seat_map_render_duration', true);

export const options = {
  summaryTrendStats: SUMMARY_STATS,
  scenarios: {
    api_load: {
      executor: 'ramping-vus',
      exec: 'apiTraffic',
      stages: [
        { duration: '2m', target: 200 },
        { duration: '10m', target: 200 },
        { duration: '30s', target: 0 },
      ],
    },
    browser_render: {
      executor: 'ramping-vus',
      exec: 'browserTest',
      options: {
        browser: { type: 'chromium' },
      },
      stages: [
        { duration: '2m', target: 5 },
        { duration: '10m', target: 5 },
        { duration: '30s', target: 0 },
      ],
    },
  },
  thresholds: {
    seat_map_render_duration: ['p(95)<=2000'],
    http_req_failed: ['rate<=0.01'],
  },
};

export function apiTraffic() {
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
}

export async function browserTest() {
  const page = await browser.newPage();
  try {
    const startedAt = Date.now();
    await page.goto(`${BASE_URL}/booking?concert_id=${CONCERT_ID}`, {
      waitUntil: 'domcontentloaded',
    });
    await page.waitForSelector('.seat-map-transparent-box', { timeout: 10000 });

    const duration = Date.now() - startedAt;
    seatMapRenderTime.add(duration);
    check(duration, {
      'seat map rendered within 2 seconds': (value) => value <= 2000,
    });
  } finally {
    await page.close();
  }

  sleep(2);
}
