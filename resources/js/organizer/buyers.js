/**
 * buyers.js
 * หน้ารายการผู้ซื้อตั๋ว (organizer/buyers/index): ขั้นตอน "ออกตั๋วใหม่" (เปลี่ยนที่นั่ง)
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา
 */

/*
 * กดปุ่ม → โหลดข้อมูลผู้ซื้อ + ผังที่นั่ง → เลือกที่นั่งใหม่ → ยืนยัน 2 ชั้น → ส่งคำขอ → แจ้งผล แล้วโหลดหน้าใหม่
 * ตั๋วโซนยืน: ไม่มีผังที่นั่ง ออกเลขตั๋ว + QR ใหม่อย่างเดียว (กรณีตั๋วหาย/QR หลุด) กดยืนยันได้ทันที
 * เปิด/ปิด popup ผ่าน modal.js และ confirm-dialog.js, วาดผังผ่าน seat-map.js
 *
 * JSON ที่ backend ต้องคืน
 * GET  organizer.buyers.tickets.seat-map (ส่ง ?zone_id= เมื่อเปลี่ยนโซนใน popup)
 *   { ticket: { id, order_code, ticket_code, zone_name: 'ELF-2', seat_label: 'C12', is_standing: false },
 *     buyer: { name, phone }, payment_status: { value: 'paid', label: 'ชำระเงินแล้ว' },
 *     zone_id: 3, zones: [{ id: 3, name: 'ELF-2', color: '#1f3fa0' }, ...],   // เฉพาะโซนที่ราคาเท่ากับ booking.zone_price_snapshot
 *     seat_map: { zone, columns, currentSeatId, rows } }       // รูปแบบตาม partials/backoffice/seat-map
 *   ตั๋วโซนยืน: ticket.is_standing = true, ticket.seat_label = null, zones = [], seat_map = null
 * POST organizer.buyers.tickets.reissue  body { seat_id }   (โซนยืน: body {} ไม่มี seat_id = ออกเลขตั๋ว + QR ใหม่ที่เดิม)
 *   200 { ok: true, ticketCode, seatLabel } | 422 { message }
 */

import { openModal, closeModal } from '../backoffice/modal.js';
import { openConfirm } from '../backoffice/confirm-dialog.js';
import { renderSeatMap, showSeatMapMessage } from '../backoffice/seat-map.js';
import { setSelectValue } from '../backoffice/select.js';

// ตัวแทน id ตั๋วใน URL ที่ Blade ส่งมา (data-seat-map-url / data-reissue-url)
const TICKET_PLACEHOLDER = '__TICKET__';
// สีกล่องโซนเมื่อโซนไม่มีสี (ตรงกับ --bo-zone-default ใน css/backoffice/variables.css)
const DEFAULT_ZONE_COLOR = '#4d7ee0';
const NO_SEAT_TEXT = 'ยังไม่ได้เลือก';

