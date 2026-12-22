import { browser } from 'k6/browser';
import { check, sleep } from 'k6';
import exec from 'k6/execution';
import { Rate, Trend } from 'k6/metrics';
import { BASE_URL, CONCERT_ID, SEATED_ZONE_NAME } from './config.js';

export const bookingInitialLoadDuration = new Trend('booking_initial_load_duration', true);
export const seatMapRenderDuration = new Trend('seat_map_render_duration', true);
export const allZonesRenderComplete = new Rate('all_zones_render_complete');

const BROWSER_SCREENSHOT = __ENV.BROWSER_SCREENSHOT !== 'false';
const BROWSER_SCREENSHOT_DIR = (__ENV.BROWSER_SCREENSHOT_DIR || 'reports/screenshots').replace(/[\\/]+$/, '');
const BROWSER_WAIT_TIMEOUT_MS = Number(__ENV.BROWSER_WAIT_TIMEOUT_MS) || 15000;
const BROWSER_VIEWPORT = {
  width: Number(__ENV.BROWSER_VIEWPORT_WIDTH) || 1440,
  height: Number(__ENV.BROWSER_VIEWPORT_HEIGHT) || 900,
};

function sanitizeFilePart(value) {
  return String(value || 'unknown')
    .trim()
    .replace(/[^a-zA-Z0-9\u0E00-\u0E7F_-]+/g, '_')
    .replace(/^_+|_+$/g, '') || 'zone';
}

function shouldCaptureScreenshot() {
  if (!BROWSER_SCREENSHOT) return false;
  if (__ENV.BROWSER_SCREENSHOT_ALL_VUS === 'true') return true;
  return exec.scenario.iterationInTest === 0;
}

async function captureScreenshot(page, caseTag, stepKey) {
  const safeCase = sanitizeFilePart(caseTag);
  const safeStep = sanitizeFilePart(stepKey);
  const path = `${BROWSER_SCREENSHOT_DIR}/${safeCase}_${safeStep}.png`;
  try {
    await page.screenshot({ path, fullPage: true });
    console.log(`[browser-probe] screenshot saved: ${path}`);
  } catch (err) {
    console.warn(`[browser-probe] screenshot skipped (${path}): ${err.message || err}`);
  }
}

/**
 * Wait inside the browser until initial /booking page (before clicking any zone)
 * has finished rendering the zone overview image, zone table, zone buttons, fonts, and paint.
 */
async function waitForInitialBookingReady(page, timeoutMs) {
  return page.evaluate(async (limitMs) => {
    const deadline = performance.now() + limitMs;
    const waitFrame = () => new Promise((resolve) => requestAnimationFrame(resolve));
    const waitTick = (ms = 50) => new Promise((resolve) => setTimeout(resolve, ms));

    let lastStatus = { ok: false, reason: 'timeout', zoneTableRows: 0, zoneButtons: 0, pendingImages: 0 };

    while (performance.now() < deadline) {
      const zoneButtons = Array.from(document.querySelectorAll('button')).filter((btn) =>
        (btn.getAttribute('@click') || '').includes('selectZoneByName')
      );
      const zoneRows = Array.from(document.querySelectorAll('tr[data-zone-id]'));
      const images = Array.from(document.querySelectorAll('img')).filter((img) => {
        const rect = img.getBoundingClientRect();
        return rect.width > 0 || rect.height > 0 || img.getAttribute('alt')?.includes('ผังที่นั่ง');
      });
      const pendingImages = images.filter((img) => !img.complete || img.naturalWidth === 0).length;

      lastStatus = {
        ok: false,
        reason: 'waiting',
        zoneTableRows: zoneRows.length,
        zoneButtons: zoneButtons.length,
        pendingImages,
      };

      const hasZones = zoneRows.length > 0 && zoneButtons.length >= zoneRows.length;
      if (hasZones && pendingImages === 0) {
        if (document.fonts && document.fonts.ready) {
          await Promise.race([document.fonts.ready, waitTick(500)]);
        }
        await waitFrame();
        await waitFrame();
        return {
          ...lastStatus,
          ok: true,
          reason: 'ready',
          zones: zoneButtons.map((btn) => btn.textContent.trim()),
        };
      }
      await waitTick(50);
    }

    return lastStatus;
  }, timeoutMs);
}

/**
 * Wait inside the browser until the currently selected zone is completely and clearly rendered:
 * - SEATED zone: .seat-map-transparent-box visible, stage & legend rendered, ALL seat buttons
 *   (rows.length * totalSeats) rendered in DOM with non-zero bounding boxes, plus double rAF paint.
 * - STANDING zone: STANDING card, remaining counter, and +/- buttons visible, plus double rAF paint.
 */
