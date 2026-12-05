import { BrowserQRCodeReader } from '@zxing/browser';

/**
 * check-in.js
 * ใช้กล้องสแกน QR และกรอกรหัสตั๋วสำหรับหน้า Organizer และ Staff
 * Author : 67160279 กนกพล แซ่ตั๊น
 * Created : 27/10/2569
 * Updated : 04/12/2569 67160279 กนกพล แซ่ตั๊น
 */

(() => {
  const root = document.querySelector('[data-check-in]');
  if (!root) return;

  const form = root.querySelector('[data-check-in-form]');
  if (!form) return;

  const resultBox = root.querySelector('[data-check-in-result]');
  const resultTitle = root.querySelector('[data-check-in-result-title]');
  const resultMessage = root.querySelector('[data-check-in-result-message]');
  const submitButton = root.querySelector('[data-check-in-submit]');
  const historyBody = root.querySelector('[data-check-in-history]');
  const scanUrl = root.dataset.scanUrl;
  const concertId = root.dataset.concertId;
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
  const video = root.querySelector('[data-check-in-video]');
  const camera = root.querySelector('[data-check-in-camera]');
  const cameraPlaceholder = root.querySelector('[data-check-in-camera-placeholder]');
  const cameraMessage = root.querySelector('[data-check-in-camera-message]');
  const cameraToggleButton = root.querySelector('[data-check-in-camera-toggle]');
  const codeReader = new BrowserQRCodeReader();
  let scannerControls = null;
  let checking = false;
  let startingCamera = false;
  let scannedCodes = new Set();

  const showResult = (success, title, message) => {
    resultBox.hidden = false;
    resultBox.classList.toggle('is-fail', !success);
    resultBox.setAttribute('role', success ? 'status' : 'alert');
    resultTitle.textContent = title;
    resultMessage.textContent = message;
  };

  const updateStats = (stats) => {
    root.querySelector('[data-check-in-stat="checked-in"]').textContent = Number(stats.checkedIn).toLocaleString();
    root.querySelector('[data-check-in-stat="not-checked-in"]').textContent = Number(stats.notCheckedIn).toLocaleString();
    root.querySelector('[data-check-in-stat="total"]').textContent = Number(stats.total).toLocaleString();
  };

  const addHistoryRow = (scan) => {
    if (!historyBody || !scan) return;

    const existing = historyBody.querySelector(`[data-check-in-history-row="${scan.id}"]`);
    if (existing) existing.remove();
    historyBody.querySelector('[data-check-in-history-empty]')?.remove();

    if (historyBody.hasAttribute('data-check-in-compact-history')) {
      const historyItem = document.createElement('article');
      historyItem.className = 'staff-check-in-history__row';
      historyItem.classList.toggle('is-fail', !scan.status);
      historyItem.dataset.checkInHistoryRow = scan.id;

      const time = document.createElement('time');
      time.className = 'staff-check-in-history__time';
      time.textContent = scan.time.slice(0, 5);

      const details = document.createElement('div');
      details.className = 'staff-check-in-history__details';
      const name = document.createElement('strong');
      name.textContent = scan.name;
      const ticketInfo = document.createElement('span');
      ticketInfo.textContent = `${scan.zone} ${scan.seat}`;
      details.append(name, ticketInfo);

      const status = document.createElement('span');
      status.className = `staff-check-in-status ${scan.status ? 'is-pass' : 'is-fail'}`;
      status.textContent = scan.statusLabel;

      historyItem.append(time, details, status);
      historyBody.prepend(historyItem);
      return;
    }

    const row = document.createElement('tr');
    row.dataset.checkInHistoryRow = scan.id;
    row.classList.toggle('is-fail', !scan.status);

    const timeCell = document.createElement('td');
    timeCell.textContent = scan.time;

    const nameCell = document.createElement('td');
    nameCell.textContent = scan.name;

    const zoneCell = document.createElement('td');
    const zoneName = document.createElement('span');
    zoneName.textContent = scan.zone;
    const seatName = document.createElement('small');
    seatName.textContent = scan.seat;
    zoneCell.append(zoneName, seatName);

    const statusCell = document.createElement('td');
    const status = document.createElement('span');
    status.className = `check-in-status ${scan.status ? 'is-pass' : 'is-fail'}`;
    status.textContent = scan.statusLabel;
    statusCell.append(status);

    row.append(timeCell, nameCell, zoneCell, statusCell);
    historyBody.prepend(row);
  };

  const submitTicketCode = async (ticketCode) => {
    if (checking || !ticketCode.trim()) return;

    checking = true;
    submitButton.disabled = true;

    try {
      const body = new URLSearchParams({
        concert_id: concertId,
        ticket_code: ticketCode.trim(),
      });

      const response = await fetch(scanUrl, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
          'X-CSRF-TOKEN': csrfToken,
        },
        credentials: 'same-origin',
        body,
      });
      const data = await response.json();

      showResult(data.success, data.success ? 'สิทธิ์ถูกต้อง (PASS)' : 'ตรวจสอบไม่สำเร็จ', data.message);
      if (data.stats) updateStats(data.stats);
      if (data.scan) addHistoryRow(data.scan);

      if (data.success) {
        form.elements.ticket_code.value = '';
      }
    } catch (error) {
      console.error('Unable to validate ticket.', error);
      showResult(false, 'เกิดข้อผิดพลาด', 'ไม่สามารถติดต่อระบบตรวจสอบตั๋วได้ กรุณาลองอีกครั้ง');
    } finally {
      checking = false;
      submitButton.disabled = false;
    }
  };

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    submitTicketCode(form.elements.ticket_code.value);
  });

  const updateCameraButton = (isOpen) => {
    cameraToggleButton.setAttribute('aria-pressed', String(isOpen));
    cameraToggleButton.setAttribute('aria-label', isOpen ? 'ปิดกล้อง' : 'เปิดกล้อง');
    cameraToggleButton.title = isOpen ? 'ปิดกล้อง' : 'เปิดกล้อง';
  };

  const stopCamera = () => {
    scannerControls?.stop();
    scannerControls = null;
    scannedCodes = new Set();
    video.srcObject = null;
    video.hidden = true;
    camera.classList.remove('is-active');
    cameraPlaceholder.hidden = false;
    updateCameraButton(false);
    cameraMessage.textContent = 'กด “เปิดกล้อง” เพื่อเริ่มสแกน QR Code';
  };

  const startCamera = async () => {
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
      cameraMessage.textContent = 'อุปกรณ์นี้เปิดกล้องไม่ได้ กรุณาใช้ HTTPS หรือ localhost แล้วกรอกรหัสตั๋วแทน';
      return;
    }

    startingCamera = true;
    cameraToggleButton.disabled = true;
    cameraMessage.textContent = 'กำลังขออนุญาตใช้กล้อง…';

    try {
      const controls = await codeReader.decodeFromConstraints({
        audio: false,
        video: { facingMode: { ideal: 'environment' } },
      }, video, (result) => {
        if (!result || checking) return;
        const ticketCode = result.getText();
        if (scannedCodes.has(ticketCode)) return;
        scannedCodes.add(ticketCode);
        submitTicketCode(ticketCode);
      });
      scannerControls = controls;
      video.hidden = false;
      cameraPlaceholder.hidden = false;
      camera.classList.add('is-active');
      updateCameraButton(true);
      cameraMessage.textContent = 'กล้องพร้อมใช้งาน วาง QR Code ในกรอบเพื่อสแกน';
    } catch (error) {
      console.error('Unable to start the check-in camera.', error);
      stopCamera();
      cameraMessage.textContent = 'เปิดกล้องหรืออ่าน QR Code ไม่สำเร็จ กรุณาอนุญาตการใช้กล้องหรือลองกรอกรหัสตั๋ว';
    } finally {
      startingCamera = false;
      cameraToggleButton.disabled = false;
    }
  };

  cameraToggleButton?.addEventListener('click', () => {
    if (startingCamera) return;
    if (scannerControls) {
      stopCamera();
      return;
    }
    startCamera();
  });

  window.addEventListener('pagehide', stopCamera);
})();
