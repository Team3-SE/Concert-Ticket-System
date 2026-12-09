/**
 * select.js
 * ช่องเลือกแบบ dropdown กลาง (.bo-select): กดตัวเลือกแล้วใส่ค่าใน hidden input เปลี่ยนข้อความบนปุ่ม
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา
 */

/*
 * ถ้ามี data-select-submit จะ submit ฟอร์มทันที (ตัวกรอง) ถ้าไม่มีจะส่ง event "change" ที่ hidden input ให้หน้านั้นจัดการเอง
 * การเปิด/ปิดเมนูใช้ js/shared/dropdown.js (data-dropdown)
 *
 * วิธีใช้ :
 * <div class="bo-select" data-dropdown data-select [data-select-submit]>
 *   <input type="hidden" name="status" value="" data-select-input>
 *   <button class="bo-select__toggle" type="button" data-dropdown-toggle><span data-select-label>สถานะทั้งหมด</span> ...</button>
 *   <div class="bo-select__menu" data-dropdown-menu hidden>
 *     <button class="bo-select__option" type="button" data-select-value="">สถานะทั้งหมด</button>
 *   </div>
 * </div>
 */

/**
 * closeSelect(select)
 * ปิดเมนูของ select (ให้ตรงกับสถานะที่ dropdown.js ใช้)
 * param : select
 * return : -
 */
const closeSelect = (select) => {
  const menu = select.querySelector('[data-dropdown-menu]');
  const toggle = select.querySelector('[data-dropdown-toggle]');
  if (menu) menu.hidden = true;
  if (toggle) {
    toggle.setAttribute('aria-expanded', 'false');
    toggle.focus();
  }
  select.classList.remove('is-open');
};

/**
 * setSelectValue(select, value, silent)
 * ตั้งค่าที่เลือกของ select: ใส่ค่าใน hidden input, เปลี่ยนข้อความบนปุ่ม, ไฮไลต์ตัวเลือก
 * param : select (element .bo-select), value, silent (true = ไม่ส่ง event change)
 * return : -
 */
export const setSelectValue = (select, value, silent = false) => {
  const input = select.querySelector('[data-select-input]');
  const label = select.querySelector('[data-select-label]');
  const selected = String(value ?? '');
  let matched = null;

  select.querySelectorAll('[data-select-value]').forEach((option) => {
    const isMatch = option.dataset.selectValue === selected;
    option.classList.toggle('is-selected', isMatch);
    option.setAttribute('aria-selected', String(isMatch));
    if (isMatch) matched = option;
  });

  if (input) input.value = selected;
  if (label && matched) label.textContent = matched.dataset.selectLabel || matched.textContent.trim();
  if (input && !silent) input.dispatchEvent(new Event('change', { bubbles: true }));
};

document.addEventListener('click', (event) => {
  const option = event.target.closest('.bo-select [data-select-value]');
  if (!option) return;

  const select = option.closest('[data-select]');
  if (!select) return;

  setSelectValue(select, option.dataset.selectValue);
  closeSelect(select);

  if (select.hasAttribute('data-select-submit')) {
    const form = select.closest('form');
    if (form) form.requestSubmit();
  }
});
