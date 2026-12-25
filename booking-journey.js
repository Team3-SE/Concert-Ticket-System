import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter, Rate } from 'k6/metrics';
import {
  BASE_URL,
  CONCERT_ID,
  CREDIT_CARD,
  PAYMOCK_URL,
  SEAT_STATUS_CACHE_SECONDS,
  authenticatedGetParams,
  authenticatedJsonParams,
  buildBookingPayload,
  extractPaymockPublicId,
  getSessionForVu,
  pickFreshSeatsForZone,
  randomThinkTime,
  resolvePaymockUrl,
} from './config.js';

export const bookingSuccessRate = new Rate('booking_success_rate');
export const bookingConflictRate = new Rate('booking_conflict_rate');
export const bookingCancelRate = new Rate('booking_cancel_rate');
export const bookingRetryCount = new Counter('booking_retry_count');
export const funnelConcerts = new Rate('funnel_concerts');
export const funnelSeatStatus = new Rate('funnel_seat_status');
export const funnelBooking = new Rate('funnel_booking');
export const funnelCancel = new Rate('funnel_cancel');
export const funnelPaymentInit = new Rate('funnel_payment_init');
export const funnelPaymockSubmit = new Rate('funnel_paymock_submit');
export const funnelConfirm = new Rate('funnel_confirm');
export const bookingsConfirmedTotal = new Counter('bookings_confirmed_total');

let otherPageCursor = 0;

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

export function browseOtherPages(tags = {}, thinkMin = 1, thinkMax = 3) {
  const session = getSessionForVu(__VU);
  const concertJar = buildConcertJar(session);
  const stepIndex = (otherPageCursor + __VU) % 7;
  otherPageCursor += 1;

  if (stepIndex === 0) {
    const res = http.get(`${BASE_URL}/`, {
      tags: { name: 'GET_home', step: 'home', ...tags },
    });
    check(res, { 'GET / returns 200': (r) => r.status === 200 });
  } else if (stepIndex === 1) {
    const res = http.get(`${BASE_URL}/concerts`, {
      tags: { name: 'GET_concerts_page', step: 'concerts', ...tags },
    });
    check(res, { 'GET /concerts returns 200': (r) => r.status === 200 });
  } else if (stepIndex === 2) {
    const res = http.get(`${BASE_URL}/concert-detail?concert_id=${CONCERT_ID}`, {
      tags: { name: 'GET_concert_detail', step: 'concert_detail', ...tags },
    });
    check(res, { 'GET /concert-detail returns 200': (r) => r.status === 200 });
  } else if (stepIndex === 3) {
    const res = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
      tags: { name: 'GET_seat_status', step: 'seat_status', ...tags },
    });
    check(res, { 'GET /seat-status returns 200': (r) => r.status === 200 });
  } else if (stepIndex === 4) {
    const res = http.get(
      `${BASE_URL}/profile/edit`,
      authenticatedGetParams('GET_profile_edit', { step: 'profile', ...tags }, concertJar),
    );
    check(res, { 'GET /profile/edit returns 200': (r) => r.status === 200 });
  } else if (stepIndex === 5) {
    const res = http.get(
      `${BASE_URL}/tickets`,
      authenticatedGetParams('GET_tickets', { step: 'tickets', ...tags }, concertJar),
    );
    check(res, { 'GET /tickets returns 200': (r) => r.status === 200 });
  } else {
    const res = http.get(
      `${BASE_URL}/orders/history`,
      authenticatedGetParams('GET_orders_history', { step: 'orders_history', ...tags }, concertJar),
    );
    check(res, { 'GET /orders/history returns 200': (r) => r.status === 200 });
  }

  sleep(randomThinkTime(thinkMin, thinkMax));
}

function safeJson(res) {
  try {
    return res.json();
  } catch {
    return null;
  }
}

