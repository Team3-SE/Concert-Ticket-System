import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter, Rate } from 'k6/metrics';
import {
  BASE_URL,
  CONCERT_ID,
  CREDIT_CARD,
  PAYMOCK_URL,
  authenticatedGetParams,
  authenticatedJsonParams,
  buildBookingPayload,
  extractPaymockPublicId,
  getSessionForVu,
  randomThinkTime,
  resolvePaymockUrl,
} from './config.js';

export const bookingSuccessRate = new Rate('booking_success_rate');
export const bookingConflictRate = new Rate('booking_conflict_rate');
export const funnelConcerts = new Rate('funnel_concerts');
export const funnelSeatStatus = new Rate('funnel_seat_status');
export const funnelBooking = new Rate('funnel_booking');
export const funnelPaymentInit = new Rate('funnel_payment_init');
export const funnelPaymockSubmit = new Rate('funnel_paymock_submit');
export const funnelConfirm = new Rate('funnel_confirm');
export const bookingsConfirmedTotal = new Counter('bookings_confirmed_total');

function buildConcertJar(session) {
  const jar = http.cookieJar();
  session.cookieHeader.split(';').forEach((pair) => {
    const idx = pair.indexOf('=');
    if (idx > 0) {
      const name = pair.slice(0, idx).trim();
      const val = pair.slice(idx + 1).trim();
      if (name) {
        jar.set(BASE_URL, name, val);
      }
    }
  });
  return jar;
}