async function waitForSelectedZoneReady(page, zoneName, timeoutMs) {
  return page.evaluate(async (args) => {
    const { targetZoneName, limitMs } = args;
    const deadline = performance.now() + limitMs;
    const waitFrame = () => new Promise((resolve) => requestAnimationFrame(resolve));
    const waitTick = (ms = 40) => new Promise((resolve) => setTimeout(resolve, ms));

    const getAlpineData = () => {
      try {
        if (window.Alpine && typeof window.Alpine.$data === 'function') {
          return window.Alpine.$data(document.body);
        }
      } catch (_) {
        /* ignore */
      }
      return null;
    };

    let lastStatus = { ok: false, zoneName: targetZoneName, zoneType: 'UNKNOWN', expectedSeats: 0, renderedSeats: 0 };

    while (performance.now() < deadline) {
      const data = getAlpineData();
      const selected = data?.selectedZone || null;
      const zoneMatches = !selected || !targetZoneName || String(selected.name || '').trim() === targetZoneName;
      const zoneType = selected?.zone_type === 'STANDING' ? 'STANDING' : 'SEATED';

      if (zoneMatches && zoneType === 'STANDING') {
        const hasStandingHeader = Array.from(document.querySelectorAll('span')).some(
          (el) => el.textContent.trim() === 'STANDING' && el.getBoundingClientRect().width > 0
        );
        const ticketCard = document.querySelector('h3.section-label');
        if (hasStandingHeader && ticketCard) {
          await waitFrame();
          await waitFrame();
          return { ok: true, zoneName: targetZoneName, zoneType: 'STANDING', expectedSeats: 0, renderedSeats: 0 };
        }
        lastStatus = { ok: false, zoneName: targetZoneName, zoneType: 'STANDING', expectedSeats: 0, renderedSeats: 0 };
        await waitTick(40);
        continue;
      }

      if (zoneMatches) {
        const box = document.querySelector('.seat-map-transparent-box');
        const seatButtons = box ? Array.from(box.querySelectorAll('.seat-icon-shape')) : [];
        const stage = box ? box.querySelector('.seat-stage') : null;
        const legendIcons = box ? box.querySelectorAll('.seat-legend-icon') : [];

        let expectedSeats = 0;
        if (data && Array.isArray(data.rows) && Number(data.totalSeats) > 0) {
          expectedSeats = data.rows.length * Number(data.totalSeats);
        }

        const boxVisible = Boolean(box && box.getBoundingClientRect().width > 0 && box.getBoundingClientRect().height > 0);
        const countMatches = expectedSeats > 0 ? seatButtons.length === expectedSeats : seatButtons.length > 0;
        const allSeatsSized =
          seatButtons.length > 0 &&
          seatButtons.every((el) => {
            const r = el.getBoundingClientRect();
            return r.width > 0 && r.height > 0;
          });
        const stageVisible = Boolean(stage && stage.getBoundingClientRect().width > 0);
        const legendReady = legendIcons.length >= 3;

        lastStatus = {
          ok: false,
          zoneName: targetZoneName,
          zoneType: 'SEATED',
          expectedSeats,
          renderedSeats: seatButtons.length,
          boxVisible,
          allSeatsSized,
          stageVisible,
          legendReady,
        };

        if (boxVisible && countMatches && allSeatsSized && stageVisible && legendReady) {
          await waitFrame();
          await waitFrame();
          return { ...lastStatus, ok: true };
        }
      }

      await waitTick(40);
    }

    return lastStatus;
  }, { targetZoneName: zoneName, limitMs: timeoutMs });
}

/**
 * Click a zone selector button by exact trimmed text.
 */
async function clickZoneButtonByName(page, zoneName) {
  return page.evaluate((name) => {
    const buttons = Array.from(document.querySelectorAll('button')).filter((btn) =>
      (btn.getAttribute('@click') || '').includes('selectZoneByName')
    );
    const target = buttons.find((btn) => btn.textContent.trim() === name);
    if (!target) return false;
    target.scrollIntoView({ behavior: 'instant', block: 'center' });
    target.click();
    return true;
  }, zoneName);
}

/**
 * Measure:
 * 1) Initial /booking?concert_id={CONCERT_ID} load (before selecting any zone)
 *    including zone-overview image, zone table, zone buttons, fonts, and paint.
 * 2) Clicking EVERY zone (SEATED and STANDING) on the page and waiting until
 *    each zone's seat map / standing card renders completely and clearly.
 * Saves full-page verification screenshots once per scenario when BROWSER_SCREENSHOT !== 'false'.
 */
