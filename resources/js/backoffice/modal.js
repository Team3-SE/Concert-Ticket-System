/**
 * modal.js
 * เปิด/ปิด popup ใหญ่กลาง (partials/backoffice/modal) ที่เป็น <dialog class="bo-modal">
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา
 */

/*
 * - ปุ่มที่มี data-modal-open="{id}" เปิด popup นั้น, ปุ่มที่มี data-modal-close ปิด popup ที่ครอบอยู่
 * - หน้าอื่นเรียกผ่าน JS ได้: import { openModal, closeModal } from '../backoffice/modal.js'
 */

/**
 * resolveDialog(target)
 * รับ id หรือ element แล้วคืน <dialog>
 * param : target (string id หรือ HTMLDialogElement)
 * return : HTMLDialogElement | null
 */
const resolveDialog = (target) => (typeof target === 'string' ? document.getElementById(target) : target);

/**
 * openModal(target)
 * เปิด popup (ถ้าเปิดอยู่แล้วไม่ทำอะไร)
 * param : target (id หรือ element)
 * return : HTMLDialogElement | null
 */
export const openModal = (target) => {
  const dialog = resolveDialog(target);
  if (dialog && !dialog.open) dialog.showModal();
  return dialog;
};

/**
 * closeModal(target)
 * ปิด popup
 * param : target (id หรือ element)
 * return : -
 */
export const closeModal = (target) => {
  const dialog = resolveDialog(target);
  if (dialog && dialog.open) dialog.close();
};

document.addEventListener('click', (event) => {
  const opener = event.target.closest('[data-modal-open]');
  if (opener) {
    openModal(opener.dataset.modalOpen);
    return;
  }

  const closer = event.target.closest('[data-modal-close]');
  if (closer) closeModal(closer.closest('dialog'));
});
