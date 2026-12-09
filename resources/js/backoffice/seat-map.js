/**
 * seat-map.js
 * วาดผังที่นั่ง (partials/backoffice/seat-map) จากข้อมูล JSON และรองรับโหมดเลือกที่นั่ง
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา
 */

/*
 * คลิกช่องว่าง → ไฮไลต์ช่องนั้น แล้วส่ง event "seat-map:select" ที่กล่อง [data-seat-map]
 *
 * วิธีใช้ :
 *   import { renderSeatMap } from '../backoffice/seat-map.js';
 *   renderSeatMap(document.getElementById('reissueSeatMap'), seatMapJson);
 *   box.addEventListener('seat-map:select', (event) => event.detail);   // { seatId, label, row, number, zone }
 * รูปแบบ seatMapJson ดูที่หัวไฟล์ partials/backoffice/seat-map.blade.php
 */

const STATUS_CLASS = {
  AVAILABLE: 'bo-seat--available',
  SOLD: 'bo-seat--sold',
  LOCKED: 'bo-seat--locked',
  DISABLED: 'bo-seat--disabled',
};

const STATUS_TEXT = {
  AVAILABLE: 'ว่าง',
  SOLD: 'ขายแล้ว',
  LOCKED: 'กำลังทำรายการ',
  DISABLED: 'ไม่เปิดให้บริการ',
};

const ICON_CROSS = '<svg viewBox="0 0 24 24" class="bo-seat__icon" aria-hidden="true"><path fill="currentColor" d="M18.3 5.71a1 1 0 0 0-1.41 0L12 10.59 7.11 5.7A1 1 0 0 0 5.7 7.11L10.59 12 5.7 16.89a1 1 0 1 0 1.41 1.41L12 13.41l4.89 4.89a1 1 0 0 0 1.41-1.41L13.41 12l4.89-4.89a1 1 0 0 0 0-1.4z"/></svg>';
const ICON_SWAP = '<span class="bo-seat__swap" aria-hidden="true">⇆</span>';

// สีช่องว่างเมื่อโซนไม่มีสี (ตรงกับ --bo-zone-default ใน css/backoffice/variables.css)
const DEFAULT_ZONE_COLOR = '#4d7ee0';
const STATUS_AVAILABLE = 'AVAILABLE';
const STATUS_DISABLED = 'DISABLED';

/**
 * createNode(tag, className, text)
 * สร้าง element พร้อม class และข้อความ
 * param : tag, className, text
 * return : HTMLElement
 */
const createNode = (tag, className, text) => {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
};

/**
 * showSeatMapMessage(container, message)
 * แสดงข้อความแทนผัง (กำลังโหลด / ไม่มีข้อมูล / โหลดไม่สำเร็จ)
 * param : container ([data-seat-map]), message
 * return : -
 */
export const showSeatMapMessage = (container, message) => {
  const board = container.querySelector('[data-seat-map-board]');
  board.replaceChildren(createNode('p', 'bo-seat-map__empty', message));
};

/**
 * countColumns(data)
 * จำนวนคอลัมน์ของผัง: ใช้ data.columns ถ้ามี ไม่งั้นใช้เลขที่นั่งที่มากที่สุด
 * param : data { columns, rows }
 * return : number
 */
const countColumns = (data) => {
  const seatNumbers = (data?.rows ?? []).flatMap((row) => row.seats.map((seat) => Number(seat.number) || 0));
  return Number(data?.columns) || Math.max(0, ...seatNumbers);
};

/**
 * buildColumnHeader(columns)
 * แถวเลขคอลัมน์ด้านบนของผัง
 * param : columns
 * return : HTMLElement
 */
const buildColumnHeader = (columns) => {
  const header = createNode('div', 'bo-seat-map__row');
  const numbers = createNode('div', 'bo-seat-map__cells');
  numbers.style.setProperty('--seat-columns', columns);
  for (let column = 1; column <= columns; column += 1) {
    numbers.append(createNode('span', 'bo-seat-map__col-num', String(column)));
  }
  header.append(createNode('span', 'bo-seat-map__row-label'), numbers, createNode('span', 'bo-seat-map__row-label'));
  return header;
};

/**
 * buildSeatCell(seat, rowLabel, options)
 * ช่องที่นั่ง 1 ช่อง: ช่องที่เลือกได้เป็น <button> ช่องอื่นเป็น <span>
 * param : seat { id, number, label, status }, rowLabel, options { selectable, currentSeatId }
 * return : HTMLElement
 */
