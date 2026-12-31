/**
 * check-booking.js (Admin)
 * ควบคุมตัวกรองสถานะและ Modal รายละเอียดการจอง
 * Author: 67160434 จิตฏิยากร โสภา
 * Created: 08/12/2569
 * Updated: 08/12/2569 67160434 จิตฏิยากร โสภา
 */

(() => {
  const SEARCH_DEBOUNCE_MS = 400;
  const root = document.querySelector('[data-check-booking]');
  if (!root) return;

  const form = root.querySelector('[data-filter-form]');
  const searchInput = root.querySelector('[data-search-input]');
  const dropdown = root.querySelector('[data-status-dropdown]');
  const toggle = root.querySelector('[data-status-toggle]');
  const menu = root.querySelector('[data-status-menu]');
  const valueInput = root.querySelector('[data-status-value]');
  const statusLabel = root.querySelector('[data-status-label]');
  let searchTimer = null;
  let activeModal = null;
  let previouslyFocusedElement = null;

  const closeDropdown = () => {
    dropdown.classList.remove('is-open');
    menu.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
  };

  const openModal = (modal, trigger) => {
    if (!modal) return;

    activeModal = modal;
    previouslyFocusedElement = trigger;
    modal.hidden = false;
    document.body.classList.add('check-booking-modal-open');
    const dialog = modal.querySelector('[role="dialog"]');
    dialog.focus();
    modal.querySelector('[data-modal-close]').focus();
  };

  const closeModal = () => {
    if (!activeModal) return;

    activeModal.hidden = true;
    document.body.classList.remove('check-booking-modal-open');
    activeModal = null;
    if (previouslyFocusedElement) previouslyFocusedElement.focus();
    previouslyFocusedElement = null;
  };

  toggle.addEventListener('click', () => {
    const isOpen = !menu.hidden;
    menu.hidden = isOpen;
    dropdown.classList.toggle('is-open', !isOpen);
    toggle.setAttribute('aria-expanded', String(!isOpen));
  });

  menu.addEventListener('click', (event) => {
    const option = event.target.closest('[data-status-option]');
    if (!option) return;

    valueInput.value = option.dataset.value || '';
    statusLabel.textContent = option.textContent.trim();
    closeDropdown();
    form.requestSubmit();
  });

  document.addEventListener('click', (event) => {
    if (!dropdown.contains(event.target)) closeDropdown();
  });

  searchInput.addEventListener('input', () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => form.requestSubmit(), SEARCH_DEBOUNCE_MS);
  });

  root.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-modal-open]');
    if (trigger) {
      const modalId = trigger.dataset.modalOpen;
      const modal = Array.from(root.querySelectorAll('[data-booking-modal]'))
        .find((candidate) => candidate.dataset.bookingModal === modalId);
      openModal(modal, trigger);
      return;
    }

    if (event.target.closest('[data-modal-close]')) {
      closeModal();
      return;
    }

    if (activeModal && event.target === activeModal) closeModal();
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeDropdown();
      closeModal();
    }
  });
})();
