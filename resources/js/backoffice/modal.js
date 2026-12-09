/**
 * modal.js
 * เปิด/ปิด popup กลาง (<dialog class="bo-modal">) ปิดได้ด้วย ×, ปุ่มยกเลิก และ Esc
 * Author : 67160124 จิราณุ วรรณารักษ์
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160124 จิราณุ วรรณารักษ์
 */

/**
 * openModal(dialog)
 * เปิด popup แบบ modal
 *
 * @param {HTMLDialogElement} dialog popup ที่จะเปิด
 */
export function openModal(dialog) {
    if (dialog && !dialog.open) {
        dialog.showModal();
    }
}

/**
 * closeModal(dialog)
 * ปิด popup
 *
 * @param {HTMLDialogElement} dialog popup ที่จะปิด
 */
export function closeModal(dialog) {
    if (dialog && dialog.open) {
        dialog.close();
    }
}

// ปุ่มที่มี data-modal-open="id" เปิด popup ตาม id
document.addEventListener('click', (event) => {
    const openButton = event.target.closest('[data-modal-open]');
    if (openButton) {
        openModal(document.getElementById(openButton.dataset.modalOpen));
        return;
    }

    // ปุ่ม × และปุ่มยกเลิกที่มี data-modal-close ปิด popup ที่ครอบอยู่
    const closeButton = event.target.closest('[data-modal-close]');
    if (closeButton) {
        closeModal(closeButton.closest('dialog'));
    }
});