function createBookingWithRetry({
  zoneId,
  initialSeats,
  concertJar,
  tags,
  thinkMin,
  thinkMax,
  retryUntilMs,
  excludedSeats,
  roundLabel,
}) {
  let seatsToBook = initialSeats;
  let attempt = 0;
  let cacheRechecked = false;

  while (true) {
    const bookingRes = http.post(
      `${BASE_URL}/bookings`,
      JSON.stringify(buildBookingPayload(seatsToBook, zoneId)),
      authenticatedJsonParams('POST_bookings', { step: 'booking', round: roundLabel, ...tags }, concertJar),
    );

    if (bookingRes.status === 409) {
      bookingConflictRate.add(1);
      check(bookingRes, { 'POST /bookings conflict handled (409)': (r) => r.status === 409 });
    } else {
      bookingConflictRate.add(0);
      const bookingJson = bookingRes.status === 201 ? safeJson(bookingRes) : null;
      const bookingId = bookingJson?.booking_id;
      const ok = check(bookingRes, {
        'POST /bookings returns 201 with booking_id': (r) =>
          r.status === 201 && Number.isInteger(bookingId) && bookingId > 0,
      });
      if (ok) {
        return { ok: true, bookingId, bookedSeats: seatsToBook };
      }
      if (retryUntilMs && Date.now() < retryUntilMs) {
        console.warn(
          `[booking-journey] step=booking_round_${roundLabel} attempt=${attempt + 1} status=${bookingRes.status} (will retry)`,
        );
      }
    }

    seatsToBook.forEach((label) => excludedSeats.add(label));

    if (!retryUntilMs || Date.now() >= retryUntilMs) {
      return {
        ok: false,
        outcome: bookingRes.status === 409 ? 'conflict' : 'error',
        lastStatus: bookingRes.status,
      };
    }

    attempt += 1;
    bookingRetryCount.add(1, { round: roundLabel, ...tags });
    sleep(randomThinkTime(thinkMin, thinkMax));

    const refreshRes = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
      tags: { name: 'GET_seat_status_retry', step: 'seat_status', round: roundLabel, ...tags },
    });
    const refreshJson = refreshRes.status === 200 ? safeJson(refreshRes) : null;
    if (refreshRes.status !== 200 || !refreshJson || !Array.isArray(refreshJson.zones)) {
      console.warn(
        `[booking-journey] step=seat_status_retry round=${roundLabel} attempt=${attempt} status=${refreshRes.status}`,
      );
    }
    check(refreshRes, {
      'GET /seat-status (retry) returns 200 with zones': (r) =>
        r.status === 200 && refreshJson !== null && Array.isArray(refreshJson.zones),
    });

    let freshSeats = pickFreshSeatsForZone(
      zoneId,
      initialSeats.length,
      refreshJson,
      excludedSeats,
      attempt,
    );
    const hasZoneStatus = Array.isArray(refreshJson?.zones)
      && refreshJson.zones.some((item) => Number(item.zone_id) === Number(zoneId));

    // Guard against false-empty caused by the 5-second server seat-status cache: re-check once after cache expiry.
    if (!freshSeats && hasZoneStatus && !cacheRechecked && retryUntilMs && Date.now() < retryUntilMs) {
      cacheRechecked = true;
      const waitMs = Math.min((SEAT_STATUS_CACHE_SECONDS + 1) * 1000, Math.max(0, retryUntilMs - Date.now()));
      if (waitMs > 0) {
        sleep(waitMs / 1000);
      }

      const recheckRes = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
        tags: { name: 'GET_seat_status_retry_cache_recheck', step: 'seat_status', round: roundLabel, ...tags },
      });
      const recheckJson = recheckRes.status === 200 ? safeJson(recheckRes) : null;
      if (recheckRes.status !== 200 || !recheckJson || !Array.isArray(recheckJson.zones)) {
        console.warn(
          `[booking-journey] step=seat_status_retry_cache_recheck round=${roundLabel} attempt=${attempt} status=${recheckRes.status}`,
        );
      }
      freshSeats = pickFreshSeatsForZone(
        zoneId,
        initialSeats.length,
        recheckJson,
        excludedSeats,
        attempt,
      );
    }

    if (!freshSeats) {
      return { ok: false, outcome: 'no_seats', lastStatus: bookingRes.status };
    }
    cacheRechecked = false;
    seatsToBook = freshSeats;
  }
}

