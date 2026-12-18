import { browser } from 'k6/browser';
import { check, sleep } from 'k6';
import { Trend } from 'k6/metrics';
import { BASE_URL, CONCERT_ID, SEATED_ZONE_NAME } from './config.js';

export const seatMapRenderDuration = new Trend('seat_map_render_duration', true);

/**
 * Open /booking?concert_id={CONCERT_ID}, select a SEATED zone (since booking.blade.php
 * starts with selectedZone = null and only renders .seat-map-transparent-box after clicking a zone),
 * and measure until .seat-map-transparent-box .seat-icon-shape is visible.
 */
export async function probeSeatMapRender(tags = {}, enforceThreshold = false) {
  const page = await browser.newPage();
  try {
    const startedAt = Date.now();
    await page.goto(`${BASE_URL}/booking?concert_id=${CONCERT_ID}`, { waitUntil: 'domcontentloaded' });

    const clickedZone = await page.evaluate((preferredName) => {
      const buttons = Array.from(document.querySelectorAll('button'));
      const zoneButtons = buttons.filter((btn) => {
        const attr = btn.getAttribute('@click') || '';
        return attr.includes('selectZoneByName');
      });
      if (zoneButtons.length === 0) return false;
      const target = preferredName
        ? zoneButtons.find((b) => b.textContent.trim() === preferredName) || zoneButtons[0]
        : zoneButtons[0];
      target.click();
      return true;
    }, SEATED_ZONE_NAME);

    if (clickedZone) {
      await page.waitForSelector('.seat-map-transparent-box .seat-icon-shape', { timeout: 10000 });
    } else {
      await page.waitForSelector('.seat-map-transparent-box', { timeout: 10000 });
    }

    const duration = Date.now() - startedAt;
    seatMapRenderDuration.add(duration, tags);
    if (enforceThreshold) {
      check(duration, { 'seat map rendered within 2 seconds': (v) => v <= 2000 });
    } else {
      check(duration, { 'seat map rendered on screen': (v) => v > 0 });
    }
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
    await page.goto(`${BASE_URL}/booking?concert_id=${CONCERT_ID}`, { waitUntil: 'domcontentloaded' });
    await page.evaluate((preferredName) => {
      const buttons = Array.from(document.querySelectorAll('button'));
      const zoneButtons = buttons.filter((btn) => (btn.getAttribute('@click') || '').includes('selectZoneByName'));
      if (zoneButtons.length > 0) {
        const target = preferredName
          ? zoneButtons.find((b) => b.textContent.trim() === preferredName) || zoneButtons[0]
          : zoneButtons[0];
        target.click();
      }
    }, SEATED_ZONE_NAME);
    await page.waitForSelector('.seat-map-transparent-box', { timeout: 10000 });
    sleep(5);
  } finally {
    await page.close();
  }
}
