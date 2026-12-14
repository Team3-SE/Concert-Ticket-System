/**
 * buyers.js
 * หน้ารายการผู้ซื้อตั๋ว (organizer/buyers/index): ขั้นตอน "ออกตั๋วใหม่" (เปลี่ยนที่นั่ง)
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 15/12/2569 67160292 ธีรเมธ พลสาย
 */

/*
 * กดปุ่ม → โหลดข้อมูลผู้ซื้อ + ผังที่นั่ง → เลือกที่นั่งใหม่ → ยืนยัน 2 ชั้น → ส่งคำขอ → แจ้งผล แล้วโหลดหน้าใหม่
 * ตั๋วโซนยืน: ออกตั๋วใหม่ไม่ได้ (ปุ่มในตารางปิดไว้ และ server ปฏิเสธ)
 * เปิด/ปิด popup ผ่าน modal.js และ confirm-dialog.js, วาดผังผ่าน seat-map.js
 * ผังใน popup อัปเดตแบบ Real-time: ฟังช่อง concert.{concertId}.zones.{zoneId} ของโซนที่แสดงอยู่ (event ZoneSeatsChanged)
 *   มีที่นั่งเปลี่ยนเมื่อไรก็ดึงผังใหม่ คงที่นั่งที่เลือกไว้ ถ้าที่นั่งนั้นถูกจอง/ล็อกไปแล้วจะล้างการเลือกและแจ้งผู้ใช้
 *   เชื่อม WebSocket ไม่ได้: realtime.js ดึงผังซ้ำเองทุก 3 วินาที
 *
 * JSON ที่ backend ต้องคืน
 * GET  organizer.buyers.tickets.seat-map (ส่ง ?zone_id= เมื่อเปลี่ยนโซนใน popup)
 *   { ticket: { id, order_code, ticket_code, zone_name: 'ELF-2', zone_color: '#1f3fa0', seat_label: 'C12', is_standing: false },
 *     buyer: { name, phone }, payment_status: { value: 'paid', label: 'ชำระเงินแล้ว' },
 *     zone_id: 3, zones: [{ id: 3, name: 'ELF-2', color: '#1f3fa0', can_move: true }, ...],
 *       // ทุกโซนที่นั่งของคอนเสิร์ต เลือกที่นั่งได้ทุกโซน (can_move เป็น true เสมอ)
 *     seat_map: { zone, columns, currentSeatId, rows } }       // รูปแบบตาม partials/backoffice/seat-map
 *   ตั๋วโซนยืน: ticket.is_standing = true, ticket.seat_label = null, zones = [], seat_map = null
 * POST organizer.buyers.tickets.reissue  body { seat_id }   (บังคับส่ง seat_id; โซนยืนออกตั๋วใหม่ไม่ได้)
 *   200 { ok: true, ticketCode, seatLabel } | 422 { message }
 */

import { openModal, closeModal } from '../backoffice/modal.js';
import { openConfirm } from '../backoffice/confirm-dialog.js';
import { DEFAULT_ZONE_COLOR, renderSeatMap, selectSeat, showSeatMapMessage } from '../backoffice/seat-map.js';
import { setSelectValue } from '../backoffice/select.js';
import { connect } from '../shared/realtime.js';

