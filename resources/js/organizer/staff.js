/**
 * resources/js/organizer/staff.js
 * หน้าจัดการเจ้าหน้าที่ของ Organizer: จัดตำแหน่งเมนูจัดการบัญชี, popup เลือกคอนเสิร์ต และเปิด popup ค้างไว้เมื่อบันทึกไม่ผ่าน
 * Author : 67160438 ณัฐชา ยวญเจริญ
 * Created : 5/12/2569
 * Updated : 21/12/2569 67160292 ธีรเมธ พลสาย
 */

/*
 * ส่วนที่ใช้ไฟล์กลางอยู่แล้ว (ไม่ต้องเขียนซ้ำในไฟล์นี้):
 * - เปิด/ปิด popup: backoffice/modal.js (data-modal-open / data-modal-close)
 * - ตัวกรองสถานะ: partials/backoffice/filter-bar + backoffice/select.js
 * - เปิด/ปิดเมนูจัดการบัญชี: shared/dropdown.js (data-dropdown)
 * - ถามยืนยันก่อนระงับ/ปลดระงับบัญชี: backoffice/confirm-dialog.js (data-confirm)
 * - ปุ่มรูปตาแสดง/ซ่อนรหัสผ่าน: shared/password-toggle.js (data-toggle-password)
 */

import { openModal, closeModal } from '../backoffice/modal.js';

const MENU_GAP = 6;
const VIEWPORT_PADDING = 12;

/**
 * positionRowMenu(wrap)
 * วางเมนูจัดการบัญชี (position: fixed) ใต้ปุ่ม ชิดขวา และไม่ให้ล้นจอ
 * เมนูเป็น fixed เพราะตารางเลื่อนแนวนอนได้ ถ้าเป็น absolute เมนูของแถวล่าง ๆ จะถูกตัด
 * param : wrap (element ที่มี data-staff-row-menu)
 * return : -
 */
const positionRowMenu = (wrap) => {
  const toggle = wrap.querySelector('[data-dropdown-toggle]');
  const menu = wrap.querySelector('[data-dropdown-menu]');
  if (!toggle || !menu || menu.hidden) return;

  const rect = toggle.getBoundingClientRect();
  const top = Math.min(window.innerHeight - menu.offsetHeight - VIEWPORT_PADDING, rect.bottom + MENU_GAP);
  menu.style.top = `${top}px`;
  menu.style.left = `${Math.max(VIEWPORT_PADDING, rect.right - menu.offsetWidth)}px`;
};

/**
 * closeRowMenus()
 * ปิดเมนูจัดการบัญชีทุกแถว (ใช้ตอนเลื่อนหน้า เพราะเมนู fixed จะไม่เลื่อนตามปุ่ม)
 * return : -
 */
const closeRowMenus = () => {
  document.querySelectorAll('[data-staff-row-menu]').forEach((wrap) => {
    const menu = wrap.querySelector('[data-dropdown-menu]');
    if (!menu || menu.hidden) return;
    menu.hidden = true;
    wrap.querySelector('[data-dropdown-toggle]')?.setAttribute('aria-expanded', 'false');
    wrap.classList.remove('is-open');
  });
};

/**
 * initConcertPicker()
 * popup เลือกคอนเสิร์ต: ตอนเปิดใส่ URL ของ Staff ที่เลือกและติ๊กคอนเสิร์ตที่มีสิทธิ์อยู่แล้ว, ค้นหา, เลือก/ล้างที่แสดงอยู่
 * return : -
 */
const initConcertPicker = () => {
  const dialog = document.querySelector('[data-concert-picker-dialog]');
  const form = dialog?.querySelector('[data-concert-picker-form]');
  if (!dialog || !form) return;

  const searchInput = dialog.querySelector('[data-concert-picker-search]');
  const items = Array.from(dialog.querySelectorAll('[data-concert-item]'));

  const filterItems = () => {
    const keyword = (searchInput?.value ?? '').trim().toLowerCase();
    items.forEach((item) => {
      item.hidden = keyword !== '' && !(item.dataset.concertName ?? '').includes(keyword);
    });
  };

  const setVisibleChecked = (checked) => {
    items.forEach((item) => {
      const checkbox = item.querySelector('[data-concert-checkbox]');
      if (checkbox && !item.hidden) checkbox.checked = checked;
    });
  };

  document.querySelectorAll('[data-concert-picker-trigger]').forEach((trigger) => {
    trigger.addEventListener('click', () => {
      const staffId = trigger.dataset.staffId;
      const urlTemplate = form.dataset.urlTemplate;
      if (!staffId || !urlTemplate) return;

      form.action = urlTemplate.replace('__STAFF_ID__', encodeURIComponent(staffId));

      let assignedIds = [];
      try {
        assignedIds = JSON.parse(trigger.dataset.concertIds || '[]').map(String);
      } catch {
        assignedIds = [];
      }

      dialog.querySelectorAll('[data-concert-checkbox]').forEach((checkbox) => {
        checkbox.checked = assignedIds.includes(String(checkbox.value));
      });

      if (searchInput) searchInput.value = '';
      filterItems();
      openModal(dialog);
    });
  });

  searchInput?.addEventListener('input', filterItems);
  dialog.querySelector('[data-concert-select-all]')?.addEventListener('click', () => setVisibleChecked(true));
  dialog.querySelector('[data-concert-clear-all]')?.addEventListener('click', () => setVisibleChecked(false));
};

/**
 * initStaffPage()
 * ผูก event ของหน้าจัดการเจ้าหน้าที่ (ทำงานเฉพาะหน้าที่มี data-staff-page)
 * return : -
 */
const initStaffPage = () => {
  const page = document.querySelector('[data-staff-page]');
  if (!page) return;

  // เมนูจัดการบัญชี: dropdown.js เปิด/ปิดก่อน (import ก่อนไฟล์นี้) แล้วค่อยจัดตำแหน่งตอนเปิด
  page.querySelectorAll('[data-staff-row-menu]').forEach((wrap) => {
    wrap.querySelector('[data-dropdown-toggle]')?.addEventListener('click', () => positionRowMenu(wrap));
  });
  window.addEventListener('scroll', closeRowMenus, { passive: true });
  window.addEventListener('resize', closeRowMenus);

  initConcertPicker();

  page.querySelectorAll('dialog.staff-dialog').forEach((dialog) => {
    // คลิกพื้นหลังนอก popup เพื่อปิด
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) closeModal(dialog);
    });

    // บันทึกไม่ผ่าน: เปิด popup เดิมค้างไว้พร้อมข้อความ error
    if (dialog.dataset.openOnLoad === 'true') openModal(dialog);
  });
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initStaffPage, { once: true });
} else {
  initStaffPage();
}
