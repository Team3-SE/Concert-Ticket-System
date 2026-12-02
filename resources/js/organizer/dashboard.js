/**
 * dashboard.js (Organizer)
 * แผงควบคุมของ Organizer: เปลี่ยนมุมมอง/ช่วงเวลา และวาดกราฟรายได้รายเดือน
 * ทำงานเฉพาะหน้าที่มี [data-organizer-dashboard] (organizer/dashboard.blade.php)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 02/12/2569 67160434 จิตฏิยากร โสภา
 */

(() => {
  const root = document.querySelector('[data-organizer-dashboard]');
  if (!root) return;

  const form = root.querySelector('.dashboard-filter');
  if (!form) return;

  form.querySelectorAll('[data-dashboard-option]').forEach((option) => {
    option.addEventListener('click', () => {
      const dropdown = option.closest('[data-dropdown]');
      const hiddenInput = dropdown.querySelector('input[type="hidden"]');
      hiddenInput.value = option.dataset.value;
      form.requestSubmit();
    });
  });
})();
