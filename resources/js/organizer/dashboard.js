/**
 * dashboard.js (Organizer)
 * แผงควบคุมของ Organizer: เปลี่ยนมุมมอง/ช่วงเวลา และวาดกราฟรายได้รายเดือน
 * ทำงานเฉพาะหน้าที่มี [data-organizer-dashboard] (organizer/dashboard.blade.php)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 * Updated : 30/11/2569 67160434 จิตฏิยากร โสภา
 */

(() => {
  const root = document.querySelector('[data-organizer-dashboard]');
  if (!root) return;

  const form = root.querySelector('.dashboard-filter');
  if (!form) return;

  const dropdowns = [...form.querySelectorAll('[data-dashboard-dropdown]')];

  const closeDropdown = (dropdown) => {
    dropdown.classList.remove('is-open');
    dropdown.querySelector('[data-dashboard-dropdown-menu]').hidden = true;
    dropdown.querySelector('[data-dashboard-dropdown-button]').setAttribute('aria-expanded', 'false');
  };

  const closeAllDropdowns = (except = null) => {
    dropdowns.forEach((dropdown) => {
      if (dropdown !== except) closeDropdown(dropdown);
    });
  };

  dropdowns.forEach((dropdown) => {
    const button = dropdown.querySelector('[data-dashboard-dropdown-button]');
    const menu = dropdown.querySelector('[data-dashboard-dropdown-menu]');

    button.addEventListener('click', (event) => {
      event.stopPropagation();
      const isOpen = !menu.hidden;
      closeAllDropdowns(dropdown);
      dropdown.classList.toggle('is-open', !isOpen);
      menu.hidden = isOpen;
      button.setAttribute('aria-expanded', String(!isOpen));
    });

    dropdown.querySelectorAll('[data-dashboard-option]').forEach((option) => {
      option.addEventListener('click', () => {
        const hiddenInput = dropdown.querySelector('input[type="hidden"]');
        const label = button.querySelector('span');

        hiddenInput.value = option.dataset.value;
        label.textContent = option.textContent.trim();
        dropdown.dataset.selectedValue = option.dataset.value;
        closeDropdown(dropdown);
        form.submit();
      });
    });
  });

  document.addEventListener('click', () => closeAllDropdowns());
})();
