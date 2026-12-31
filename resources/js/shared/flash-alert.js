/**
 * flash-alert.js
 * ข้อความแจ้งผลหลังทำรายการ (partials/flash-alert) ใช้ทั้งฝั่ง User และหลังบ้าน: กดปิด, ข้อความสำเร็จหายเองเมื่อวงแหวนนับถอยหลังครบ
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 25/12/2569
 */

/*
 * - ข้อความสำเร็จ (data-flash-autoclose): หายเมื่อ animation ของวงแหวน (data-flash-timer) จบ
 *   เอาเมาส์ชี้ = animation หยุด จึงหยุดนับไปด้วย (CSS animation-play-state)
 * - ผู้ใช้ที่ตั้งค่าลดการเคลื่อนไหว: ไม่มี animation จึงใช้ setTimeout ตามเวลาเดียวกันแทน
 * - ข้อความผิดพลาด: ค้างไว้จนกดปุ่มปิด (data-flash-close)
 */

const AUTO_CLOSE_MS = 4000;
const LEAVE_ANIMATION_MS = 220;
const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * dismissFlash(toast)
 * เลื่อนข้อความออกแล้วลบทิ้ง ถ้าไม่เหลือข้อความในกล่องแล้วลบกล่องด้วย
 * param : toast (element .flash-toast)
 * return : -
 */
const dismissFlash = (toast) => {
  if (!toast || toast.classList.contains('is-leaving')) return;
  const stack = toast.closest('[data-flash-stack]');

  const remove = () => {
    toast.remove();
    if (stack && !stack.querySelector('[data-flash]')) stack.remove();
  };

  if (prefersReducedMotion()) {
    remove();
    return;
  }
  toast.classList.add('is-leaving');
  window.setTimeout(remove, LEAVE_ANIMATION_MS);
};

/**
 * initFlashAlerts()
 * ผูกปุ่มปิดและการหายเองของข้อความที่มีอยู่ในหน้า
 * return : -
 */
const initFlashAlerts = () => {
  document.querySelectorAll('[data-flash]').forEach((toast) => {
    toast.querySelector('[data-flash-close]')?.addEventListener('click', () => dismissFlash(toast));

    if (!toast.hasAttribute('data-flash-autoclose')) return;

    if (prefersReducedMotion()) {
      window.setTimeout(() => dismissFlash(toast), AUTO_CLOSE_MS);
      return;
    }
    toast.querySelector('[data-flash-timer]')?.addEventListener('animationend', () => dismissFlash(toast), { once: true });
  });
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initFlashAlerts, { once: true });
} else {
  initFlashAlerts();
}
