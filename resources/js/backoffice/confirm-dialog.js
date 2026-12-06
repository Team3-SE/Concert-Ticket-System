/**
 * confirm-dialog.js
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