(() => {
  const page = document.querySelector('.page-organizer-buyers');
  if (!page) return;

  const root = page.querySelector('.buyers-page');
  const modal = document.getElementById('reissueModal');
  if (!root || !modal) return;

  const seatMapBox = modal.querySelector('[data-seat-map]');
  const zoneSelect = modal.querySelector('[data-reissue-zone]');
  const zoneOptions = modal.querySelector('[data-reissue-zone-options]');
  const zoneInput = zoneSelect.querySelector('[data-select-input]');
  const zoneSwatch = zoneSelect.querySelector('[data-reissue-zone-swatch]');
  const newSeatText = modal.querySelector('[data-reissue-new-seat]');
  const mapSection = modal.querySelector('[data-reissue-map]');
  const standingNotice = modal.querySelector('[data-reissue-standing]');
  const submitButton = modal.querySelector('[data-reissue-submit]');
  const errorBox = modal.querySelector('[data-reissue-error]');
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

  const state = { ticketId: null, seatId: null, busy: false, zones: [], standing: false, seatText: '' };

  /**
   * buildTicketUrl(template, ticketId)
   * แทน __TICKET__ ใน URL ที่ Blade ส่งมา ด้วย id ตั๋ว
   * param : template, ticketId
   * return : string
   */
  const buildTicketUrl = (template, ticketId) => template.replace(TICKET_PLACEHOLDER, encodeURIComponent(ticketId));

  /**
   * requestJson(url, options)
   * เรียก fetch แล้วแปลงผลเป็น JSON; ถ้า status ไม่ใช่ 2xx จะ throw Error พร้อมข้อความจาก server
   * param : url, options
   * return : Promise<Object>
   */
  const requestJson = async (url, options = {}) => {
    let response;
    try {
      response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(options.headers ?? {}) },
      });
    } catch {
      throw new Error('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาตรวจสอบการเชื่อมต่ออินเทอร์เน็ตแล้วลองใหม่อีกครั้ง');
    }

    // คำตอบที่ไม่ใช่ JSON (เช่น หน้า error ของ server) ถือเป็นข้อมูลว่าง แล้วใช้ข้อความตาม status แทน
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
      const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
      throw new Error(firstError || data.message || `ทำรายการไม่สำเร็จ (รหัส ${response.status}) กรุณาลองใหม่อีกครั้ง`);
    }
    return data;
  };

  /**
   * setField(name, value)
   * ใส่ข้อความลงทุกช่องที่มี data-reissue-field="{name}"
   * param : name, value
   * return : -
   */
  const setField = (name, value) => {
    modal.querySelectorAll(`[data-reissue-field="${name}"]`).forEach((node) => {
      node.textContent = value || '-';
    });
  };

  /**
   * showError(message)
   * แสดง/ซ่อนข้อความผิดพลาดใน popup
   * param : message (ว่าง = ซ่อน)
   * return : -
   */
  const showError = (message) => {
    errorBox.textContent = message || '';
    errorBox.hidden = !message;
  };

  /**
   * resetSelection()
   * ล้างที่นั่งใหม่ที่เลือก และปิดปุ่มยืนยัน
   * param : -
   * return : -
   */
  const resetSelection = () => {
    // โซนยืนไม่ต้องเลือกที่นั่ง: "ตั๋วใหม่" คือที่เดิมแต่ได้เลขตั๋ว + QR ใหม่ กดยืนยันได้ทันที
    const ready = state.standing;
    state.seatId = null;
    newSeatText.textContent = ready ? `${state.seatText} (เลขตั๋ว + QR ใหม่)` : NO_SEAT_TEXT;
    newSeatText.closest('.buyers-reissue__seat').classList.toggle('is-picked', ready);
    submitButton.disabled = !ready;
  };

  /**
   * setStandingMode(standing)
   * สลับ popup ระหว่างโหมดเลือกที่นั่ง กับโหมดโซนยืน (ซ่อนผังที่นั่งและ dropdown โซน แสดงคำอธิบายแทน)
   * param : standing (true = ตั๋วโซนยืน)
   * return : -
   */
  const setStandingMode = (standing) => {
    state.standing = standing;
    mapSection.hidden = standing;
    standingNotice.hidden = !standing;
    zoneSelect.hidden = standing;
    modal.querySelector('[data-reissue-new-label]').textContent = standing ? 'ตั๋วใหม่' : 'ที่นั่งใหม่';
  };

  /**
   * renderZoneOptions(zones, zoneId)
   * สร้างตัวเลือกโซนใน dropdown มุมขวาบน (มีโซนเดียว = ปิดการเลือก)
   * param : zones [{ id, name }], zoneId
   * return : -
   */
  const renderZoneOptions = (zones, zoneId) => {
    state.zones = zones;
    zoneOptions.replaceChildren(...zones.map((zone) => {
      const option = document.createElement('button');
      const swatch = document.createElement('span');
      option.type = 'button';
      option.className = 'bo-select__option buyers-reissue__zone-option';
      option.setAttribute('role', 'option');
      option.dataset.selectValue = String(zone.id);
      option.dataset.selectLabel = zone.name;
      swatch.className = 'buyers-reissue__swatch';
      swatch.style.background = zone.color || DEFAULT_ZONE_COLOR;
      option.append(swatch, document.createTextNode(zone.name));
      return option;
    }));
    zoneSelect.querySelector('[data-dropdown-toggle]').disabled = zones.length <= 1;
    setSelectValue(zoneSelect, zoneId, true);
    updateZoneSwatch(zoneId);
  };

  /**
   * updateZoneSwatch(zoneId)
   * เปลี่ยนสีกล่องสีโซนบนปุ่ม dropdown ให้ตรงกับโซนที่เลือก
   * param : zoneId
   * return : -
   */
  const updateZoneSwatch = (zoneId) => {
    const zone = state.zones.find((item) => String(item.id) === String(zoneId));
    zoneSwatch.style.background = zone?.color || DEFAULT_ZONE_COLOR;
  };

  /**
   * loadSeatMap(zoneId)
   * โหลดผังที่นั่งของโซนที่เลือกใหม่ (หลังเปลี่ยนโซน หรือหลังออกตั๋วไม่สำเร็จ)
   * param : zoneId (ไม่ส่ง = โซนเดิมของตั๋ว)
   * return : Promise<void>
   */
  const loadSeatMap = async (zoneId) => {
    resetSelection();
    showError('');
    showSeatMapMessage(seatMapBox, 'กำลังโหลดผังที่นั่ง…');
    const url = new URL(buildTicketUrl(root.dataset.seatMapUrl, state.ticketId), window.location.origin);
    if (zoneId) url.searchParams.set('zone_id', zoneId);

    try {
      const data = await requestJson(url);
      renderSeatMap(seatMapBox, data.seat_map);
    } catch (error) {
      showSeatMapMessage(seatMapBox, error.message);
    }
  };

  /**
   * openReissue(ticketId, button)
   * โหลดข้อมูลผู้ซื้อ + ผังที่นั่งของตั๋ว แล้วเปิด popup ออกตั๋วใหม่
   * param : ticketId, button (ปุ่มที่กด ใช้แสดงสถานะกำลังโหลด)
   * return : Promise<void>
   */
  const openReissue = async (ticketId, button) => {
    if (!root.dataset.seatMapUrl) {
      window.alert('ยังเปิดใช้งานการออกตั๋วใหม่ไม่ได้ (ยังไม่มี route organizer.buyers.tickets.seat-map)');
      return;
    }

    state.ticketId = ticketId;
    button.disabled = true;
    try {
      const data = await requestJson(buildTicketUrl(root.dataset.seatMapUrl, ticketId));
      setField('order_code', data.ticket?.order_code);
      setField('ticket_code', data.ticket?.ticket_code);
      setField('zone_name', data.ticket?.zone_name);
      const standing = Boolean(data.ticket?.is_standing);
      const seatLabel = standing ? 'โซนยืน' : data.ticket?.seat_label;
      state.seatText = [data.ticket?.zone_name, seatLabel].filter(Boolean).join(' : ');
      setField('seat_label', seatLabel);
      setField('seat_text', state.seatText);
      setStandingMode(standing);
      setField('buyer_name', data.buyer?.name);
      setField('buyer_phone', data.buyer?.phone);
      setField('payment_status', data.payment_status?.label);
      renderZoneOptions(data.zones ?? [], data.zone_id);
      showError('');
      resetSelection();
      if (!standing) renderSeatMap(seatMapBox, data.seat_map);
      openModal(modal);
    } catch (error) {
      window.alert(error.message);
    } finally {
      button.disabled = false;
    }
  };

  // 1-2. กด "ออกตั๋วใหม่" ในตาราง
  page.addEventListener('click', (event) => {
    const button = event.target.closest('[data-reissue-ticket]');
    if (button && !button.disabled) openReissue(button.dataset.reissueTicket, button);
  });

  // 3. เลือกที่นั่งในผัง
  seatMapBox.addEventListener('seat-map:select', (event) => {
    const { seatId, label, zone } = event.detail;
    state.seatId = seatId;
    newSeatText.textContent = zone ? `${zone} : ${label}` : label;
    newSeatText.closest('.buyers-reissue__seat').classList.add('is-picked');
    submitButton.disabled = false;
    showError('');
  });

  // 4. เปลี่ยนโซนใน dropdown มุมขวาบน
  zoneInput.addEventListener('change', () => {
    updateZoneSwatch(zoneInput.value);
    loadSeatMap(zoneInput.value);
  });

  // 5-6. ยืนยัน → popup ยืนยันอีกชั้น → ส่งคำขอ
  submitButton.addEventListener('click', async () => {
    if ((!state.seatId && !state.standing) || state.busy) return;
    if (!(await openConfirm('reissueConfirm'))) return;

    state.busy = true;
    submitButton.disabled = true;
    try {
      await requestJson(buildTicketUrl(root.dataset.reissueUrl, state.ticketId), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify(state.standing ? {} : { seat_id: state.seatId }),
      });
      closeModal(modal);
      await openConfirm('reissueSuccess');
      window.location.reload();
    } catch (error) {
      // ที่นั่งอาจถูกคนอื่นจองไปแล้ว: แสดงข้อความแล้วโหลดผังใหม่ (โซนยืนไม่มีผัง แสดงข้อความอย่างเดียว)
      if (state.standing) resetSelection();
      else await loadSeatMap(zoneInput.value);
      showError(error.message);
    } finally {
      state.busy = false;
    }
  });

  modal.addEventListener('close', () => {
    state.ticketId = null;
    setStandingMode(false);
    resetSelection();
  });
})();
