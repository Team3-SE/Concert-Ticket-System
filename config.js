const configuredBaseUrl = (__ENV.BASE_URL || 'http://127.0.0.1:8080').trim();
const MINIMUM_VIRTUAL_USERS = 1;
const MAXIMUM_VIRTUAL_USERS = 3000;

function validateSafeUrl(rawUrl, envName) {
  const urlMatch = rawUrl.match(/^(https?:)\/\/([^\/?#]+)(\/[^?#]*)?(\?[^#]*)?(#.*)?$/i);
  if (!urlMatch) {
    throw new Error(`${envName} must be a valid local HTTP(S) URL.`);
  }

  const protocol = urlMatch[1].toLowerCase();
  const authority = urlMatch[2];
  const pathname = urlMatch[3] || '/';
  const search = urlMatch[4] || '';
  const hash = urlMatch[5] || '';

  if (authority.includes('@')) {
    throw new Error(`${envName} must not contain credentials.`);
  }

  let hostname = authority;
  if (authority.startsWith('[')) {
    const endBracket = authority.indexOf(']');
    if (endBracket === -1) {
      throw new Error(`${envName} has an invalid IPv6 host.`);
    }
    hostname = authority.slice(0, endBracket + 1);
  } else {
    const colonIndex = authority.indexOf(':');
    if (colonIndex !== -1) {
      hostname = authority.slice(0, colonIndex);
    }
  }

  const localHosts = ['localhost', '127.0.0.1', '::1', '[::1]'];
  const deployedHosts = __ENV.K6_ALLOW_DEPLOYED_TARGET === 'true' ? ['dekdee2.informatics.buu.ac.th'] : [];
  const allowedHosts = [...localHosts, ...deployedHosts];
  if (!['http:', 'https:'].includes(protocol)
    || !allowedHosts.includes(hostname)
    || pathname !== '/'
    || search
    || hash) {
    throw new Error(`${envName} is restricted to local hosts (or dekdee2.informatics.buu.ac.th with K6_ALLOW_DEPLOYED_TARGET=true).`);
  }

  return {
    protocol,
    hostname,
    authority,
    origin: `${protocol}//${authority}`,
  };
}

const parsedBaseUrl = validateSafeUrl(configuredBaseUrl, 'BASE_URL');
export const BASE_URL = parsedBaseUrl.origin;

const defaultPaymockUrl = parsedBaseUrl.hostname === 'dekdee2.informatics.buu.ac.th'
  ? 'http://dekdee2.informatics.buu.ac.th:9170'
  : 'http://127.0.0.1:8081';
const configuredPaymockUrl = (__ENV.PAYMOCK_URL || defaultPaymockUrl).trim();
export const PAYMOCK_URL = validateSafeUrl(configuredPaymockUrl, 'PAYMOCK_URL').origin;

export const CREDIT_CARD = {
  number: (__ENV.PAYMOCK_CARD_NUMBER || '4242 4242 4242 4242').trim(),
  expiry: (__ENV.PAYMOCK_CARD_EXPIRY || '12/28').trim(),
  cvc: (__ENV.PAYMOCK_CARD_CVC || '123').trim(),
  cardholder: (__ENV.PAYMOCK_CARD_HOLDER || 'PERF TEST').trim(),
};

export const ENABLE_BROWSER_PROBE = __ENV.ENABLE_BROWSER_PROBE === 'true';
export const SEATED_ZONE_NAME = (__ENV.SEATED_ZONE_NAME || '').trim();

function requiredPositiveInteger(name) {
  const raw = __ENV[name];
  if (!raw || !/^\d+$/.test(raw)) {
    throw new Error(`${name} must be set to a positive integer from the local test database.`);
  }

  const value = Number(raw);
  if (!Number.isSafeInteger(value) || value < 1) {
    throw new Error(`${name} must be set to a positive integer from the local test database.`);
  }

  return value;
}

export const CONCERT_ID = requiredPositiveInteger('CONCERT_ID');
export const SUMMARY_STATS = ['avg', 'min', 'med', 'max', 'p(90)', 'p(95)', 'p(99)'];
export const SEAT_LOCK_MINUTES = 10;
export const SEAT_STATUS_CACHE_SECONDS = 5;
export const MIN_SEATS_PER_ZONE_BOOKING = 1040;
export const PERF_SEAT_REQUIREMENTS = Object.freeze({
  '005': Object.freeze({
    minZones: 2,
    minSeatsPerZone: MIN_SEATS_PER_ZONE_BOOKING,
    minTotalSeats: 2 * MIN_SEATS_PER_ZONE_BOOKING,
  }),
  '006': Object.freeze({
    minZones: 5,
    minSeatsPerZone: MIN_SEATS_PER_ZONE_BOOKING,
    minTotalSeats: 5 * MIN_SEATS_PER_ZONE_BOOKING,
  }),
});

const configuredZoneId = __ENV.ZONE_ID;
export const ZONE_ID = configuredZoneId && /^\d+$/.test(configuredZoneId)
  ? Number(configuredZoneId)
  : null;

const seatLabels = (__ENV.SEAT_LABELS || '')
  .split(',')
  .map((label) => label.trim())
  .filter(Boolean);

if (new Set(seatLabels).size !== seatLabels.length) {
  throw new Error('SEAT_LABELS must contain unique seat labels from one real zone.');
}

export const SEAT_LABELS = seatLabels;

function loadZonePools() {
  const rawPools = __ENV.ZONE_SEATS_FILE
    ? open(__ENV.ZONE_SEATS_FILE)
    : __ENV.ZONE_SEATS_JSON;

  if (rawPools) {
    let parsed;
    try {
      parsed = JSON.parse(rawPools);
    } catch {
      throw new Error('ZONE_SEATS_JSON / ZONE_SEATS_FILE must be a JSON array of { zoneId, zoneName?, seats: [...] }.');
    }
    if (!Array.isArray(parsed)) {
      throw new Error('ZONE_SEATS_JSON / ZONE_SEATS_FILE must be an array.');
    }
    return parsed
      .map((entry) => ({
        zoneId: Number(entry.zoneId ?? entry.zone_id),
        zoneName: String(entry.zoneName ?? entry.name ?? '').trim(),
        seats: Array.isArray(entry.seats) ? [...new Set(entry.seats.map((s) => String(s).trim()).filter(Boolean))] : [],
      }))
      .filter((entry) => Number.isSafeInteger(entry.zoneId) && entry.zoneId > 0 && entry.seats.length > 0);
  }

  if (__ENV.ZONE_SEATS) {
    return __ENV.ZONE_SEATS
      .split('|')
      .map((chunk) => chunk.trim())
      .filter(Boolean)
      .map((chunk) => {
        const colonIdx = chunk.indexOf(':');
        if (colonIdx === -1) {
          throw new Error('ZONE_SEATS entries must follow "zoneId:seat1,seat2|zoneId2:seat1,seat2".');
        }
        const zId = Number(chunk.slice(0, colonIdx).trim());
        const seats = [...new Set(chunk.slice(colonIdx + 1).split(',').map((s) => s.trim()).filter(Boolean))];
        return { zoneId: zId, zoneName: '', seats };
      })
      .filter((entry) => Number.isSafeInteger(entry.zoneId) && entry.zoneId > 0 && entry.seats.length > 0);
  }

  if (Number.isSafeInteger(ZONE_ID) && ZONE_ID > 0 && SEAT_LABELS.length > 0) {
    return [{ zoneId: ZONE_ID, zoneName: SEATED_ZONE_NAME, seats: SEAT_LABELS }];
  }

  return [];
}

export const ZONE_POOLS = loadZonePools();

function loadSessions() {
  const rawSessions = __ENV.K6_SESSIONS_FILE
    ? open(__ENV.K6_SESSIONS_FILE)
    : __ENV.K6_SESSIONS;

  if (!rawSessions) {
    return [];
  }

  let sessions;
  try {
    sessions = JSON.parse(rawSessions);
  } catch {
    throw new Error('K6_SESSIONS / K6_SESSIONS_FILE must be a JSON array of { "cookieHeader", "csrfToken" } objects.');
  }

  if (!Array.isArray(sessions) || sessions.some((session) => (
    !session
    || typeof session.cookieHeader !== 'string'
    || !session.cookieHeader.trim()
    || /[\r\n]/.test(session.cookieHeader)
    || typeof session.csrfToken !== 'string'
    || !session.csrfToken.trim()
  ))) {
    throw new Error('Every K6_SESSIONS entry needs a cookieHeader and csrfToken.');
  }
  if (new Set(sessions.map((session) => session.cookieHeader)).size !== sessions.length) {
    throw new Error('K6_SESSIONS must use a distinct authenticated cookie for each VU.');
  }

  return sessions;
}

const testSessions = loadSessions();

export function assertLoadProfile(maxVUs) {
  if (!Number.isInteger(maxVUs)
    || maxVUs < MINIMUM_VIRTUAL_USERS
    || maxVUs > MAXIMUM_VIRTUAL_USERS) {
    throw new Error(`The local test profile must use between ${MINIMUM_VIRTUAL_USERS} and ${MAXIMUM_VIRTUAL_USERS} VUs.`);
  }
  if (maxVUs > 10 && __ENV.K6_ALLOW_HIGH_LOAD !== 'true') {
    throw new Error('Set K6_ALLOW_HIGH_LOAD=true to run a high-load profile against the local test instance.');
  }
}

export function assertZoneConfigured() {
  if (ZONE_POOLS.length === 0 && (!Number.isSafeInteger(ZONE_ID) || ZONE_ID < 1)) {
    throw new Error('ZONE_ID or ZONE_SEATS/ZONE_SEATS_FILE must be configured with real zone ID(s) belonging to CONCERT_ID.');
  }
}

export function getEligibleZonePools(minSeatsPerZone = 1) {
  return ZONE_POOLS
    .filter((pool) => pool.seats.length >= minSeatsPerZone)
    .sort((a, b) => b.seats.length - a.seats.length);
}

export function assertSeatPool(minimumCount, minimumZones = 1) {
  const totalSeats = ZONE_POOLS.reduce((sum, pool) => sum + pool.seats.length, 0);
  if (ZONE_POOLS.length < minimumZones) {
    throw new Error(`Need at least ${minimumZones} seated zone(s) in ZONE_POOLS (found ${ZONE_POOLS.length}).`);
  }
  if (totalSeats < minimumCount) {
    throw new Error(`Need at least ${minimumCount} real, unique seats across ZONE_POOLS (found ${totalSeats}).`);
  }
}

export function assertZonePoolRequirements({ minZones = 1, minSeatsPerZone = 1, minTotalSeats = 1 } = {}) {
  const totalSeats = ZONE_POOLS.reduce((sum, pool) => sum + pool.seats.length, 0);
  const eligible = getEligibleZonePools(minSeatsPerZone);
  if (eligible.length < minZones) {
    throw new Error(
      `Need at least ${minZones} seated zone(s) with >= ${minSeatsPerZone} seats each (found ${eligible.length} eligible out of ${ZONE_POOLS.length}).`,
    );
  }
  if (totalSeats < minTotalSeats) {
    throw new Error(
      `Need at least ${minTotalSeats} real, unique seats across ZONE_POOLS (found ${totalSeats}).`,
    );
  }
}

export function assertSessionPool(minimumCount) {
  if (testSessions.length < minimumCount) {
    throw new Error(`K6_SESSIONS needs at least ${minimumCount} authenticated test sessions (found ${testSessions.length}).`);
  }
}

export function getTargetSeat(index) {
  return getTargetSeatAssignment(index).seatLabel;
}

export function getTargetSeatAssignment(index) {
  if (ZONE_POOLS.length === 0) {
    throw new Error('Set ZONE_ID + SEAT_LABELS or ZONE_SEATS / ZONE_SEATS_FILE with real seats.');
  }

  let offset = index;
  for (const pool of ZONE_POOLS) {
    if (offset < pool.seats.length) {
      return { zoneId: pool.zoneId, seatLabel: pool.seats[offset] };
    }
    offset -= pool.seats.length;
  }

  const fallbackPool = ZONE_POOLS[index % ZONE_POOLS.length];
  return {
    zoneId: fallbackPool.zoneId,
    seatLabel: fallbackPool.seats[index % fallbackPool.seats.length],
  };
}

/**
 * Assign a unique single seat ensuring no more than `maxPerZone` VUs target the same zone.
 * Used by TS-PERF-01 (PERF-001, PERF-002, PERF-007) per spec V1.14.0.
 */
export function getZoneCappedSeatAssignment(vuNumber, maxPerZone = 200) {
  const eligible = getEligibleZonePools(maxPerZone);
  if (eligible.length === 0) {
    throw new Error(`No zone has at least ${maxPerZone} unique seats in ZONE_POOLS.`);
  }

  const poolIndex = Math.floor((vuNumber - 1) / maxPerZone);
  const localIndex = (vuNumber - 1) % maxPerZone;
  if (poolIndex >= eligible.length) {
    throw new Error(
      `VU ${vuNumber} exceeds capacity with max ${maxPerZone} VUs/zone across ${eligible.length} eligible zone(s).`,
    );
  }

  const pool = eligible[poolIndex];
  return {
    zoneId: pool.zoneId,
    zoneName: pool.zoneName,
    seatLabel: pool.seats[localIndex],
  };
}

/**
 * Assign a contiguous slice of `seatsPerBooking` unique seats from a single zone for a VU.
 * `zoneRanges` optionally maps VU ranges (1-based) to eligible zone pool indices,
 * e.g. [[1, 200], [201, 400]] or 5 zones for PERF-006.
 */
export function getBookingSeatAllocation(
  vuNumber,
  seatsPerBooking = 4,
  zoneRanges = null,
  randomContention = false,
  minSeatsPerZone = 0,
) {
  const pools = minSeatsPerZone > 0 ? getEligibleZonePools(minSeatsPerZone) : ZONE_POOLS;
  if (pools.length === 0) {
    throw new Error(
      minSeatsPerZone > 0
        ? `No zone in ZONE_POOLS has at least ${minSeatsPerZone} seats.`
        : 'ZONE_POOLS is empty. Configure ZONE_ID+SEAT_LABELS or ZONE_SEATS / ZONE_SEATS_FILE.',
    );
  }

  let poolIndex = 0;
  let localVuIndex = vuNumber - 1;

  if (Array.isArray(zoneRanges) && zoneRanges.length > 0) {
    let matched = false;
    for (let idx = 0; idx < zoneRanges.length; idx += 1) {
      const [startVu, endVu] = zoneRanges[idx];
      if (vuNumber >= startVu && vuNumber <= endVu) {
        poolIndex = idx % pools.length;
        localVuIndex = vuNumber - startVu;
        matched = true;
        break;
      }
    }
    if (!matched) {
      poolIndex = (vuNumber - 1) % pools.length;
      localVuIndex = Math.floor((vuNumber - 1) / pools.length);
    }
  }

  const pool = pools[poolIndex];
  if (pool.seats.length < seatsPerBooking) {
    throw new Error(`Zone ${pool.zoneId} only has ${pool.seats.length} seats; need at least ${seatsPerBooking}.`);
  }

  if (randomContention) {
    const picked = [];
    const maxStart = pool.seats.length - seatsPerBooking;
    const start = maxStart > 0 ? Math.floor(Math.random() * (maxStart + 1)) : 0;
    for (let i = 0; i < seatsPerBooking; i += 1) {
      picked.push(pool.seats[(start + i) % pool.seats.length]);
    }
    return { zoneId: pool.zoneId, seats: picked };
  }

  const startIdx = (localVuIndex * seatsPerBooking) % pool.seats.length;
  const picked = [];
  for (let i = 0; i < seatsPerBooking; i += 1) {
    picked.push(pool.seats[(startIdx + i) % pool.seats.length]);
  }
  return { zoneId: pool.zoneId, seats: picked };
}

/**
 * Pick `seatCount` fresh available seats in `zoneId` using the latest seat-status JSON response.
 * Seats do not need to be adjacent. Returns `null` when confirmed available seats in the zone
 * are fewer than `seatCount` (never falls back to `pool.seats` when seat-status reports insufficient seats).
 * If `zoneStatus` is missing (e.g. transient seat-status fetch failure), picks from `pool.seats` excluding `excludedSeats`.
 */
export function pickFreshSeatsForZone(zoneId, seatCount, seatStatusJson, excludedSeats = new Set(), attemptOffset = 0) {
  const pool = ZONE_POOLS.find((entry) => entry.zoneId === Number(zoneId));
  if (!pool || pool.seats.length < seatCount) {
    return null;
  }

  const zoneStatus = Array.isArray(seatStatusJson?.zones)
    ? seatStatusJson.zones.find((item) => Number(item.zone_id) === Number(zoneId))
    : null;

  let source;
  if (zoneStatus) {
    const unavailable = new Set();
    if (Array.isArray(zoneStatus.occupied)) {
      zoneStatus.occupied.forEach((label) => unavailable.add(String(label)));
    }
    if (Array.isArray(zoneStatus.pending)) {
      zoneStatus.pending.forEach((label) => unavailable.add(String(label)));
    }

    const allAvailable = pool.seats.filter((label) => !unavailable.has(label));
    if (allAvailable.length < seatCount) {
      return null;
    }

    const freshUnexcluded = allAvailable.filter((label) => !excludedSeats.has(label));
    source = freshUnexcluded.length >= seatCount ? freshUnexcluded : allAvailable;
  } else {
    const unexcluded = pool.seats.filter((label) => !excludedSeats.has(label));
    if (unexcluded.length < seatCount) {
      return null;
    }
    source = unexcluded;
  }

  const picked = [];
  const start = Math.floor(Math.random() * source.length + attemptOffset * seatCount) % source.length;
  for (let i = 0; i < source.length && picked.length < seatCount; i += 1) {
    const label = source[(start + i) % source.length];
    if (!picked.includes(label)) {
      picked.push(label);
    }
  }

  return picked.length === seatCount ? picked : null;
}

export function buildBookingPayload(seatLabelsToBook, zoneIdOverride = null) {
  const targetZoneId = zoneIdOverride ?? ZONE_ID ?? ZONE_POOLS[0]?.zoneId;
  if (!Number.isSafeInteger(targetZoneId) || targetZoneId < 1) {
    throw new Error('ZONE_ID must be set to a real zone ID belonging to CONCERT_ID.');
  }
  if (!Array.isArray(seatLabelsToBook) || seatLabelsToBook.length === 0) {
    throw new Error('A booking needs at least one real seat label.');
  }

  return {
    concert_id: CONCERT_ID,
    zone_id: targetZoneId,
    seats: seatLabelsToBook,
  };
}

export function getSessionForVu(vuNumber = __VU) {
  if (testSessions.length === 0) {
    throw new Error('Set K6_SESSIONS to authenticated test-session cookies and CSRF tokens before booking tests.');
  }
  return testSessions[(vuNumber - 1) % testSessions.length];
}

export function authenticatedJsonParams(tagName, extraTags = {}, jar = null) {
  const session = getSessionForVu(__VU);
  const params = {
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Cookie: session.cookieHeader,
      'X-CSRF-TOKEN': session.csrfToken,
    },
    tags: { name: tagName, ...extraTags },
  };
  if (jar) {
    params.jar = jar;
  }
  return params;
}

export function authenticatedGetParams(tagName, extraTags = {}, jar = null, redirects = null) {
  const session = getSessionForVu(__VU);
  const params = {
    headers: {
      Accept: 'application/json,text/html',
      Cookie: session.cookieHeader,
    },
    tags: { name: tagName, ...extraTags },
  };
  if (jar) {
    params.jar = jar;
  }
  if (redirects !== null) {
    params.redirects = redirects;
  }
  return params;
}

export function resolvePaymockUrl(rawUrl) {
  if (!rawUrl || typeof rawUrl !== 'string') {
    return null;
  }
  const match = rawUrl.match(/^https?:\/\/[^\/]+(\/.*)$/i);
  const path = match ? match[1] : (rawUrl.startsWith('/') ? rawUrl : `/${rawUrl}`);
  return `${PAYMOCK_URL}${path}`;
}

export function extractPaymockPublicId(checkoutUrl) {
  if (!checkoutUrl || typeof checkoutUrl !== 'string') {
    return null;
  }
  const cleaned = checkoutUrl.split('?')[0].replace(/\/+$/, '');
  const parts = cleaned.split('/');
  return parts[parts.length - 1] || null;
}

export function acceptBookingConflicts(http) {
  http.setResponseCallback(http.expectedStatuses(200, 201, 204, 302, 409));
}

export function randomThinkTime(min, max) {
  return Math.random() * (max - min) + min;
}
