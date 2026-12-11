/**
 * resources/js/organizer/staff.js
 * ควบคุมการเปิด/ปิด dialog, ดรอปดาวน์สถานะ และเมนูจัดการบัญชีในหน้าจัดการเจ้าหน้าที่
 * Author : 67160438 ณัฐชา ยวญเจริญ
 * Created : 5/12/2569
 * Updated : 11/12/2569 67160438 ณัฐชา ยวญเจริญ
 */

const initializeStaffPage = () => {
  const openDialog = (dialog) => {
    if (!(dialog instanceof HTMLDialogElement)) return;
    if (!dialog.open) dialog.showModal();
  };

  const closeDialog = (dialog) => {
    if (!(dialog instanceof HTMLDialogElement)) return;
    if (dialog.open) dialog.close();
  };

  // ดรอปดาวน์ตัวกรองสถานะ
  const filterForm = document.querySelector('[data-staff-filter-form]');
  const statusDropdown = document.querySelector('[data-staff-page] [data-dropdown]');
  const statusToggle = statusDropdown?.querySelector('[data-dropdown-toggle]');
  const statusMenu = statusDropdown?.querySelector('[data-dropdown-menu]');
  const statusInput = filterForm?.querySelector('[data-status-input]');
  const statusLabel = statusToggle?.querySelector('[data-status-label]');

  const closeStatusDropdown = () => {
    if (!statusMenu || !statusToggle) return;
    statusMenu.hidden = true;
    statusToggle.setAttribute('aria-expanded', 'false');
  };

  // เมนูจัดการบัญชีต่อแถว
  const rowMenus = Array.from(document.querySelectorAll('.staff-row-menu'));
  const rowTriggers = Array.from(document.querySelectorAll('[data-staff-menu-trigger]'));

  const closeRowMenus = () => {
    rowMenus.forEach((menu) => {
      menu.hidden = true;
    });
    rowTriggers.forEach((trigger) => {
      trigger.setAttribute('aria-expanded', 'false');
    });
  };

  if (statusDropdown && statusToggle && statusMenu && statusInput && filterForm) {
    statusToggle.addEventListener('click', (event) => {
      event.stopPropagation();
      closeRowMenus();
      const willOpen = statusMenu.hidden;
      statusMenu.hidden = !willOpen;
      statusToggle.setAttribute('aria-expanded', String(willOpen));
    });

    statusMenu.querySelectorAll('[data-status-value]').forEach((optionBtn) => {
      optionBtn.addEventListener('click', () => {
        const nextValue = optionBtn.getAttribute('data-status-value') ?? '';
        statusInput.value = nextValue;
        if (statusLabel) {
          statusLabel.textContent = optionBtn.textContent.trim();
        }
        statusMenu.querySelectorAll('[data-status-value]').forEach((btn) => {
          btn.classList.toggle('is-selected', btn === optionBtn);
        });
        closeStatusDropdown();
        filterForm.submit();
      });
    });
  }

  rowTriggers.forEach((trigger) => {
    trigger.addEventListener('click', (event) => {
      event.stopPropagation();
      closeStatusDropdown();

      const menuId = trigger.getAttribute('data-menu-id');
      const targetMenu = menuId ? document.getElementById(menuId) : null;
      if (!targetMenu) return;

      const wasOpen = !targetMenu.hidden;
      closeRowMenus();
      if (wasOpen) return;

      const rect = trigger.getBoundingClientRect();
      targetMenu.hidden = false;
      targetMenu.style.top = `${Math.min(window.innerHeight - targetMenu.offsetHeight - 12, rect.bottom + 6)}px`;
      targetMenu.style.left = `${Math.max(12, rect.right - targetMenu.offsetWidth)}px`;
      trigger.setAttribute('aria-expanded', 'true');
    });
  });

  // Dialog เพิ่ม Staff
  const createDialog = document.querySelector('[data-staff-create-dialog]');
  const createTrigger = document.querySelector('[data-staff-create-trigger]');

  if (createDialog && createTrigger) {
    createTrigger.addEventListener('click', () => {
      closeStatusDropdown();
      closeRowMenus();
      openDialog(createDialog);
    });
  }

  // เปิด Dialog จากปุ่มจัดการบัญชี / รีเซ็ตรหัสผ่าน
  document.querySelectorAll('[data-staff-manage-trigger]').forEach((trigger) => {
    trigger.addEventListener('click', () => {
      closeStatusDropdown();
      closeRowMenus();
      const dialogId = trigger.getAttribute('aria-controls');
      const dialog = dialogId ? document.getElementById(dialogId) : null;
      openDialog(dialog);
    });
  });

  document.querySelectorAll('[data-staff-reset-trigger]').forEach((trigger) => {
    trigger.addEventListener('click', () => {
      closeStatusDropdown();
      closeRowMenus();
      const dialogId = trigger.getAttribute('data-dialog-id');
      const dialog = dialogId ? document.getElementById(dialogId) : null;
      openDialog(dialog);
    });
  });

  // ปุ่มแสดง/ซ่อนรหัสผ่านใน Dialog
  document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
      const input = button.parentElement?.querySelector('input');
      if (!input) return;
      input.type = input.type === 'password' ? 'text' : 'password';
    });
  });

  // ปุ่มปิด dialog
  document.querySelectorAll('[data-staff-dialog-close], [data-staff-create-close]').forEach((button) => {
    button.addEventListener('click', () => closeDialog(button.closest('dialog')));
  });

  // คลิกพื้นที่รอบนอก dialog เพื่อปิด
  document.querySelectorAll('dialog.staff-dialog').forEach((dialog) => {
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) closeDialog(dialog);
    });
  });

  // เปิด dialog อัตโนมัติเมื่อเกิด validation error (ทั้งฟอร์มสร้างและฟอร์มรีเซ็ตรหัสผ่าน)
  document.querySelectorAll('dialog.staff-dialog[data-open-on-load="true"]').forEach((dialog) => {
    openDialog(dialog);
  });

  // ปิดเมนูเมื่อคลิกนอกพื้นที่ เลื่อนหน้า หรือกด Escape
  document.addEventListener('click', (event) => {
    if (statusDropdown && !statusDropdown.contains(event.target)) {
      closeStatusDropdown();
    }
    if (!event.target.closest('.staff-row-menu') && !event.target.closest('[data-staff-menu-trigger]')) {
      closeRowMenus();
    }
  });

  window.addEventListener('scroll', closeRowMenus, { passive: true });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeStatusDropdown();
      closeRowMenus();
    }
  });
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initializeStaffPage, { once: true });
} else {
  initializeStaffPage();
}