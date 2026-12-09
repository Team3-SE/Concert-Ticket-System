/**
 * select.js
 * dropdown ตัวกรองกลาง (.bo-select): กดตัวเลือกแล้วใส่ค่าใน hidden input และ submit ฟอร์ม
 * Author : 67160124 จิราณุ วรรณารักษ์
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160124 จิราณุ วรรณารักษ์
 */

// การเปิด/ปิดเมนูใช้ shared/dropdown.js ไฟล์นี้ดูแลแค่ตอนเลือกตัวเลือก
document.addEventListener('click', (event) => {
    const option = event.target.closest('[data-bo-select-option]');
    if (!option) {
        return;
    }

    const select = option.closest('[data-bo-select]');
    const input = select.querySelector('[data-bo-select-input]');
    const label = select.querySelector('[data-bo-select-label]');

    input.value = option.dataset.value;
    label.textContent = option.textContent.trim();

    select.querySelectorAll('[data-bo-select-option]').forEach((item) => {
        const isSelected = item === option;
        item.classList.toggle('is-selected', isSelected);
        item.setAttribute('aria-selected', String(isSelected));
    });

    const form = select.closest('form');
    if (form) {
        form.requestSubmit();
    }
});