const buildSeatCell = (seat, rowLabel, { selectable, currentSeatId }) => {
  const isCurrent = currentSeatId !== null && String(seat.id) === currentSeatId;
  const status = STATUS_CLASS[seat.status] ? seat.status : STATUS_DISABLED;
  const canPick = selectable && status === STATUS_AVAILABLE && !isCurrent;
  const label = seat.label || `${rowLabel}${seat.number}`;
  const cell = createNode(canPick ? 'button' : 'span', `bo-seat ${isCurrent ? 'bo-seat--current' : STATUS_CLASS[status]}`);

  cell.style.gridColumn = String(Math.max(1, Number(seat.number) || 1));
  cell.dataset.seatId = seat.id;
  cell.dataset.seatLabel = label;
  cell.dataset.seatRow = rowLabel;
  cell.dataset.seatNumber = seat.number;
  cell.title = `${label} : ${isCurrent ? 'ที่นั่งปัจจุบัน' : STATUS_TEXT[status]}`;

  if (canPick) {
    cell.type = 'button';
    cell.setAttribute('aria-pressed', 'false');
    cell.setAttribute('aria-label', `เลือกที่นั่ง ${label}`);
  }
  if (isCurrent) cell.innerHTML = ICON_SWAP;
  else if (status === STATUS_DISABLED) cell.innerHTML = ICON_CROSS;

  return cell;
};

/**
 * buildSeatRow(row, columns, options)
 * แถวที่นั่ง 1 แถว พร้อมตัวอักษรแถวทั้งซ้ายและขวา
 * param : row { label, seats }, columns, options { selectable, currentSeatId }
 * return : HTMLElement
 */
const buildSeatRow = (row, columns, options) => {
  const line = createNode('div', 'bo-seat-map__row');
  const cells = createNode('div', 'bo-seat-map__cells');
  cells.style.setProperty('--seat-columns', columns);
  row.seats.forEach((seat) => cells.append(buildSeatCell(seat, row.label, options)));
  line.append(createNode('span', 'bo-seat-map__row-label', row.label), cells, createNode('span', 'bo-seat-map__row-label', row.label));
  return line;
};

/**
 * renderSeatMap(container, data)
 * วาดผังที่นั่งใหม่ทั้งหมดจากข้อมูล (ล้างที่นั่งที่เลือกไว้เดิม)
 * param : container ([data-seat-map]), data { zone, columns, rows, currentSeatId }
 * return : -
 */
export const renderSeatMap = (container, data) => {
  const board = container.querySelector('[data-seat-map-board]');
  const rows = data?.rows ?? [];
  const columns = countColumns(data);
  const options = {
    selectable: container.hasAttribute('data-seat-map-selectable'),
    currentSeatId: data?.currentSeatId != null ? String(data.currentSeatId) : null,
  };

  container.style.setProperty('--seat-zone-color', data?.zone?.color || DEFAULT_ZONE_COLOR);
  container.dataset.zoneName = data?.zone?.name ?? '';
  delete container.dataset.selectedSeatId;

  if (!rows.length || !columns) {
    showSeatMapMessage(container, 'ยังไม่มีข้อมูลผังที่นั่งในโซนนี้');
    return;
  }

  const fragment = document.createDocumentFragment();
  if (!container.hasAttribute('data-seat-map-no-stage')) fragment.append(createNode('div', 'bo-seat-map__stage', 'STAGE'));
  fragment.append(buildColumnHeader(columns));
  rows.forEach((row) => fragment.append(buildSeatRow(row, columns, options)));
  board.replaceChildren(fragment);
};

/**
 * clearSeatSelection(container)
 * ยกเลิกที่นั่งที่เลือกไว้
 * param : container ([data-seat-map])
 * return : -
 */
export const clearSeatSelection = (container) => {
  container.querySelectorAll('.bo-seat--selected').forEach((seat) => {
    seat.classList.replace('bo-seat--selected', 'bo-seat--available');
    seat.setAttribute('aria-pressed', 'false');
  });
  delete container.dataset.selectedSeatId;
};

// โหมดเลือกที่นั่ง: คลิกช่องว่าง → เลือกได้ทีละ 1 ที่
document.addEventListener('click', (event) => {
  const seat = event.target.closest('[data-seat-map-selectable] button.bo-seat');
  if (!seat) return;

  const container = seat.closest('[data-seat-map]');
  clearSeatSelection(container);
  seat.classList.replace('bo-seat--available', 'bo-seat--selected');
  seat.setAttribute('aria-pressed', 'true');
  container.dataset.selectedSeatId = seat.dataset.seatId;

  container.dispatchEvent(new CustomEvent('seat-map:select', {
    bubbles: true,
    detail: {
      seatId: Number(seat.dataset.seatId),
      label: seat.dataset.seatLabel,
      row: seat.dataset.seatRow,
      number: Number(seat.dataset.seatNumber),
      zone: container.dataset.zoneName,
    },
  }));
});

// วาดผังที่ส่งมากับหน้า (data-seat-map-initial) ตอนโหลด
document.querySelectorAll('[data-seat-map][data-seat-map-initial]').forEach((container) => {
  try {
    renderSeatMap(container, JSON.parse(container.dataset.seatMapInitial));
  } catch {
    showSeatMapMessage(container, 'โหลดผังที่นั่งไม่สำเร็จ: ข้อมูลผังที่นั่งที่ส่งมากับหน้าไม่ใช่ JSON ที่ถูกต้อง');
  }
});
