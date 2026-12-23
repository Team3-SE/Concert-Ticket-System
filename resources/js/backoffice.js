/**
 * backoffice.js
 * ไฟล์รวม JS ของหลังบ้าน (Organizer / Admin / Staff) ใช้กับ layouts/backoffice และ layouts/staff (@vite)
 * แต่ละไฟล์ตรวจเองว่าหน้านั้นมี element ที่ต้องใช้ไหม (ฝั่ง User ใช้ user.js)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 09/12/2569 67160124 จิราณุ วรรณารักษ์
 */

import './backoffice/layout.js';      // เปิด/ปิด sidebar บนมือถือ/แท็บเล็ต
import './backoffice/select.js';      // ช่องเลือก dropdown กลาง (.bo-select) ใส่ค่าใน hidden input / submit ตัวกรอง
import './backoffice/modal.js';       // popup ใหญ่กลาง (data-modal-open / data-modal-close)
import './backoffice/confirm-dialog.js'; // popup ยืนยัน/แจ้งผลกลาง
import './backoffice/seat-map.js';    // ผังที่นั่งแสดงสถานะ + โหมดเลือกที่นั่ง
import './backoffice/stepper.js';     // ขั้นตอนของฟอร์มหลายหน้า
import './backoffice/image-dropzone.js';
import './backoffice/rich-text-editor.js';
import './backoffice/seat-row-labels.js';
import './backoffice/seat-matrix.js';  // ตั้งผังที่นั่งตอนสร้างโซน
import './shared/dropdown.js';        // เมนู dropdown (เมนูออกจากระบบของ Staff, ตัวกรองต่าง ๆ)
import './shared/pagination.js';      // ปุ่ม "…" ในตัวแบ่งหน้า
import './shared/password-toggle.js'; // ปุ่มรูปตาแสดง/ซ่อนรหัสผ่าน
import './shared/realtime.js';       // ตัวเชื่อม Real-time (Laravel Echo + Reverb) พร้อมดึงข้อมูลซ้ำสำรอง
import './shared/check-in.js';       // ตรวจสอบสิทธิ์เข้างาน (Organizer + Staff)
import './user/concert-search.js';   // ช่องค้นหาและรายการแนะนำคอนเสิร์ต

import './backoffice/account-status.js';  // popup ระงับ/ปลดระงับบัญชี (partials/backoffice/account-status-modal)

// organizer/   views/organizer/*   (เพิ่ม import ของหน้า Organizer ตรงนี้)
import './organizer/dashboard.js';   // แผงควบคุม
import './organizer/concert-management.js';
import './organizer/buyers.js';      // รายการผู้ซื้อตั๋ว + ออกตั๋วใหม่
import './organizer/concert-form.js'; // ฟอร์มสร้างคอนเสิร์ต
import './organizer/staff.js';

// admin/       views/admin/*       (เพิ่ม import ของหน้า Admin ตรงนี้)
import './admin/users.js';           // จัดการผู้ใช้
import './admin/anomaly-report.js';  // รายการความผิดปกติ
import './admin/check-booking.js';   // ตรวจสอบการจอง

function dismissSuccessAlerts() {
  document.querySelectorAll('.bo-alert--ok[role="status"]').forEach((alertElement) => {
    window.setTimeout(() => {
      alertElement.classList.add('is-fading');
      window.setTimeout(() => alertElement.remove(), 250);
    }, 4000);
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', dismissSuccessAlerts, { once: true });
} else {
  dismissSuccessAlerts();
}