function extractCsrfToken(html) {
  if (!html) return null;
  const match = html.match(/name=["']_token["'][^>]*value=["']([^"']+)["']/)
    || html.match(/value=["']([^"']+)["'][^>]*name=["']_token["']/);
  return match ? match[1] : null;
}

export function browseStep(tags = {}, thinkMin = 1, thinkMax = 3) {
  const concertsRes = http.get(`${BASE_URL}/concerts`, {
    tags: { name: 'GET_concerts_page', step: 'concerts', ...tags },
  });
  check(concertsRes, {
    'GET /concerts returns 200': (r) => r.status === 200,
  });
  sleep(randomThinkTime(thinkMin, thinkMax));

  const seatRes = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
    tags: { name: 'GET_seat_status', step: 'seat_status', ...tags },
  });
  const seatJson = seatRes.status === 200 ? seatRes.json() : null;
  check(seatRes, {
    'GET /seat-status returns 200 with zones': (r) =>
      r.status === 200 && seatJson !== null && Array.isArray(seatJson.zones),
  });
  sleep(randomThinkTime(thinkMin, thinkMax));
}

export function executeBookingJourney({ zoneId, seats, tags = {}, thinkMin = 1, thinkMax = 3 }) {
  const session = getSessionForVu(__VU);
  const concertJar = buildConcertJar(session);
  const paymockJar = http.cookieJar();

  /* 1. Browse concerts */
  const concertsRes = http.get(`${BASE_URL}/concerts`, {
    tags: { name: 'GET_concerts_page', step: 'concerts', ...tags },
  });
  const concertsOk = check(concertsRes, {
    'GET /concerts returns 200': (r) => r.status === 200,
  });
  funnelConcerts.add(concertsOk ? 1 : 0);
  if (!concertsOk) {
    return { outcome: 'error', stage: 'concerts' };
  }
  sleep(randomThinkTime(thinkMin, thinkMax));

  /* 2. View seat status */
  const seatRes = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
    tags: { name: 'GET_seat_status', step: 'seat_status', ...tags },
  });
  const seatJson = seatRes.status === 200 ? seatRes.json() : null;
  const seatOk = check(seatRes, {
    'GET /seat-status returns 200 with zones': (r) =>
      r.status === 200 && seatJson !== null && Array.isArray(seatJson.zones),
  });
  funnelSeatStatus.add(seatOk ? 1 : 0);
  if (!seatOk) {
    return { outcome: 'error', stage: 'seat_status' };
  }
  sleep(randomThinkTime(thinkMin, thinkMax));

  /* 3. Create booking (4 seats in 1 zone) */
  const bookingRes = http.post(
    `${BASE_URL}/bookings`,
    JSON.stringify(buildBookingPayload(seats, zoneId)),
    authenticatedJsonParams('POST_bookings', { step: 'booking', ...tags }, concertJar),
  );

  if (bookingRes.status === 409) {
    bookingConflictRate.add(1);
    funnelBooking.add(0);
    check(bookingRes, { 'POST /bookings conflict handled (409)': (r) => r.status === 409 });
    return { outcome: 'conflict', stage: 'booking' };
  }
  bookingConflictRate.add(0);

  const bookingJson = bookingRes.status === 201 ? bookingRes.json() : null;
  const bookingId = bookingJson?.booking_id;
  const bookingOk = check(bookingRes, {
    'POST /bookings returns 201 with booking_id': (r) =>
      r.status === 201 && Number.isInteger(bookingId) && bookingId > 0,
  });
  funnelBooking.add(bookingOk ? 1 : 0);
  if (!bookingOk) {
    bookingSuccessRate.add(0);
    return { outcome: 'error', stage: 'booking' };
  }
  sleep(randomThinkTime(thinkMin, thinkMax));

  /* 4. Initiate payment (method=credit -> PayMock checkout_url) */
  const payInitRes = http.post(
    `${BASE_URL}/payments`,
    JSON.stringify({ booking_id: bookingId, method: 'credit', protection: [] }),
    authenticatedJsonParams('POST_payments', { step: 'payment_init', ...tags }, concertJar),
  );
  const payInitJson = payInitRes.status === 200 ? payInitRes.json() : null;
  const checkoutUrlRaw = payInitJson?.gateway?.checkout_url;
  const checkoutUrl = resolvePaymockUrl(checkoutUrlRaw);
  const publicId = extractPaymockPublicId(checkoutUrlRaw);
  const payInitOk = check(payInitRes, {
    'POST /payments returns 200 with PayMock checkout_url': (r) =>
      r.status === 200 && Boolean(checkoutUrl) && Boolean(publicId),
  });
  funnelPaymentInit.add(payInitOk ? 1 : 0);
  if (!payInitOk) {
    bookingSuccessRate.add(0);
    return { outcome: 'error', stage: 'payment_init' };
  }
  sleep(randomThinkTime(thinkMin, thinkMax));

  /* 5. PayMock hosted card checkout (GET /checkout/{id} -> POST /payments/{id} with card 4242...) */
  const checkoutPageRes = http.get(checkoutUrl, {
    jar: paymockJar,
    tags: { name: 'GET_paymock_checkout', step: 'paymock_checkout', ...tags },
  });
  const paymockToken = extractCsrfToken(checkoutPageRes.body);
  const checkoutPageOk = check(checkoutPageRes, {
    'PayMock checkout page returns 200 with CSRF token': (r) =>
      r.status === 200 && Boolean(paymockToken),
  });
  if (!checkoutPageOk) {
    funnelPaymockSubmit.add(0);
    bookingSuccessRate.add(0);
    return { outcome: 'error', stage: 'paymock_checkout' };
  }

  const paySubmitRes = http.post(
    `${PAYMOCK_URL}/payments/${publicId}`,
    {
      _token: paymockToken,
      card_number: CREDIT_CARD.number,
      expiry: CREDIT_CARD.expiry,
      cvc: CREDIT_CARD.cvc,
      cardholder: CREDIT_CARD.cardholder,
    },
    {
      jar: paymockJar,
      redirects: 1,
      tags: { name: 'POST_paymock_card', step: 'paymock_submit', ...tags },
    },
  );
  const paySubmitOk = check(paySubmitRes, {
    'PayMock card payment completes (200 receipt)': (r) =>
      r.status === 200 && (r.body.includes('ชำระเงินสำเร็จ') || r.body.includes('COMPLETED')),
  });
  funnelPaymockSubmit.add(paySubmitOk ? 1 : 0);
  if (!paySubmitOk) {
    bookingSuccessRate.add(0);
    return { outcome: 'error', stage: 'paymock_submit' };
  }
  sleep(randomThinkTime(thinkMin, thinkMax));

  /* 6. Gateway return (reconciles booking if webhook is still queued) & verify status CONFIRMED */
  const returnRes = http.get(
    `${BASE_URL}/bookings/${bookingId}/payment-return`,
    authenticatedGetParams('GET_payment_return', { step: 'payment_return', ...tags }, concertJar, 1),
  );
  const statusRes = http.get(
    `${BASE_URL}/bookings/${bookingId}/status`,
    authenticatedGetParams('GET_booking_status', { step: 'booking_status', ...tags }, concertJar),
  );
  const statusJson = statusRes.status === 200 ? statusRes.json() : null;

  const confirmOk = check(statusRes, {
    'payment-return returns 200': () => returnRes.status === 200,
    'booking status is CONFIRMED': (r) =>
      r.status === 200 && statusJson?.status === 'CONFIRMED' && statusJson?.payment_status === 'COMPLETED',
  });
  funnelConfirm.add(confirmOk ? 1 : 0);
  bookingSuccessRate.add(confirmOk ? 1 : 0);
  if (confirmOk) {
    bookingsConfirmedTotal.add(1);
    return { outcome: 'confirmed', bookingId };
  }
  return { outcome: 'error', stage: 'confirm' };
}
