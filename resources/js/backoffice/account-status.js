/**
 * account-status.js
 * ขั้นตอนระงับ/ปลดระงับบัญชี: popup กรอกเหตุผล → popup ยืนยันซ้ำ → ส่งคำขอ → popup สำเร็จ
 * Author : 67160124 จิราณุ วรรณารักษ์
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160124 จิราณุ วรรณารักษ์
 */

import { openModal, closeModal } from './modal';
import { openConfirmDialog } from './confirm-dialog';

const STATUS_ACTIVE = 'active';
const STATUS_BANNED = 'banned';
const MESSAGE_REASON_REQUIRED = 'กรุณากรอกเหตุผลการระงับบัญชี';
const MESSAGE_REQUEST_FAILED = 'ไม่สามารถเปลี่ยนสถานะบัญชีได้ กรุณาลองใหม่อีกครั้ง';

/*
 * ข้อความของแต่ละโหมด
 * key คือสถานะปัจจุบันของบัญชี
 */
const MODE_TEXTS = {
    [STATUS_ACTIVE]: {
        nextStatus: STATUS_BANNED,
        modalTitle: 'ยืนยันการระงับบัญชีผู้ใช้งาน (Ban User)',
        reasonLabel: 'เหตุผลการระงับบัญชี',
        isReasonRequired: true,
        submitText: 'ระงับบัญชี',
        variant: 'danger',
        confirmTitle: 'ยืนยันการระงับบัญชี',
        successTitle: 'ระงับบัญชีสำเร็จ',
    },
    [STATUS_BANNED]: {
        nextStatus: STATUS_ACTIVE,
        modalTitle: 'ยืนยันการปลดระงับบัญชีผู้ใช้งาน (Unban User)',
        reasonLabel: 'เหตุผลการปลดระงับบัญชี',
        isReasonRequired: false,
        submitText: 'ปลดระงับบัญชี',
        variant: 'success',
        confirmTitle: 'ยืนยันการปลดระงับบัญชี',
        successTitle: 'ปลดระงับบัญชีสำเร็จ',
    },
};

const modal = document.getElementById('account-status-modal');
const confirmDialog = document.getElementById('account-status-confirm');
const successDialog = document.getElementById('account-status-success');

// ข้อมูลของผู้ใช้ที่กำลังจัดการอยู่
let currentTarget = null;

/**
 * showError(message)
 * แสดงข้อความผิดพลาดใต้ช่องเหตุผล
 *
 * @param {string} message ข้อความผิดพลาด ถ้าเป็นค่าว่างจะซ่อน
 */
function showError(message) {
    const errorElement = modal.querySelector('[data-account-status-error]');
    errorElement.textContent = message;
    errorElement.hidden = message === '';
}

/**
 * openStatusModal(button)
 * อ่านข้อมูลผู้ใช้จาก data-* ของปุ่ม ตั้งข้อความตามโหมด แล้วเปิด popup
 *
 * @param {HTMLElement} button ปุ่มที่มี data-account-status-open
 */
function openStatusModal(button) {
    const texts = MODE_TEXTS[button.dataset.currentStatus] ?? MODE_TEXTS[STATUS_ACTIVE];
    currentTarget = {
        updateUrl: button.dataset.updateUrl,
        name: button.dataset.userName,
        texts,
    };

    modal.querySelector('[data-modal-title]').textContent = texts.modalTitle;
    modal.querySelector('[data-account-status-name]').textContent = button.dataset.userName;
    modal.querySelector('[data-account-status-contact]').textContent = button.dataset.userContact;
    modal.querySelector('[data-account-status-reason-label]').textContent = texts.reasonLabel;
    modal.querySelector('[data-account-status-required]').hidden = !texts.isReasonRequired;
    modal.querySelector('[data-account-status-reason]').value = '';

    const submitButton = modal.querySelector('[data-account-status-submit]');
    submitButton.textContent = texts.submitText;
    submitButton.classList.remove('bo-btn--danger', 'bo-btn--success');
    submitButton.classList.add(`bo-btn--${texts.variant}`);

    showError('');
    openModal(modal);
}

/**
 * sendStatusRequest(reason)
 * ส่งคำขอเปลี่ยนสถานะไป server พร้อม CSRF token
 *
 * @param {string} reason เหตุผล
 * @return {Promise<object>} ข้อมูลที่ server ตอบกลับ
 * @throws {Error} เมื่อ server ตอบกลับไม่สำเร็จ
 */
async function sendStatusRequest(reason) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    const response = await fetch(currentTarget.updateUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
            status: currentTarget.texts.nextStatus,
            reason,
        }),
    });

    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(data.message || MESSAGE_REQUEST_FAILED);
    }

    return data;
}

/**
 * submitStatusChange()
 * ตรวจเหตุผล → ยืนยันซ้ำ → ส่งคำขอ → แสดงผลสำเร็จ แล้วโหลดตารางใหม่
 */
async function submitStatusChange() {
    const reason = modal.querySelector('[data-account-status-reason]').value.trim();
    const { texts } = currentTarget;

    if (texts.isReasonRequired && reason === '') {
        showError(MESSAGE_REASON_REQUIRED);
        return;
    }

    closeModal(modal);
    const isConfirmed = await openConfirmDialog(confirmDialog, {
        title: texts.confirmTitle,
        message: currentTarget.name,
        confirmVariant: texts.variant,
    });

    if (!isConfirmed) {
        openModal(modal);
        return;
    }

    try {
        const result = await sendStatusRequest(reason);

        await openConfirmDialog(successDialog, {
            title: texts.successTitle,
            message: '',
            details: [
                { label: 'ชื่อ', value: result.user?.name ?? currentTarget.name },
                { label: 'สถานะใหม่', value: result.user?.statusLabel ?? '' },
                { label: 'เหตุผล', value: result.reason ?? reason },
            ],
        });

        window.location.reload();
    } catch (error) {
        // แสดง error ใน popup เดิม ให้ผู้ใช้แก้แล้วกดใหม่ได้
        showError(error.message);
        openModal(modal);
    }
}

if (modal && confirmDialog && successDialog) {
    document.addEventListener('click', (event) => {
        const openButton = event.target.closest('[data-account-status-open]');
        if (openButton) {
            openStatusModal(openButton);
        }
    });

    modal.querySelector('[data-account-status-submit]').addEventListener('click', submitStatusChange);
}