export async function probeSeatMapRender(tags = {}, enforceThreshold = false, caseTag = 'browser_probe') {
  const page = await browser.newPage();
  const captureNow = shouldCaptureScreenshot();
  let allComplete = true;

  try {
    await page.setViewportSize(BROWSER_VIEWPORT);

    /* 1) Initial landing page after clicking Buy Ticket (before selecting any zone) */
    const initialStart = Date.now();
    await page.goto(`${BASE_URL}/booking?concert_id=${CONCERT_ID}`, {
      waitUntil: 'domcontentloaded',
      timeout: 45000,
    });
    const initialStatus = await waitForInitialBookingReady(page, BROWSER_WAIT_TIMEOUT_MS);
    const initialDuration = Date.now() - initialStart;
    bookingInitialLoadDuration.add(initialDuration, { ...tags, stage: 'initial_no_zone' });

    if (!initialStatus.ok) {
      allComplete = false;
      console.warn(`[browser-probe] initial load incomplete: ${JSON.stringify(initialStatus)}`);
    }

    if (enforceThreshold) {
      check(initialStatus, {
        'initial booking page rendered completely': (s) => s.ok === true,
        'initial booking page rendered within 2 seconds': () => initialDuration <= 2000,
      });
    } else {
      check(initialStatus, {
        'initial booking page rendered completely': (s) => s.ok === true,
      });
    }

    if (captureNow) {
      await captureScreenshot(page, caseTag, '00_initial');
    }

    /* 2) Loop through EVERY zone button on the page */
    const zoneNames = Array.isArray(initialStatus.zones) ? initialStatus.zones : [];
    if (zoneNames.length === 0) {
      allComplete = false;
    }

    for (let i = 0; i < zoneNames.length; i += 1) {
      const zoneName = zoneNames[i];
      const zoneStart = Date.now();
      const clicked = await clickZoneButtonByName(page, zoneName);
      if (!clicked) {
        allComplete = false;
        check(false, { [`zone button found: ${zoneName}`]: () => false });
        continue;
      }

      const zoneStatus = await waitForSelectedZoneReady(page, zoneName, BROWSER_WAIT_TIMEOUT_MS);
      const zoneDuration = Date.now() - zoneStart;
      const zoneTags = {
        ...tags,
        zone: zoneName,
        zone_type: zoneStatus.zoneType || 'UNKNOWN',
      };
      seatMapRenderDuration.add(zoneDuration, zoneTags);

      if (!zoneStatus.ok) {
        allComplete = false;
        console.warn(`[browser-probe] zone render incomplete (${zoneName}): ${JSON.stringify(zoneStatus)}`);
      }

      if (enforceThreshold) {
        check(zoneStatus, {
          'zone seat map rendered completely': (s) => s.ok === true,
          'zone seat map rendered within 2 seconds': () => zoneDuration <= 2000,
        });
      } else {
        check(zoneStatus, {
          'zone seat map rendered completely': (s) => s.ok === true,
        });
      }

      if (captureNow) {
        const idx = String(i + 1).padStart(2, '0');
        await captureScreenshot(page, caseTag, `${idx}_zone_${zoneName}`);
      }
    }

    allZonesRenderComplete.add(allComplete ? 1 : 0, tags);
  } finally {
    await page.close();
  }

  sleep(2);
}

/**
 * Observe /booking?concert_id={CONCERT_ID} for seat map updates during seat release window.
 */
export async function probeSeatReleaseScreen(tags = {}) {
  const page = await browser.newPage();
  try {
    await page.setViewportSize(BROWSER_VIEWPORT);
    await page.goto(`${BASE_URL}/booking?concert_id=${CONCERT_ID}`, {
      waitUntil: 'domcontentloaded',
      timeout: 45000,
    });
    const initialStatus = await waitForInitialBookingReady(page, BROWSER_WAIT_TIMEOUT_MS);
    const zoneNames = Array.isArray(initialStatus.zones) ? initialStatus.zones : [];
    const targetName =
      (SEATED_ZONE_NAME && zoneNames.includes(SEATED_ZONE_NAME) ? SEATED_ZONE_NAME : zoneNames[0]) || '';
    if (targetName) {
      await clickZoneButtonByName(page, targetName);
      await waitForSelectedZoneReady(page, targetName, BROWSER_WAIT_TIMEOUT_MS);
    }
    sleep(5);
  } finally {
    await page.close();
  }
}
