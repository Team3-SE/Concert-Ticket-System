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

  // Dialog เลือกคอนเสิร์ตให้ Staff
  const concertPickerDialog = document.querySelector('[data-concert-picker-dialog]');
  const concertPickerForm = concertPickerDialog?.querySelector('[data-concert-picker-form]');
  const concertPickerSearch = concertPickerDialog?.querySelector('[data-concert-picker-search]');
  const concertPickerItems = Array.from(
    concertPickerDialog?.querySelectorAll('[data-concert-item]') ?? []
  );

  document.querySelectorAll('[data-concert-picker-trigger]').forEach((trigger) => {
    trigger.addEventListener('click', () => {
      closeStatusDropdown();
      closeRowMenus();

      if (!concertPickerDialog || !concertPickerForm) return;

      const staffId = trigger.getAttribute('data-staff-id');
      const urlTemplate = concertPickerForm.getAttribute('data-url-template');

      if (!staffId || !urlTemplate) {
        console.error('ไม่พบ Staff ID หรือ URL สำหรับบันทึกสิทธิ์คอนเสิร์ต');
        return;
      }

      // กำหนด URL สำหรับ Staff คนที่เลือก
      concertPickerForm.action = urlTemplate.replace(
        '__STAFF_ID__',
        encodeURIComponent(staffId)
      );

      // อ่านรายการคอนเสิร์ตที่ Staff ได้รับสิทธิ์อยู่แล้ว
      let assignedIds = [];

      try {
        assignedIds = JSON.parse(trigger.getAttribute('data-concert-ids') || '[]')
          .map(String);
      } catch (error) {
        console.error('ไม่สามารถอ่านรายการคอนเสิร์ตของ Staff ได้', error);
      }

      // ติ๊ก checkbox ตามสิทธิ์ปัจจุบัน
      concertPickerDialog.querySelectorAll('[data-concert-checkbox]').forEach((checkbox) => {
        checkbox.checked = assignedIds.includes(String(checkbox.value));
      });

      // ล้างช่องค้นหาและแสดงรายการทั้งหมด
      if (concertPickerSearch) {
        concertPickerSearch.value = '';
      }

      concertPickerItems.forEach((item) => {
        item.hidden = false;
      });

      openDialog(concertPickerDialog);
    });
  });

  // ค้นหาคอนเสิร์ตใน Dialog
  concertPickerSearch?.addEventListener('input', () => {
    const keyword = concertPickerSearch.value.trim().toLowerCase();

    concertPickerItems.forEach((item) => {
      const concertName = item.getAttribute('data-concert-name') || '';
      item.hidden = !concertName.includes(keyword);
    });
  });

  // เลือกคอนเสิร์ตทั้งหมด
  concertPickerDialog?.querySelector('[data-concert-select-all]')?.addEventListener('click', () => {
    concertPickerItems.forEach((item) => {
      const checkbox = item.querySelector('[data-concert-checkbox]');
      if (checkbox && !item.hidden) checkbox.checked = true;
    });
  });

  // ล้างการเลือกคอนเสิร์ตทั้งหมด
  concertPickerDialog?.querySelector('[data-concert-clear-all]')?.addEventListener('click', () => {
    concertPickerDialog.querySelectorAll('[data-concert-checkbox]').forEach((checkbox) => {
      checkbox.checked = false;
    });
  });

  // ปิด Dialog เลือกคอนเสิร์ต
  concertPickerDialog?.querySelectorAll('[data-concert-picker-close]')?.forEach((button) => {
    button.addEventListener('click', () => closeDialog(concertPickerDialog));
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
