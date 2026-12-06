/**
 * backoffice.js
 * ไฟล์รวม JS ของหลังบ้าน (Organizer / Admin / Staff) ใช้กับ layouts/backoffice และ layouts/staff (@vite)
 * แต่ละไฟล์ตรวจเองว่าหน้านั้นมี element ที่ต้องใช้ไหม (ฝั่ง User ใช้ user.js)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 01/12/2569 67160292 ธีรเมธ พลสาย
 */

import './backoffice/layout.js';      // เปิด/ปิด sidebar บนมือถือ/แท็บเล็ต
import './shared/dropdown.js';        // เมนู dropdown (เมนูออกจากระบบของ Staff, ตัวกรองต่าง ๆ)
import './shared/pagination.js';      // ปุ่ม "…" ในตัวแบ่งหน้า
import './shared/password-toggle.js'; // ปุ่มรูปตาแสดง/ซ่อนรหัสผ่าน
import './shared/realtime.js';       // ตัวเชื่อม Real-time (Laravel Echo + Reverb) พร้อมดึงข้อมูลซ้ำสำรอง
import './shared/check-in.js';       // ตรวจสอบสิทธิ์เข้างาน (Organizer + Staff)
import './user/concert-search.js';   // ช่องค้นหาและรายการแนะนำคอนเสิร์ต

// organizer/   views/organizer/*   (เพิ่ม import ของหน้า Organizer ตรงนี้)
import './organizer/dashboard.js';   // แผงควบคุม
import './organizer/concert-management.js';
import './backoffice/stepper.js';
import './backoffice/image-dropzone.js';
import './backoffice/rich-text-editor.js';
import './backoffice/confirm-dialog.js';
import './backoffice/seat-row-labels.js';
import './backoffice/seat-matrix.js';
import './organizer/concert-form.js';

// admin/       views/admin/*       (เพิ่ม import ของหน้า Admin ตรงนี้)
import './admin/users.js';           // จัดการผู้ใช้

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