// ตัวแทน id ตั๋วใน URL ที่ Blade ส่งมา (data-seat-map-url / data-reissue-url)
const TICKET_PLACEHOLDER = '__TICKET__';
// เบอร์มือถือ 10 หลัก แบ่งเป็น 3-3-4
const MOBILE_PHONE_PATTERN = /^(\d{3})(\d{3})(\d{4})$/;
const NO_SEAT_TEXT = 'ยังไม่ได้เลือก';
// ข้อความแทนข้อความภาษาอังกฤษของ server แยกตาม HTTP status
const STATUS_MESSAGES = {
  401: 'เซสชันหมดอายุ กรุณาเข้าสู่ระบบใหม่อีกครั้ง',
  404: 'ไม่พบตั๋วหรือโซนนี้ ข้อมูลอาจถูกเปลี่ยนแปลงแล้ว กรุณารีเฟรชหน้า',
  419: 'เซสชันหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่อีกครั้ง',
};
const SERVER_ERROR_STATUS = 500;
const SERVER_ERROR_TEXT = 'เซิร์ฟเวอร์ขัดข้อง กรุณาลองใหม่ภายหลัง';
const INVALID_RESPONSE_TEXT = 'เซิร์ฟเวอร์ตอบกลับไม่ถูกต้อง กรุณารีเฟรชหน้าแล้วตรวจสอบรายการก่อนทำซ้ำ';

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
  const zoneTag = modal.querySelector('[data-reissue-zone-tag]');
  const zoneNotice = modal.querySelector('[data-reissue-zone-notice]');
  const newSeatText = modal.querySelector('[data-reissue-new-seat]');
  const mapSection = modal.querySelector('[data-reissue-map]');
  const standingNotice = modal.querySelector('[data-reissue-standing]');
  const submitButton = modal.querySelector('[data-reissue-submit]');
  const errorBox = modal.querySelector('[data-reissue-error]');
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

  const state = { ticketId: null, seatId: null, busy: false, zones: [], standing: false, seatText: '', mapRequest: 0, realtime: null };

  /**
   * buildTicketUrl(template, ticketId)
   * แทน __TICKET__ ใน URL ที่ Blade ส่งมา ด้วย id ตั๋ว
   * param : template, ticketId
   * return : string
   */
  const buildTicketUrl = (template, ticketId) => template.replace(TICKET_PLACEHOLDER, encodeURIComponent(ticketId));

  /**
   * formatPhone(phone)
   * ใส่ขีดคั่นเบอร์มือถือ 10 หลัก เช่น 0812345678 → 081-234-5678; เบอร์รูปแบบอื่นแสดงตามเดิม
   * param : phone
   * return : string
   */
  const formatPhone = (phone) => {
    const text = String(phone ?? '');
    const digits = text.replace(/[\s-]/g, '');
    return MOBILE_PHONE_PATTERN.test(digits) ? digits.replace(MOBILE_PHONE_PATTERN, '$1-$2-$3') : text;
  };

  /**
   * getErrorMessage(status, data)
   * เลือกข้อความผิดพลาดที่จะแสดงให้ผู้ใช้จากคำตอบของ server
   * param : status (HTTP status), data (JSON ที่ server ตอบ)
   * return : string
   */
  const getErrorMessage = (status, data) => {
    if (STATUS_MESSAGES[status]) return STATUS_MESSAGES[status];
    if (status >= SERVER_ERROR_STATUS) return `${SERVER_ERROR_TEXT} (รหัส ${status})`;

    const firstError = data?.errors ? Object.values(data.errors).flat()[0] : null;
    return firstError || data?.message || `ทำรายการไม่สำเร็จ (รหัส ${status}) กรุณาลองใหม่อีกครั้ง`;
  };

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

    // คำตอบที่ไม่ใช่ JSON (เช่น หน้า error หรือถูกพาไปหน้าอื่น) ได้ค่า null: ห้ามนับว่าทำรายการสำเร็จ
    const data = await response.json().catch(() => null);
    if (!response.ok) throw new Error(getErrorMessage(response.status, data));
    if (!data) throw new Error(INVALID_RESPONSE_TEXT);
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
   * setNewSeat(text, picked)
   * แสดงที่นั่งใหม่ในกล่องสรุป และเปิดปุ่มยืนยันเมื่อเลือกแล้ว
   * param : text, picked (true = เลือกแล้ว)
   * return : -
   */
  const setNewSeat = (text, picked) => {
    newSeatText.textContent = text;
    newSeatText.closest('.buyers-reissue__seat').classList.toggle('is-picked', picked);
    submitButton.disabled = !picked;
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
    setNewSeat(ready ? `${state.seatText} (เลขตั๋ว + QR ใหม่)` : NO_SEAT_TEXT, ready);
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
   * findZone(zoneId)
   * หาข้อมูลโซนจาก id ในรายการโซนของ popup
   * param : zoneId
   * return : Object | undefined
   */
  const findZone = (zoneId) => state.zones.find((zone) => String(zone.id) === String(zoneId));

  /**
   * createZoneOption(zone)
   * สร้างปุ่มตัวเลือกโซน 1 ปุ่ม พร้อมกล่องสีโซน
   * param : zone { id, name, color }
   * return : HTMLElement
   */
  const createZoneOption = (zone) => {
    const option = document.createElement('button');
    const swatch = document.createElement('span');
    option.type = 'button';
    option.className = 'bo-select__option bo-select__option--swatch buyers-reissue__zone-option';
    option.setAttribute('role', 'option');
    option.dataset.selectValue = String(zone.id);
    option.dataset.selectLabel = zone.name;
    swatch.className = 'bo-select__swatch';
    swatch.style.background = zone.color || DEFAULT_ZONE_COLOR;
    option.append(swatch, document.createTextNode(zone.name));
    return option;
  };

  /**
   * renderZoneOptions(zones, zoneId)
   * สร้างตัวเลือกโซนใน dropdown มุมขวาบน (มีโซนเดียว = ปิดการเลือก)
   * param : zones [{ id, name, color, can_move }], zoneId
   * return : -
   */
  const renderZoneOptions = (zones, zoneId) => {
    state.zones = zones;
    zoneOptions.replaceChildren(...zones.map(createZoneOption));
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
    zoneSwatch.style.background = findZone(zoneId)?.color || DEFAULT_ZONE_COLOR;
  };

  /**
   * drawSeatMap(seatMap, zoneId)
   * วาดผังที่นั่งของโซน; โซนที่ราคาไม่เท่าตั๋วเดิมให้ดูผังได้อย่างเดียว พร้อมข้อความบอกเหตุผล
   * param : seatMap (รูปแบบตาม seat-map.js), zoneId
   * return : -
   */
  const drawSeatMap = (seatMap, zoneId) => {
    const canMove = findZone(zoneId)?.can_move !== false;
    seatMapBox.toggleAttribute('data-seat-map-selectable', canMove);
    zoneNotice.hidden = canMove;
    renderSeatMap(seatMapBox, seatMap);
  };

  /**
   * loadSeatMap(zoneId)
   * โหลดผังที่นั่งของโซนที่เลือกใหม่ (หลังเปลี่ยนโซน หรือหลังออกตั๋วไม่สำเร็จ)
   * param : zoneId
   * return : Promise<void>
   */
  const loadSeatMap = async (zoneId) => {
    const { ticketId } = state;
    state.mapRequest += 1;
    const request = state.mapRequest;
    // เปลี่ยนโซนหรือปิด popup ระหว่างโหลด: ไม่ใช้ผลของคำขอเก่า
    const isStale = () => state.ticketId !== ticketId || state.mapRequest !== request;
    resetSelection();
    showError('');
    zoneNotice.hidden = true;
    showSeatMapMessage(seatMapBox, 'กำลังโหลดผังที่นั่ง…');
    const url = new URL(buildTicketUrl(root.dataset.seatMapUrl, state.ticketId), window.location.origin);
    url.searchParams.set('zone_id', zoneId);

    try {
      const data = await requestJson(url);
      if (!isStale()) drawSeatMap(data.seat_map, zoneId);
    } catch (error) {
      if (!isStale()) showSeatMapMessage(seatMapBox, error.message);
    }
  };

  /**
   * refreshSeatMap()
   * ดึงผังของโซนที่แสดงอยู่ใหม่แล้ววาดทับ (เรียกจาก Real-time) โดยคงที่นั่งที่เลือกไว้
   * ถ้าที่นั่งที่เลือกถูกจองหรือมีผู้กำลังทำรายการแล้ว จะล้างการเลือกและแจ้งให้เลือกใหม่
   * param : -
   * return : Promise<void> (reject เมื่อดึงไม่สำเร็จ ให้ realtime.js ลองใหม่)
   */
  const refreshSeatMap = async () => {
    if (!modal.open || state.busy || state.standing || !state.ticketId) return;

    const { ticketId, mapRequest } = state;
    const zoneId = zoneInput.value;
    const url = new URL(buildTicketUrl(root.dataset.seatMapUrl, ticketId), window.location.origin);
    url.searchParams.set('zone_id', zoneId);
    const data = await requestJson(url);

    // ระหว่างรอ: ปิด popup, เปลี่ยนตั๋ว/โซน, โหลดผังใหม่ หรือกำลังส่งคำขอ → ไม่วาดทับ
    if (!modal.open || state.busy || state.ticketId !== ticketId || state.mapRequest !== mapRequest || zoneInput.value !== zoneId) return;

    drawSeatMap(data.seat_map, zoneId);
    if (state.seatId === null || selectSeat(seatMapBox, state.seatId)) return;

    const lostSeat = newSeatText.textContent;
    resetSelection();
    showError(`ที่นั่ง ${lostSeat} ถูกจองหรือมีผู้กำลังทำรายการแล้ว กรุณาเลือกที่นั่งใหม่`);
  };

  /**
   * stopRealtime()
   * หยุดฟังการเปลี่ยนแปลงที่นั่ง (ปิด popup หรือก่อนเปลี่ยนโซน)
   * param : -
   * return : -
   */
  const stopRealtime = () => {
    state.realtime?.stop();
    state.realtime = null;
  };

  /**
   * startRealtime(zoneId)
   * ฟังช่อง Real-time ของโซนที่แสดงในผัง มีที่นั่งเปลี่ยนเมื่อไรก็ดึงผังใหม่ (ตั๋วโซนยืนไม่มีผัง ไม่ต้องฟัง)
   * param : zoneId
   * return : -
   */
  const startRealtime = (zoneId) => {
    stopRealtime();
    const { concertId } = root.dataset;
    if (!concertId || !zoneId || state.standing) return;

    state.realtime = connect({
      channel: `concert.${concertId}.zones.${zoneId}`,
      events: ['ZoneSeatsChanged'],
      profile: 'seat',
      onSignal: refreshSeatMap,
    });
  };

  /**
   * fillReissueModal(data)
   * ใส่ข้อมูลตั๋ว ผู้ซื้อ โซน และผังที่นั่งลงใน popup
   * param : data (JSON จาก organizer.buyers.tickets.seat-map)
   * return : -
   */
  const fillReissueModal = (data) => {
    const { ticket, buyer } = data;
    const standing = Boolean(ticket?.is_standing);
    const seatLabel = standing ? 'โซนยืน' : ticket?.seat_label;
    state.seatText = [ticket?.zone_name, seatLabel].filter(Boolean).join(' : ');

    setField('order_code', ticket?.order_code);
    setField('ticket_code', ticket?.ticket_code);
    setField('zone_name', ticket?.zone_name);
    setField('seat_label', seatLabel);
    setField('seat_text', state.seatText);
    setField('buyer_name', buyer?.name);
    setField('buyer_phone', formatPhone(buyer?.phone));
    setField('payment_status', data.payment_status?.label);
    zoneTag.style.background = ticket?.zone_color || DEFAULT_ZONE_COLOR;

    setStandingMode(standing);
    renderZoneOptions(data.zones ?? [], data.zone_id);
    showError('');
    resetSelection();
    if (!standing) drawSeatMap(data.seat_map, data.zone_id);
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
      // กดปุ่มของแถวอื่นระหว่างโหลด: ไม่แสดงข้อมูลตั๋วใบเก่า กันออกตั๋วผิดใบ
      if (state.ticketId !== ticketId) return;
      state.mapRequest += 1;
      fillReissueModal(data);
      openModal(modal);
      startRealtime(data.zone_id);
    } catch (error) {
      if (state.ticketId === ticketId) window.alert(error.message);
    } finally {
      button.disabled = false;
    }
  };

  /**
   * setBusy(busy)
   * ระหว่างส่งคำขอ ปิดปุ่มใน popup ทั้งหมด กันปิด popup หรือเปลี่ยนโซนก่อนรู้ผล
   * param : busy (true = กำลังส่งคำขอ)
   * return : -
   */
  const setBusy = (busy) => {
    state.busy = busy;
    modal.inert = busy;
  };

  /**
   * submitReissue()
   * ส่งคำขอออกตั๋วใหม่ แล้วแจ้งผล; ถ้าไม่สำเร็จแสดงข้อความและโหลดผังใหม่
   * param : -
   * return : Promise<void>
   */
  const submitReissue = async () => {
    setBusy(true);
    submitButton.disabled = true;
    try {
      await requestJson(buildTicketUrl(root.dataset.reissueUrl, state.ticketId), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify(state.standing ? {} : { seat_id: state.seatId }),
      });
      setBusy(false);
      closeModal(modal);
      await openConfirm('reissueSuccess');
      window.location.reload();
    } catch (error) {
      // popup ถูกปิดไปก่อนได้คำตอบ: แจ้งผลด้วย alert แทนข้อความใน popup
      if (!modal.open) {
        window.alert(error.message);
        return;
      }
      // ที่นั่งอาจถูกคนอื่นจองไปแล้ว: แสดงข้อความแล้วโหลดผังใหม่ (โซนยืนไม่มีผัง แสดงข้อความอย่างเดียว)
      if (state.standing) resetSelection();
      else await loadSeatMap(zoneInput.value);
      showError(error.message);
    } finally {
      setBusy(false);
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
    setNewSeat(zone ? `${zone} : ${label}` : label, true);
    showError('');
  });

  // 4. เปลี่ยนโซนใน dropdown มุมขวาบน
  zoneInput.addEventListener('change', () => {
    updateZoneSwatch(zoneInput.value);
    loadSeatMap(zoneInput.value);
    startRealtime(zoneInput.value);
  });

  // 5-6. ยืนยัน → popup ยืนยันอีกชั้น → ส่งคำขอ
  submitButton.addEventListener('click', async () => {
    if ((!state.seatId && !state.standing) || state.busy) return;
    // เช็ก busy อีกรอบหลังยืนยัน กันส่งคำขอออกตั๋วซ้ำ
    if (!(await openConfirm('reissueConfirm')) || state.busy) return;
    await submitReissue();
  });

  // กด Esc ระหว่างส่งคำขอ: ยังไม่ให้ปิด popup
  modal.addEventListener('cancel', (event) => {
    if (state.busy) event.preventDefault();
  });

  modal.addEventListener('close', () => {
    stopRealtime();
    state.ticketId = null;
    setStandingMode(false);
    resetSelection();
  });
})();
