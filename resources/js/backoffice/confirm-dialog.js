/**
 * confirm-dialog.js
 * เปิด popup ยืนยัน/แจ้งผล (partials/backoffice/confirm-dialog) แล้วรอผู้ใช้กดปุ่ม
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา
 */

/*
 * วิธีใช้ :
 *   import { openConfirm } from '../backoffice/confirm-dialog.js';
 *   const ok = await openConfirm('reissueConfirm');                      // true = กดยืนยัน/ตกลง
 *   await openConfirm('reissueSuccess', { message: 'ข้อความอื่นแทนค่าเดิม' });
 */

/**
 * openConfirm(id, options)
 * เปิด popup แล้วคืน Promise ที่ resolve เมื่อปิด popup
 * param : id (id ของ <dialog>), options { message } (ไม่ส่ง = ใช้ข้อความเดิมใน Blade)
 * return : Promise<boolean> (true = กดปุ่ม data-confirm-ok, false = ยกเลิก หรือกด Esc)
 */
export const openConfirm = (id, options = {}) => {
  const dialog = document.getElementById(id);
  if (!dialog) return Promise.resolve(false);

  const messageEl = dialog.querySelector('[data-confirm-message]');
  if (messageEl) {
    if (messageEl.dataset.defaultMessage === undefined) messageEl.dataset.defaultMessage = messageEl.textContent;
    messageEl.textContent = options.message ?? messageEl.dataset.defaultMessage;
  }

  return new Promise((resolve) => {
    let confirmed = false;
    const okButton = dialog.querySelector('[data-confirm-ok]');
    const cancelButton = dialog.querySelector('[data-confirm-cancel]');

    const onOk = () => {
      confirmed = true;
      dialog.close();
    };
    const onCancel = () => dialog.close();
    const onClose = () => {
      okButton?.removeEventListener('click', onOk);
      cancelButton?.removeEventListener('click', onCancel);
      resolve(confirmed);
    };

    okButton?.addEventListener('click', onOk);
    cancelButton?.addEventListener('click', onCancel);
    dialog.addEventListener('close', onClose, { once: true });

    if (!dialog.open) dialog.showModal();
    okButton?.focus();
  });
};