export function executeBookingJourney({
  zoneId,
  seats,
  shouldCancelFirst = false,
  skipPayment = false,
  retryUntilMs = null,
  tags = {},
  thinkMin = 1,
  thinkMax = 3,
}) {
  const session = getSessionForVu(__VU);
  const concertJar = buildConcertJar(session);
  const excludedSeats = new Set();

  /* 1. Browse concerts */
  const concertsRes = http.get(`${BASE_URL}/concerts`, {
    tags: { name: 'GET_concerts_page', step: 'concerts', ...tags },
  });
  const concertsOk = check(concertsRes, {
    'GET /concerts returns 200': (r) => r.status === 200,
  });
  funnelConcerts.add(concertsOk ? 1 : 0);
  if (!concertsOk) {
    bookingSuccessRate.add(0);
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
    bookingSuccessRate.add(0);
    return { outcome: 'error', stage: 'seat_status' };
  }
  sleep(randomThinkTime(thinkMin, thinkMax));

  /* 3. Round 1 booking (4 seats in 1 zone; retries on failure until retryUntilMs) */
  const round1 = createBookingWithRetry({
    zoneId,
    initialSeats: seats,
    concertJar,
    tags,
    thinkMin,
    thinkMax,
    retryUntilMs,
    excludedSeats,
    roundLabel: '1',
  });
  if (!round1.ok) {
    if (round1.outcome === 'conflict' || round1.outcome === 'no_seats') {
      return { outcome: round1.outcome, stage: 'booking_round_1' };
    }
    funnelBooking.add(0);
    bookingSuccessRate.add(0);
    return { outcome: round1.outcome, stage: 'booking_round_1' };
  }

  let bookingId = round1.bookingId;

  /* 3b. Optional cancel round 1 and re-book round 2 (disabled in PERF-003–006 per V1.18.0/V1.19.0) */
  if (shouldCancelFirst) {
    sleep(randomThinkTime(thinkMin, thinkMax));
    const cancelRes = http.post(
      `${BASE_URL}/bookings/${bookingId}/cancel`,
      JSON.stringify({}),
      authenticatedJsonParams('POST_booking_cancel', { step: 'booking_cancel', ...tags }, concertJar),
    );
    const cancelJson = cancelRes.status === 200 ? safeJson(cancelRes) : null;
    const cancelOk = check(cancelRes, {
      'POST /bookings/{id}/cancel returns 200 with cancelled=true': (r) =>
        r.status === 200 && cancelJson?.cancelled === true,
    });
    funnelCancel.add(cancelOk ? 1 : 0);
    bookingCancelRate.add(cancelOk ? 1 : 0);
    if (!cancelOk) {
      funnelBooking.add(0);
      bookingSuccessRate.add(0);
      return { outcome: 'error', stage: 'booking_cancel' };
    }

    round1.bookedSeats.forEach((label) => excludedSeats.add(label));
    sleep(randomThinkTime(thinkMin, thinkMax));

    const seatRefreshRes = http.get(`${BASE_URL}/concerts/${CONCERT_ID}/seat-status`, {
      tags: { name: 'GET_seat_status_rebook', step: 'seat_status', round: '2', ...tags },
    });
    const seatRefreshJson = seatRefreshRes.status === 200 ? safeJson(seatRefreshRes) : null;
    if (seatRefreshRes.status !== 200 || !seatRefreshJson || !Array.isArray(seatRefreshJson.zones)) {
      console.warn(
        `[booking-journey] step=seat_status_rebook round=2 status=${seatRefreshRes.status}`,
      );
    }
    check(seatRefreshRes, {
      'GET /seat-status (rebook) returns 200 with zones': (r) =>
        r.status === 200 && seatRefreshJson !== null && Array.isArray(seatRefreshJson.zones),
    });

    const round2Seats = pickFreshSeatsForZone(
      zoneId,
      seats.length,
      seatRefreshJson,
      excludedSeats,
      1,
    ) || seats;

    const round2 = createBookingWithRetry({
      zoneId,
      initialSeats: round2Seats,
      concertJar,
      tags,
      thinkMin,
      thinkMax,
      retryUntilMs,
      excludedSeats,
      roundLabel: '2',
    });
    if (!round2.ok) {
      if (round2.outcome === 'conflict' || round2.outcome === 'no_seats') {
        return { outcome: round2.outcome, stage: 'booking_round_2' };
      }
      funnelBooking.add(0);
      bookingSuccessRate.add(0);
      return { outcome: round2.outcome, stage: 'booking_round_2' };
    }
    bookingId = round2.bookingId;
  }

  funnelBooking.add(1);

  if (skipPayment) {
    bookingSuccessRate.add(1);
    return { outcome: 'booked', bookingId };
  }

  sleep(randomThinkTime(thinkMin, thinkMax));

  const paymockJar = http.cookieJar();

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
  if (returnRes.status !== 200) {
    console.warn(`[booking-journey] step=payment_return status=${returnRes.status} booking_id=${bookingId}`);
  }
  check(returnRes, {
    'payment-return returns 200': (r) => r.status === 200,
  });

  const statusRes = http.get(
    `${BASE_URL}/bookings/${bookingId}/status`,
    authenticatedGetParams('GET_booking_status', { step: 'booking_status', ...tags }, concertJar),
  );
  const statusJson = statusRes.status === 200 ? safeJson(statusRes) : null;

  const confirmOk = check(statusRes, {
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
