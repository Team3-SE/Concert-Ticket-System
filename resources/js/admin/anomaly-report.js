/**
 * anomaly-report.js (Admin)
 * ควบคุมตัวกรอง Drawer และ Modal การดำเนินการของหน้า Anomaly Report
 * Author : 67160434 จิตฏิยากร โสภา
 * Created : 03/12/2569
 * Updated : 03/12/2569 67160434 จิตฏิยากร โสภา
 */

(() => {
  const root = document.querySelector('[data-anomaly-report]');
  if (!root) return;

  const drawer = root.querySelector('[data-drawer]');
  const backdrop = root.querySelector('[data-drawer-backdrop]');
  const modalBackdrop = root.querySelector('[data-modal-backdrop]');
  const filterForm = root.querySelector('[data-filter-form]');
  const drawerTitle = root.querySelector('[data-drawer-title]');
  const drawerBooking = root.querySelector('[data-drawer-booking]');
  const drawerLoading = root.querySelector('[data-drawer-loading]');
  const drawerContent = root.querySelector('[data-drawer-content]');
  const drawerDetails = root.querySelector('[data-drawer-details]');
  const drawerMessage = root.querySelector('[data-drawer-message]');
  const drawerActions = root.querySelector('[data-drawer-actions]');
  const drawerFeedback = root.querySelector('[data-drawer-feedback]');
  const statusLabels = {
    unresolved: 'ยังไม่ได้แก้ไข',
    investigating: 'กำลังตรวจสอบ',
    resolved: 'แก้ไขแล้ว',
  };
  let currentReportId = null;
  let currentReport = null;
  let drawerOpenFrame = null;
  let drawerCloseTimer = null;
  let modalOpenFrame = null;
  let modalCloseTimer = null;

  const makeElement = (tagName, className, text) => {
    const element = document.createElement(tagName);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  };

  const statusBadge = (status, label) => {
    const badge = makeElement('span', `anomaly-status anomaly-status--${status}`, label || statusLabels[status] || status);
    badge.dataset.status = status;
    return badge;
  };

  const setFeedback = (message, isError = false) => {
    drawerFeedback.textContent = message;
    drawerFeedback.dataset.state = isError ? 'error' : 'success';
    drawerFeedback.hidden = false;
  };

  const setDrawerOpen = (isOpen) => {
    window.cancelAnimationFrame(drawerOpenFrame);
    drawerOpenFrame = null;
    window.clearTimeout(drawerCloseTimer);

    if (isOpen) {
      drawer.hidden = false;
      backdrop.hidden = false;
      drawerOpenFrame = window.requestAnimationFrame(() => {
        drawerOpenFrame = null;
        if (!drawer.hidden) {
          drawer.classList.add('is-open');
          backdrop.classList.add('is-open');
        }
      });
      document.body.classList.add('anomaly-drawer-open');
      root.querySelector('[data-drawer-close]').focus();
      return;
    }

    drawer.classList.remove('is-open');
    backdrop.classList.remove('is-open');
    document.body.classList.remove('anomaly-drawer-open');
    drawerCloseTimer = window.setTimeout(() => {
      if (!drawer.classList.contains('is-open')) {
        drawer.hidden = true;
        backdrop.hidden = true;
      }
    }, 200);
  };

  const setModalOpen = (isOpen) => {
    window.cancelAnimationFrame(modalOpenFrame);
    modalOpenFrame = null;
    window.clearTimeout(modalCloseTimer);

    if (isOpen) {
      modalBackdrop.hidden = false;
      modalOpenFrame = window.requestAnimationFrame(() => {
        modalOpenFrame = null;
        if (!modalBackdrop.hidden) modalBackdrop.classList.add('is-open');
      });
      document.body.classList.add('anomaly-modal-open');
      const activeModal = modalBackdrop.querySelector('[data-confirm-modal]:not([hidden])');
      const firstInput = activeModal.querySelector('textarea, button[type="submit"]');
      if (firstInput) firstInput.focus();
      return;
    }

    modalBackdrop.classList.remove('is-open');
    document.body.classList.remove('anomaly-modal-open');
    modalCloseTimer = window.setTimeout(() => {
      if (!modalBackdrop.classList.contains('is-open')) modalBackdrop.hidden = true;
    }, 200);
  };

  const appendDetail = (label, value, valueClass = '') => {
    drawerDetails.append(makeElement('dt', '', label));
    const content = valueClass
      ? statusBadge(valueClass, value)
      : makeElement('dd', '', value || '—');
    if (valueClass) {
      const wrapper = makeElement('dd');
      wrapper.append(content);
      drawerDetails.append(wrapper);
    } else {
      drawerDetails.append(content);
    }
  };

  const actionUrl = (action, reportId) => {
    const dataKey = {
      acknowledge: 'acknowledgeUrl',
      resolve: 'resolveUrl',
      'suspend-user': 'suspendUrl',
    }[action];
    return root.dataset[dataKey].replace('__ID__', encodeURIComponent(reportId));
  };

  const renderEvidence = (files) => {
    if (!files || files.length === 0) return;

    const evidenceSection = makeElement('div', 'anomaly-drawer__evidence');
    evidenceSection.append(makeElement('p', 'anomaly-drawer__resolution-label', 'ไฟล์หลักฐาน:'));
    files.forEach((file) => {
      const link = makeElement('a', 'anomaly-drawer__evidence-link', file.filename);
      link.href = file.url;
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
      evidenceSection.append(link);
    });
    drawerActions.append(evidenceSection);
  };

  const renderActions = (report) => {
    drawerActions.replaceChildren();
    if (report.status === 'resolved') {
      drawerActions.append(makeElement('p', 'anomaly-drawer__resolution-label', 'สรุปการแก้ไข:'));
      drawerActions.append(makeElement('div', 'anomaly-drawer__resolution', report.resolution_note || 'ไม่มีบันทึกสรุปการแก้ไข'));
      renderEvidence(report.evidence_files);
      return;
    }

    const section = makeElement('section', 'anomaly-drawer__quick-actions');
    section.append(makeElement('h3', '', 'การดำเนินการด่วน (QUICK ACTIONS)'));

    if (report.can_suspend_user) {
      const suspendButton = makeElement('button', 'anomaly-drawer__action anomaly-drawer__action--danger', '⚠ ระงับบัญชีผู้ใช้ถาวร');
      suspendButton.type = 'button';
      suspendButton.dataset.action = 'suspend-user';
      section.append(suspendButton);
    }

    if (report.status === 'unresolved') {
      const acknowledgeButton = makeElement('button', 'anomaly-drawer__action anomaly-drawer__action--neutral', 'รับทราบปัญหา');
      acknowledgeButton.type = 'button';
      acknowledgeButton.dataset.action = 'acknowledge';
      section.append(acknowledgeButton);
    } else if (report.status === 'investigating') {
      const resolveButton = makeElement('button', 'anomaly-drawer__action anomaly-drawer__action--neutral', 'แก้ไขปัญหา');
      resolveButton.type = 'button';
      resolveButton.dataset.action = 'resolve';
      section.append(resolveButton);
    }

    drawerActions.append(section);
  };

  const renderReport = (report) => {
    currentReport = report;
    drawerTitle.textContent = `รายละเอียด Error ${report.error_code}`;
    drawerBooking.textContent = `Booking ที่เกี่ยวข้อง: ${report.booking_code || '—'}`;
    drawerDetails.replaceChildren();
    appendDetail('ประเภทปัญหา', report.issue_type);
    if (report.user_email) appendDetail('อีเมลผู้ใช้', report.user_email);
    appendDetail('สถานะปัจจุบัน', report.status_label, report.status);
    appendDetail('เวลาที่เกิด', report.occurred_at);
    if (report.assigned_admin_email) appendDetail('ผู้รับผิดชอบ', report.assigned_admin_email);
    drawerMessage.textContent = report.alert_message || 'ไม่มีข้อความแจ้งเตือน';
    renderActions(report);

    const tableRow = root.querySelector(`[data-report-row="${report.id}"]`);
    if (tableRow) {
      const statusCell = tableRow.querySelector('[data-status-cell]');
      statusCell.replaceChildren(statusBadge(report.status, report.status_label));
      tableRow.querySelector('[data-assigned-admin]').textContent = report.assigned_admin_email || '—';
    }

    drawerContent.hidden = false;
    drawerLoading.hidden = true;
  };

  const requestDetails = async (reportId) => {
    const response = await fetch(root.dataset.detailUrl.replace('__ID__', encodeURIComponent(reportId)), {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.message || 'โหลดรายละเอียดไม่สำเร็จ');
    return result;
  };

  const loadReport = async (reportId) => {
    currentReportId = reportId;
    currentReport = null;
    drawerContent.hidden = true;
    drawerLoading.hidden = false;
    drawerFeedback.hidden = true;
    setDrawerOpen(true);

    try {
      renderReport(await requestDetails(reportId));
    } catch (error) {
      drawerLoading.hidden = true;
      setFeedback(error.message || 'ไม่สามารถเชื่อมต่อระบบได้ กรุณาลองอีกครั้ง', true);
    }
  };

  const populateSuspendDescription = (description, report) => {
    description.replaceChildren();
    description.append('คุณกำลังจะทำการเปลี่ยนสถานะบัญชีของ ');
    description.append(makeElement('strong', '', report.user_name || 'ผู้ใช้'));
    description.append(' (');
    description.append(makeElement('strong', '', report.user_id || '—'));
    description.append(') เป็น ');
    description.append(makeElement('strong', 'anomaly-modal__suspended-label', 'ถูกระงับ'));
  };

  const openActionModal = (action) => {
    if (!currentReport) return;

    const modal = modalBackdrop.querySelector(`[data-confirm-modal="${action}"]`);
    if (!modal) return;

    modalBackdrop.querySelectorAll('[data-confirm-modal]').forEach((item) => {
      item.hidden = item !== modal;
    });
    const form = modal.querySelector('[data-confirm-form]');
    form.reset();
    form.querySelectorAll('[data-modal-error]').forEach((error) => {
      error.hidden = true;
      error.textContent = '';
    });

    if (action === 'acknowledge') {
      modal.querySelector('[data-acknowledge-description]').textContent =
        `คุณต้องการรับทราบปัญหา ${currentReport.error_code} (Booking : ${currentReport.booking_code || '—'}) ใช่หรือไม่?`;
    } else if (action === 'resolve') {
      modal.querySelector('[data-resolve-description]').textContent =
        `คุณกำลังจะทำเครื่องหมายว่า Error #${currentReport.error_code} (Booking #${currentReport.booking_code || '—'}) แก้ไขแล้ว กรุณาระบุเหตุผลหรือสรุปวิธีแก้ไข`;
      modal.querySelector('[data-file-selection]').hidden = true;
    } else if (action === 'suspend-user') {
      populateSuspendDescription(modal.querySelector('[data-suspend-description]'), currentReport);
    }

    setModalOpen(true);
  };

  const formatFileSize = (size) => {
    if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
  };

  const submitAction = async (action, form) => {
    const submitButton = form.querySelector('[type="submit"]');
    const errorElement = form.querySelector('[data-modal-error]');
    errorElement.hidden = true;
    errorElement.textContent = '';
    submitButton.disabled = true;

    try {
      const response = await fetch(actionUrl(action, currentReportId), {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: new FormData(form),
      });
      const result = await response.json();
      if (!response.ok) {
        const validationMessage = result.errors ? Object.values(result.errors).flat()[0] : null;
        throw new Error(validationMessage || result.message || 'ดำเนินการไม่สำเร็จ');
      }

      renderReport(result.report);
      setModalOpen(false);
      setFeedback(result.message || 'บันทึกข้อมูลแล้ว');
    } catch (error) {
      errorElement.textContent = error.message || 'ไม่สามารถเชื่อมต่อระบบได้ กรุณาลองอีกครั้ง';
      errorElement.hidden = false;
    } finally {
      submitButton.disabled = false;
    }
  };

  root.addEventListener('click', (event) => {
    const detailButton = event.target.closest('[data-report-id]');
    if (detailButton) {
      loadReport(detailButton.dataset.reportId);
      return;
    }

    if (event.target.closest('[data-drawer-close]') || event.target === backdrop) {
      setDrawerOpen(false);
      return;
    }

    if (event.target.closest('[data-modal-cancel]') || event.target === modalBackdrop) {
      setModalOpen(false);
      return;
    }

    const removeFileButton = event.target.closest('[data-file-remove]');
    if (removeFileButton) {
      const form = removeFileButton.closest('form');
      form.querySelector('[data-evidence-input]').value = '';
      form.querySelector('[data-file-selection]').hidden = true;
      return;
    }

    const actionButton = event.target.closest('[data-action]');
    if (actionButton) openActionModal(actionButton.dataset.action);
  });

  root.querySelectorAll('[data-confirm-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      submitAction(form.dataset.confirmForm, form);
    });
  });

  root.querySelector('[data-evidence-input]').addEventListener('change', (event) => {
    const input = event.currentTarget;
    const file = input.files[0];
    const selection = input.closest('form').querySelector('[data-file-selection]');
    if (!file) {
      selection.hidden = true;
      return;
    }

    selection.querySelector('[data-file-name]').textContent = file.name;
    selection.querySelector('[data-file-size]').textContent = formatFileSize(file.size);
    selection.hidden = false;
  });

  root.querySelectorAll('[data-filter-option]').forEach((option) => {
    option.addEventListener('click', () => {
      const dropdown = option.closest('[data-dropdown]');
      const input = dropdown.querySelector('[data-filter-value]');
      input.value = option.dataset.value;
      dropdown.querySelector('[data-filter-label]').textContent = option.textContent.trim();
      filterForm.requestSubmit();
    });
  });

  const searchInput = filterForm.querySelector('input[name="search"]');
  let searchDebounce = null;
  let isComposing = false;

  const scheduleSearch = () => {
    window.clearTimeout(searchDebounce);
    searchDebounce = window.setTimeout(() => filterForm.requestSubmit(), 400);
  };

  searchInput.addEventListener('compositionstart', () => {
    isComposing = true;
    window.clearTimeout(searchDebounce);
  });
  searchInput.addEventListener('compositionend', () => {
    isComposing = false;
    scheduleSearch();
  });
  searchInput.addEventListener('input', (event) => {
    if (isComposing || event.isComposing) return;
    scheduleSearch();
  });
  searchInput.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') window.clearTimeout(searchDebounce);
  });
  filterForm.addEventListener('submit', () => window.clearTimeout(searchDebounce));

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !modalBackdrop.hidden) {
      setModalOpen(false);
    } else if (event.key === 'Escape' && !drawer.hidden) {
      setDrawerOpen(false);
    }
  });
})();
