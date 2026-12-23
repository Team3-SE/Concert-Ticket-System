/**
 * confirm-dialog.js
 * เปิด popup ยืนยัน/แจ้งผล (partials/backoffice/confirm-dialog) แล้วรอผู้ใช้กดปุ่ม
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160124 จิราณุ วรรณารักษ์
 */

/*
 * วิธีใช้ :
 *   import { openConfirm } from '../backoffice/confirm-dialog.js';
 *   const ok = await openConfirm('reissueConfirm');                      // true = กดยืนยัน/ตกลง
 *   await openConfirm('reissueSuccess', { message: 'ข้อความอื่นแทนค่าเดิม' });
 *   await openConfirm(dialogElement, { confirmVariant: 'danger', details: [{ label: 'ชื่อ', value: '...' }] });
 *
 * ฟอร์มที่ต้องยืนยันก่อนส่ง (เช่น ฟอร์มสร้างคอนเสิร์ต): ใส่ที่ปุ่ม submit
 *   data-confirm="true" data-confirm-target="{id ของ popup}"
 *   data-confirm-title / data-confirm-message / data-confirm-label (ไม่ใส่ = ใช้ข้อความใน Blade)
 *   กดยืนยันแล้วระบบส่งฟอร์มต่อเอง และตั้ง form.dataset.confirmationAccepted = '1' ให้ JS ของหน้านั้นรู้ว่ายืนยันแล้ว
 */

const DEFAULT_FORM_DIALOG_ID = 'formConfirm';

/**
 * setDialogText(element, text)
 * เปลี่ยนข้อความใน popup โดยจำข้อความเดิมจาก Blade ไว้ (ไม่ส่ง text = กลับเป็นข้อความเดิม)
 * param : element, text
 * return : -
 */
const setDialogText = (element, text) => {
  if (!element) return;
  if (element.dataset.defaultText === undefined) element.dataset.defaultText = element.textContent;
  element.textContent = text ?? element.dataset.defaultText;
};

/**
 * setConfirmVariant(button, variant)
 * เปลี่ยนสีปุ่มยืนยัน (bo-btn--primary / danger / success) ไม่ส่ง variant = คงสีเดิมจาก Blade
 * param : button, variant
 * return : -
 */
const setConfirmVariant = (button, variant) => {
  if (!button || !variant) return;
  button.classList.remove('bo-btn--primary', 'bo-btn--danger', 'bo-btn--success');
  button.classList.add(`bo-btn--${variant}`);
};

/**
 * renderDetails(container, details)
 * ใส่แถวรายละเอียดลงกล่อง <dl data-confirm-details> ด้วย textContent (กัน XSS) ไม่มีแถว = ซ่อนกล่อง
 * param : container, details [{ label, value }]
 * return : -
 */
const renderDetails = (container, details = []) => {
  if (!container) return;
  container.replaceChildren();
  container.hidden = details.length === 0;

  details.forEach((detail) => {
    const row = document.createElement('div');
    row.className = 'bo-confirm__detail-row';
    const label = document.createElement('dt');
    label.textContent = detail.label;
    const value = document.createElement('dd');
    value.textContent = detail.value || '-';
    row.append(label, value);
    container.append(row);
  });
};

/**
 * openConfirm(target, options)
 * เปิด popup แล้วคืน Promise ที่ resolve เมื่อปิด popup
 * param : target (id หรือ element ของ <dialog>),
 *         options { title, message, confirmText, confirmVariant, details } (ไม่ส่ง = ใช้ข้อความเดิมใน Blade)
 * return : Promise<boolean> (true = กดปุ่ม data-confirm-ok, false = ยกเลิก หรือกด Esc)
 */
export const openConfirm = (target, options = {}) => {
  const dialog = typeof target === 'string' ? document.getElementById(target) : target;
  if (!dialog) return Promise.resolve(false);

  const okButton = dialog.querySelector('[data-confirm-ok]');
  const cancelButton = dialog.querySelector('[data-confirm-cancel]');
  setDialogText(dialog.querySelector('[data-confirm-title]'), options.title);
  setDialogText(dialog.querySelector('[data-confirm-message]'), options.message);
  setDialogText(okButton, options.confirmText);
  setConfirmVariant(okButton, options.confirmVariant);
  renderDetails(dialog.querySelector('[data-confirm-details]'), options.details);

  return new Promise((resolve) => {
    let confirmed = false;

    const acceptDialog = () => {
      confirmed = true;
      dialog.close();
    };
    const cancelDialog = () => dialog.close();
    const finishDialog = () => {
      okButton?.removeEventListener('click', acceptDialog);
      cancelButton?.removeEventListener('click', cancelDialog);
      resolve(confirmed);
    };

    okButton?.addEventListener('click', acceptDialog);
    cancelButton?.addEventListener('click', cancelDialog);
    dialog.addEventListener('close', finishDialog, { once: true });

    if (!dialog.open) dialog.showModal();
    okButton?.focus();
  });
};

// ฟอร์มที่ยืนยันแล้ว: การส่งรอบถัดไปของฟอร์มนี้ไม่ต้องถามซ้ำ
let confirmedForm = null;

// ปุ่ม submit ที่มี data-confirm="true": หยุดการส่ง ถามยืนยันด้วย popup แล้วค่อยส่งต่อเมื่อกดยืนยัน
document.addEventListener('submit', async (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
  if (confirmedForm === form) {
    confirmedForm = null;
    return;
  }

  const submitter = event.submitter ?? form.querySelector('[data-confirm="true"]');
  if (submitter?.dataset.confirm !== 'true') return;

  event.preventDefault();
  const confirmed = await openConfirm(submitter.dataset.confirmTarget || DEFAULT_FORM_DIALOG_ID, {
    title: submitter.dataset.confirmTitle,
    message: submitter.dataset.confirmMessage,
    confirmText: submitter.dataset.confirmLabel,
  });
  if (!confirmed) return;

  confirmedForm = form;
  form.dataset.confirmationAccepted = '1';
  if (typeof form.requestSubmit !== 'function') {
    form.submit();
    return;
  }
  form.requestSubmit(submitter.form === form && submitter.type === 'submit' ? submitter : undefined);
});
