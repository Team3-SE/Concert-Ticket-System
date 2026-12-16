const configuredBaseUrl = (__ENV.BASE_URL || 'http://127.0.0.1:8080').trim();
const MINIMUM_VIRTUAL_USERS = 1;
const MAXIMUM_VIRTUAL_USERS = 3000;
const urlMatch = configuredBaseUrl.match(/^(https?:)\/\/([^\/?#]+)(\/[^?#]*)?(\?[^#]*)?(#.*)?$/i);
if (!urlMatch) {
  throw new Error('BASE_URL must be a valid local HTTP(S) URL.');
}

const protocol = urlMatch[1].toLowerCase();
const authority = urlMatch[2];
const pathname = urlMatch[3] || '/';
const search = urlMatch[4] || '';
const hash = urlMatch[5] || '';

if (authority.includes('@')) {
  throw new Error('BASE_URL must not contain credentials.');
}

let hostname = authority;
if (authority.startsWith('[')) {
  const endBracket = authority.indexOf(']');
  if (endBracket === -1) {
    throw new Error('BASE_URL has an invalid IPv6 host.');
  }
  hostname = authority.slice(0, endBracket + 1);
} else {
  const colonIndex = authority.indexOf(':');
  if (colonIndex !== -1) {
    hostname = authority.slice(0, colonIndex);
  }
}

const parsedBaseUrl = {
  protocol,
  hostname,
  pathname,
  search,
  hash,
  origin: `${protocol}//${authority}`,
};

const localHosts = ['localhost', '127.0.0.1', '::1', '[::1]'];
const deployedHosts = __ENV.K6_ALLOW_DEPLOYED_TARGET === 'true' ? ['10.80.7.17'] : [];
const allowedHosts = [...localHosts, ...deployedHosts];
if (!['http:', 'https:'].includes(parsedBaseUrl.protocol)
  || !allowedHosts.includes(parsedBaseUrl.hostname)
  || parsedBaseUrl.pathname !== '/'
  || parsedBaseUrl.search
  || parsedBaseUrl.hash) {
  throw new Error('k6 tests are restricted to local hosts (or 10.80.7.17 with K6_ALLOW_DEPLOYED_TARGET=true).');
}

export const BASE_URL = parsedBaseUrl.origin;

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
  if (!Number.isSafeInteger(ZONE_ID) || ZONE_ID < 1) {
    throw new Error('ZONE_ID must be set to a real zone ID belonging to CONCERT_ID.');
  }
}

export function assertSeatPool(minimumCount) {
  if (SEAT_LABELS.length < minimumCount) {
    throw new Error(`SEAT_LABELS needs at least ${minimumCount} real, unique labels from ZONE_ID.`);
  }
}

export function assertSessionPool(minimumCount) {
  if (testSessions.length < minimumCount) {
    throw new Error(`K6_SESSIONS needs at least ${minimumCount} authenticated test sessions.`);
  }
}

export function getTargetSeat(index) {
  if (SEAT_LABELS.length === 0) {
    throw new Error('Set SEAT_LABELS to real seat labels from the selected zone.');
  }
  return SEAT_LABELS[((index % SEAT_LABELS.length) + SEAT_LABELS.length) % SEAT_LABELS.length];
}

export function buildBookingPayload(seatLabelsToBook) {
  assertZoneConfigured();
  if (!Array.isArray(seatLabelsToBook) || seatLabelsToBook.length === 0) {
    throw new Error('A booking needs at least one real seat label.');
  }

  return {
    concert_id: CONCERT_ID,
    zone_id: ZONE_ID,
    seats: seatLabelsToBook,
  };
}

export function authenticatedJsonParams(tagName) {
  if (testSessions.length === 0) {
    throw new Error('Set K6_SESSIONS to authenticated test-session cookies and CSRF tokens before booking tests.');
  }

  const session = testSessions[(__VU - 1) % testSessions.length];
  return {
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Cookie: session.cookieHeader,
      'X-CSRF-TOKEN': session.csrfToken,
    },
    tags: { name: tagName },
  };
}

export function acceptBookingConflicts(http) {
  http.setResponseCallback(http.expectedStatuses(200, 201, 204, 409));
}

export function randomThinkTime(min, max) {
  return Math.random() * (max - min) + min;
}
