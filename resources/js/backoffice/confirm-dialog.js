/**
 * confirm-dialog.js
 * เปิด popup ยืนยัน/แจ้งผล (partials/backoffice/confirm-dialog) แล้วรอผู้ใช้กดปุ่ม
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 10/12/2569 67160141 พรไพลิน ศรีภา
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

  const messageElement = dialog.querySelector('[data-confirm-message]');
  if (messageElement) {
    if (messageElement.dataset.defaultMessage === undefined) messageElement.dataset.defaultMessage = messageElement.textContent;
    messageElement.textContent = options.message ?? messageElement.dataset.defaultMessage;
  }

  return new Promise((resolve) => {
    let confirmed = false;
    const okButton = dialog.querySelector('[data-confirm-ok]');
    const cancelButton = dialog.querySelector('[data-confirm-cancel]');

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
 * เปิดกล่องยืนยันก่อนส่งฟอร์มและส่งฟอร์มต่อเมื่อผู้ใช้กดยืนยัน
 * Author: 67160298 พิชัย ทองพงษ์พันธ์
 * Created: 04/12/2569
 * Updated: 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
 */
export function initConfirmDialog() {
    const dialogElement = document.querySelector('[data-confirm-dialog]');
    if (!dialogElement) {
        return;
    }

    const titleElement = dialogElement.querySelector('[data-confirm-title]');
    const messageElement = dialogElement.querySelector('[data-confirm-message]');
    const okButton = dialogElement.querySelector('[data-confirm-ok]');
    const cancelButtons = Array.from(dialogElement.querySelectorAll('[data-confirm-cancel]'));

    let pendingForm = null;
    let skipConfirmationOnce = false;

    function openDialog(targetForm, triggerElement) {
        pendingForm = targetForm;
        if (titleElement) {
            titleElement.textContent = triggerElement?.dataset.confirmTitle || 'ยืนยันการทำรายการ';
        }
        if (messageElement) {
            messageElement.textContent = triggerElement?.dataset.confirmMessage || 'คุณต้องการบันทึกข้อมูลใช่หรือไม่?';
        }
        if (okButton) {
            okButton.textContent = triggerElement?.dataset.confirmLabel || 'ยืนยัน';
        }
        dialogElement.hidden = false;
    }

    function closeDialog() {
        dialogElement.hidden = true;
        pendingForm = null;
    }

    document.addEventListener('submit', (event) => {
        const targetForm = event.target;
        if (!(targetForm instanceof HTMLFormElement)) {
            return;
        }

        if (skipConfirmationOnce) {
            skipConfirmationOnce = false;
            return;
        }

        const submitter = event.submitter || targetForm.querySelector('[data-confirm="true"]');
        if (submitter && submitter.dataset.confirm === 'true') {
            event.preventDefault();
            openDialog(targetForm, submitter);
        }
    });

    okButton?.addEventListener('click', () => {
        const formToSubmit = pendingForm;
        closeDialog();
        if (formToSubmit) {
            skipConfirmationOnce = true;
            if (typeof formToSubmit.requestSubmit === 'function') {
                formToSubmit.dataset.confirmationAccepted = '1';
                formToSubmit.requestSubmit();
            } else {
                formToSubmit.submit();
            }
        }
    });

    cancelButtons.forEach((buttonElement) => {
        buttonElement.addEventListener('click', closeDialog);
    });
}

document.addEventListener('DOMContentLoaded', initConfirmDialog);
