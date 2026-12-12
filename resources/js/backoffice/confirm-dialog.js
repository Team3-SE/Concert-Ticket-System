/**
 * confirm-dialog.js
 * เปิด popup ยืนยัน/สำเร็จกลาง แล้วรอผลว่าผู้ใช้กดยืนยันหรือยกเลิก
 * Author : 67160124 จิราณุ วรรณารักษ์
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160124 จิราณุ วรรณารักษ์
 */

const VARIANT_CLASSES = ['bo-btn--primary', 'bo-btn--danger', 'bo-btn--success'];

/**
 * renderDetails(container, details)
 * ใส่แถวรายละเอียดลงกล่อง <dl> ด้วย textContent เพื่อกัน XSS
 *
 * @param {HTMLElement|null} container กล่องรายละเอียด
 * @param {{label: string, value: string}[]} details แถวที่จะแสดง
 */
function renderDetails(container, details) {
    if (!container) {
        return;
    }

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
}

/**
 * openConfirmDialog(dialog, options)
 * ตั้งข้อความ เปิด popup และคืน Promise ที่เป็น true เมื่อกดยืนยัน
 *
 * @param {HTMLDialogElement} dialog popup จาก partials/backoffice/confirm-dialog.blade.php
 * @param {{title?: string, message?: string, details?: Array, confirmText?: string, confirmVariant?: string}} options ข้อความที่จะแสดง
 * @return {Promise<boolean>} true เมื่อกดยืนยัน, false เมื่อยกเลิกหรือกด Esc
 */
export function openConfirmDialog(dialog, options = {}) {
    const titleElement = dialog.querySelector('[data-confirm-title]');
    const messageElement = dialog.querySelector('[data-confirm-message]');
    const acceptButton = dialog.querySelector('[data-confirm-accept]');
    const cancelButton = dialog.querySelector('[data-confirm-cancel]');

    if (options.title !== undefined) {
        titleElement.textContent = options.title;
    }
    if (options.message !== undefined) {
        messageElement.textContent = options.message;
        messageElement.hidden = options.message === '';
    }
    if (options.confirmText !== undefined) {
        acceptButton.textContent = options.confirmText;
    }
    if (options.confirmVariant !== undefined) {
        acceptButton.classList.remove(...VARIANT_CLASSES);
        acceptButton.classList.add(`bo-btn--${options.confirmVariant}`);
    }
    renderDetails(dialog.querySelector('[data-confirm-details]'), options.details ?? []);

    return new Promise((resolve) => {
        const finish = (isConfirmed) => {
            acceptButton.removeEventListener('click', onAccept);
            cancelButton?.removeEventListener('click', onCancel);
            dialog.removeEventListener('cancel', onCancel);
            if (dialog.open) {
                dialog.close();
            }
            resolve(isConfirmed);
        };
        const onAccept = () => finish(true);
        const onCancel = (event) => {
            event.preventDefault();
            finish(false);
        };

        acceptButton.addEventListener('click', onAccept);
        cancelButton?.addEventListener('click', onCancel);
        // Esc ยิง event cancel ของ <dialog>
        dialog.addEventListener('cancel', onCancel);

        dialog.showModal();
    });
}
