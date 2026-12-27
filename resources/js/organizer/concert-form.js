/**
 * concert-form.js
 * จัดการสถานะและปฏิสัมพันธ์ของหน้าสร้าง/แก้ไขคอนเสิร์ต 3 ขั้นตอน
 * Author: 67160298 พิชัย ทองพงษ์พันธ์
 * Created: 04/12/2569
 * Updated: 16/12/2569 67160298 พิชัย ทองพงษ์พันธ์
 */
import { initStepper } from '../backoffice/stepper.js';
import { attachImageDropzone } from '../backoffice/image-dropzone.js';
import { attachRichTextEditor } from '../backoffice/rich-text-editor.js';
import { initSeatMatrix } from '../backoffice/seat-matrix.js';
import { findDuplicateSeatRowLabel, generateSeatRowLabels } from '../backoffice/seat-row-labels.js';

const DEFAULT_ZONE_COLOR = '#1D4ED8';
const DEFAULT_ROW_START = 'A';
const DEFAULT_TOTAL_ROWS = 5;
const DEFAULT_SEATS_PER_ROW = 10;
const MAX_TOTAL_ROWS = 26;
const MAX_SEATS_PER_ROW = 40;
const MAX_STANDING_CAPACITY = 15000;

document.addEventListener('DOMContentLoaded', () => {
    const rootElement = document.querySelector('[data-concert-form]');
    if (!rootElement) {
        return;
    }

    const customSelectStates = [];
    const customSelectRefreshers = new Map();

    const initializeCustomSelect = (selectElement) => {
        const fieldElement = selectElement.closest('.bo-field');
        const labelElement = fieldElement
            ? Array.from(fieldElement.querySelectorAll('label')).find((label) => label.htmlFor === selectElement.id)
            : null;
        if (!fieldElement || !labelElement) {
            return null;
        }

        const wrapperElement = document.createElement('div');
        wrapperElement.className = 'cf-select';
        selectElement.parentNode.insertBefore(wrapperElement, selectElement);
        wrapperElement.appendChild(selectElement);

        const labelId = labelElement.id || `${selectElement.id}_label`;
        const toggleId = `${selectElement.id}_toggle`;
        labelElement.id = labelId;
        labelElement.htmlFor = toggleId;

        const toggleElement = document.createElement('button');
        toggleElement.type = 'button';
        toggleElement.id = toggleId;
        toggleElement.className = 'cf-select__toggle';
        toggleElement.setAttribute('aria-haspopup', 'listbox');
        toggleElement.setAttribute('aria-expanded', 'false');
        toggleElement.setAttribute('aria-controls', `${selectElement.id}_menu`);

        const valueElement = document.createElement('span');
        valueElement.className = 'cf-select__value';
        valueElement.id = `${selectElement.id}_value`;
        toggleElement.setAttribute('aria-labelledby', `${labelId} ${valueElement.id}`);
        toggleElement.appendChild(valueElement);

        const menuElement = document.createElement('div');
        menuElement.className = 'cf-select__menu';
        menuElement.id = `${selectElement.id}_menu`;
        menuElement.setAttribute('role', 'listbox');
        menuElement.setAttribute('aria-labelledby', labelId);
        menuElement.hidden = true;

        const visibleNativeOptions = Array.from(selectElement.options)
            .filter((nativeOption) => !nativeOption.hasAttribute('data-custom-dropdown-hidden'));
        const optionElements = visibleNativeOptions.map((nativeOption) => {
            const optionElement = document.createElement('button');
            optionElement.type = 'button';
            optionElement.className = 'cf-select__option';
            optionElement.tabIndex = -1;
            optionElement.setAttribute('role', 'option');
            optionElement.dataset.value = nativeOption.value;
            optionElement.dataset.values = nativeOption.dataset.customSelectValues || nativeOption.value;
            optionElement.textContent = nativeOption.textContent.trim();
            optionElement.addEventListener('click', () => {
                const action = nativeOption.dataset.customSelectAction;
                closeMenu();
                toggleElement.focus();
                if (action) {
                    selectElement.dispatchEvent(new CustomEvent('custom-select-action', {
                        bubbles: true,
                        detail: { action },
                    }));
                    return;
                }

                selectElement.value = nativeOption.value;
                selectElement.dispatchEvent(new Event('change', { bubbles: true }));
            });
            menuElement.appendChild(optionElement);
            return optionElement;
        });

        const refresh = () => {
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            valueElement.textContent = selectedOption ? selectedOption.textContent.trim() : '';
            optionElements.forEach((optionElement) => {
                const isSelected = optionElement.dataset.values.split(',').includes(selectElement.value);
                optionElement.setAttribute('aria-selected', String(isSelected));
                optionElement.classList.toggle('is-selected', isSelected);
            });
        };

        const closeMenu = () => {
            menuElement.hidden = true;
            toggleElement.setAttribute('aria-expanded', 'false');
            wrapperElement.classList.remove('is-open');
        };

        const focusSelectedOption = () => {
            const selected = optionElements.find((optionElement) => (
                optionElement.dataset.values.split(',').includes(selectElement.value)
            ));
            (selected || optionElements[0])?.focus();
        };

        const openMenu = (moveFocus = false) => {
            customSelectStates.forEach((state) => {
                if (state.wrapper !== wrapperElement) state.close();
            });
            menuElement.hidden = false;
            toggleElement.setAttribute('aria-expanded', 'true');
            wrapperElement.classList.add('is-open');
            if (moveFocus) focusSelectedOption();
        };

        toggleElement.addEventListener('click', () => {
            if (menuElement.hidden) {
                openMenu();
            } else {
                closeMenu();
            }
        });

        toggleElement.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                openMenu(true);
            } else if (event.key === 'Escape') {
                closeMenu();
            }
        });

        menuElement.addEventListener('keydown', (event) => {
            const currentIndex = optionElements.indexOf(document.activeElement);
            let nextIndex = currentIndex;
            if (event.key === 'ArrowDown') nextIndex = (currentIndex + 1) % optionElements.length;
            if (event.key === 'ArrowUp') nextIndex = (currentIndex - 1 + optionElements.length) % optionElements.length;
            if (event.key === 'Home') nextIndex = 0;
            if (event.key === 'End') nextIndex = optionElements.length - 1;
            if (nextIndex !== currentIndex) {
                event.preventDefault();
                optionElements[nextIndex]?.focus();
            } else if (event.key === 'Escape') {
                closeMenu();
                toggleElement.focus();
            }
        });

        wrapperElement.addEventListener('focusout', (event) => {
            if (event.relatedTarget && !wrapperElement.contains(event.relatedTarget)) closeMenu();
        });

        selectElement.classList.add('cf-select__native');
        selectElement.tabIndex = -1;
        selectElement.setAttribute('aria-hidden', 'true');
        wrapperElement.append(toggleElement, menuElement);
        selectElement.addEventListener('change', refresh);
        refresh();

        return { wrapper: wrapperElement, close: closeMenu, refresh };
    };

    rootElement.querySelectorAll('[data-custom-select]').forEach((selectElement) => {
        const state = initializeCustomSelect(selectElement);
        if (state) {
            customSelectStates.push(state);
            customSelectRefreshers.set(selectElement, state.refresh);
        }
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('.cf-select')) {
            customSelectStates.forEach((state) => state.close());
        }
    });

    const THAI_MONTHS = [
        'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
        'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม',
    ];

    document.querySelectorAll('[data-cal-picker]').forEach((picker) => {
        const nativeInput = picker.querySelector('[data-cal-input]');
        const triggerBtn = picker.querySelector('[data-cal-trigger]');
        const labelEl = picker.querySelector('[data-cal-label]');
        const popoverEl = picker.querySelector('[data-cal-popover]');
        const monthBtn = picker.querySelector('[data-cal-month-btn]');
        const yearBtn = picker.querySelector('[data-cal-year-btn]');
        const monthMenu = picker.querySelector('[data-cal-month-menu]');
        const yearMenu = picker.querySelector('[data-cal-year-menu]');
        const gridWrap = picker.querySelector('[data-cal-grid-wrap]');
        const daysContainer = picker.querySelector('[data-cal-days]');
        const prevBtn = picker.querySelector('[data-cal-prev]');
        const nextBtn = picker.querySelector('[data-cal-next]');
        const todayBtn = picker.querySelector('[data-cal-today]');
        if (!nativeInput || !triggerBtn || !labelEl || !popoverEl || !monthBtn || !yearBtn || !daysContainer) return;

        const parseIsoDate = (isoStr) => {
            if (!isoStr || !/^\d{4}-\d{2}-\d{2}$/.test(isoStr)) return null;
            const [y, m, d] = isoStr.split('-').map(Number);
            return new Date(y, m - 1, d);
        };

        let selectedDate = parseIsoDate(nativeInput.value);
        let viewDate = selectedDate
            ? new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1)
            : new Date(new Date().getFullYear(), new Date().getMonth(), 1);

        const formatDisplay = (dateObj) => {
            const dd = String(dateObj.getDate()).padStart(2, '0');
            const mm = String(dateObj.getMonth() + 1).padStart(2, '0');
            const yyyy = dateObj.getFullYear();
            return `${dd}/${mm}/${yyyy}`;
        };

        const formatIso = (dateObj) => {
            const dd = String(dateObj.getDate()).padStart(2, '0');
            const mm = String(dateObj.getMonth() + 1).padStart(2, '0');
            const yyyy = dateObj.getFullYear();
            return `${yyyy}-${mm}-${dd}`;
        };

        const showSubView = (mode) => {
            const isMonth = mode === 'month';
            const isYear = mode === 'year';
            if (monthMenu) monthMenu.hidden = !isMonth;
            if (yearMenu) yearMenu.hidden = !isYear;
            if (gridWrap) gridWrap.hidden = isMonth || isYear;
            monthBtn.classList.toggle('is-active', isMonth);
            yearBtn.classList.toggle('is-active', isYear);
        };

        const renderMonthMenu = () => {
            if (!monthMenu) return;
            monthMenu.innerHTML = '';
            THAI_MONTHS.forEach((mName, idx) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `cf-cal__opt ${viewDate.getMonth() === idx ? 'is-selected' : ''}`;
                btn.textContent = mName;
                btn.addEventListener('click', () => {
                    viewDate = new Date(viewDate.getFullYear(), idx, 1);
                    showSubView('days');
                    renderCalendar();
                });
                monthMenu.appendChild(btn);
            });
        };

        const renderYearMenu = () => {
            if (!yearMenu) return;
            yearMenu.innerHTML = '';
            const currentYear = new Date().getFullYear();
            const startYear = Math.min(currentYear - 2, viewDate.getFullYear() - 2);
            const endYear = Math.max(currentYear + 8, viewDate.getFullYear() + 8);

            for (let y = startYear; y <= endYear; y += 1) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `cf-cal__opt ${viewDate.getFullYear() === y ? 'is-selected' : ''}`;
                btn.textContent = String(y + 543);
                btn.addEventListener('click', () => {
                    viewDate = new Date(y, viewDate.getMonth(), 1);
                    showSubView('days');
                    renderCalendar();
                });
                yearMenu.appendChild(btn);
            }

            const selectedOpt = yearMenu.querySelector('.is-selected');
            selectedOpt?.scrollIntoView({ block: 'center' });
        };

        const renderCalendar = () => {
            const year = viewDate.getFullYear();
            const month = viewDate.getMonth();
            monthBtn.textContent = THAI_MONTHS[month];
            yearBtn.textContent = String(year + 543);
            daysContainer.innerHTML = '';

            const firstWeekday = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();

            for (let i = 0; i < firstWeekday; i += 1) {
                const emptyBtn = document.createElement('button');
                emptyBtn.type = 'button';
                emptyBtn.className = 'cf-cal__day';
                emptyBtn.disabled = true;
                daysContainer.appendChild(emptyBtn);
            }

            for (let day = 1; day <= daysInMonth; day += 1) {
                const currentDayObj = new Date(year, month, day);
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'cf-cal__day';
                btn.textContent = String(day);

                if (
                    selectedDate &&
                    selectedDate.getFullYear() === year &&
                    selectedDate.getMonth() === month &&
                    selectedDate.getDate() === day
                ) {
                    btn.classList.add('is-selected');
                }

                btn.addEventListener('click', () => {
                    selectedDate = currentDayObj;
                    nativeInput.value = formatIso(currentDayObj);
                    labelEl.textContent = formatDisplay(currentDayObj);
                    nativeInput.dispatchEvent(new Event('change', { bubbles: true }));
                    popoverEl.hidden = true;
                });

                daysContainer.appendChild(btn);
            }
        };

        monthBtn.addEventListener('click', () => {
            const isAlreadyOpen = monthMenu && !monthMenu.hidden;
            if (isAlreadyOpen) {
                showSubView('days');
            } else {
                renderMonthMenu();
                showSubView('month');
            }
        });

        yearBtn.addEventListener('click', () => {
            const isAlreadyOpen = yearMenu && !yearMenu.hidden;
            if (isAlreadyOpen) {
                showSubView('days');
            } else {
                renderYearMenu();
                showSubView('year');
            }
        });

        prevBtn?.addEventListener('click', () => {
            viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() - 1, 1);
            showSubView('days');
            renderCalendar();
        });

        nextBtn?.addEventListener('click', () => {
            viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() + 1, 1);
            showSubView('days');
            renderCalendar();
        });

        todayBtn?.addEventListener('click', () => {
            const now = new Date();
            const todayObj = new Date(now.getFullYear(), now.getMonth(), now.getDate());
            selectedDate = todayObj;
            viewDate = new Date(todayObj.getFullYear(), todayObj.getMonth(), 1);
            nativeInput.value = formatIso(todayObj);
            labelEl.textContent = formatDisplay(todayObj);
            nativeInput.dispatchEvent(new Event('change', { bubbles: true }));
            showSubView('days');
            renderCalendar();
            popoverEl.hidden = true;
        });

        triggerBtn.addEventListener('click', () => {
            const willOpen = popoverEl.hidden;
            popoverEl.hidden = !willOpen;
            if (willOpen) {
                if (selectedDate) {
                    viewDate = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1);
                }
                showSubView('days');
                renderCalendar();
            }
        });

        document.addEventListener('click', (e) => {
            if (!picker.contains(e.target)) {
                popoverEl.hidden = true;
                showSubView('days');
            }
        });
    });

    const ITEM_HEIGHT = 36;

    document.querySelectorAll('[data-wheel-time-picker]').forEach((picker) => {
        const nativeInput = picker.querySelector('[data-wheel-time-input]');
        const triggerBtn = picker.querySelector('[data-wheel-time-trigger]');
        const labelEl = picker.querySelector('[data-wheel-time-label]');
        const popoverEl = picker.querySelector('[data-wheel-time-popover]');
        const hoursCol = picker.querySelector('[data-wheel-hours]');
        const minutesCol = picker.querySelector('[data-wheel-minutes]');
        if (!nativeInput || !triggerBtn || !labelEl || !popoverEl || !hoursCol || !minutesCol) return;

        const [initH, initM] = (nativeInput.value || '00:00').split(':');
        let selectedHour = initH || '00';
        let selectedMinute = initM || '00';

        const syncInput = () => {
            const value = `${selectedHour}:${selectedMinute}`;
            nativeInput.value = value;
            labelEl.textContent = value;
            nativeInput.dispatchEvent(new Event('change', { bubbles: true }));
        };

        const markActive = (col, selectedVal) => {
            col.querySelectorAll('[data-val]').forEach((el) => {
                el.classList.toggle('is-selected', el.dataset.val === selectedVal);
            });
        };

        const buildColumn = (col, maxCount, currentVal, onSelect) => {
            col.innerHTML = '';
            for (let i = 0; i < maxCount; i += 1) {
                const val = String(i).padStart(2, '0');
                const item = document.createElement('div');
                item.className = 'cf-wheel-time__item';
                item.dataset.val = val;
                item.textContent = val;
                item.addEventListener('click', () => {
                    col.scrollTo({ top: i * ITEM_HEIGHT, behavior: 'smooth' });
                    onSelect(val);
                });
                col.appendChild(item);
            }
            const startIndex = Math.max(0, Math.min(maxCount - 1, Number(currentVal || 0)));
            col.scrollTop = startIndex * ITEM_HEIGHT;
            markActive(col, String(startIndex).padStart(2, '0'));
        };

        const attachScrollSnap = (col, maxCount, onSelect) => {
            let scrollTimer = null;

            col.addEventListener('scroll', () => {
                clearTimeout(scrollTimer);
                scrollTimer = setTimeout(() => {
                    const idx = Math.max(0, Math.min(maxCount - 1, Math.round(col.scrollTop / ITEM_HEIGHT)));
                    const val = String(idx).padStart(2, '0');
                    col.scrollTo({ top: idx * ITEM_HEIGHT, behavior: 'smooth' });
                    onSelect(val);
                    markActive(col, val);
                }, 80);
            });
        };

        buildColumn(hoursCol, 24, selectedHour, (val) => {
            selectedHour = val;
            markActive(hoursCol, selectedHour);
            syncInput();
        });

        buildColumn(minutesCol, 60, selectedMinute, (val) => {
            selectedMinute = val;
            markActive(minutesCol, selectedMinute);
            syncInput();
        });

        attachScrollSnap(hoursCol, 24, (val) => {
            selectedHour = val;
            syncInput();
        });

        attachScrollSnap(minutesCol, 60, (val) => {
            selectedMinute = val;
            syncInput();
        });

        triggerBtn.addEventListener('click', () => {
            const willOpen = popoverEl.hidden;
            popoverEl.hidden = !willOpen;
            if (willOpen) {
                hoursCol.scrollTop = Number(selectedHour) * ITEM_HEIGHT;
                minutesCol.scrollTop = Number(selectedMinute) * ITEM_HEIGHT;
            }
        });

        document.addEventListener('click', (e) => {
            if (!picker.contains(e.target)) {
                popoverEl.hidden = true;
            }
        });
    });


    const formElement = rootElement.querySelector('#concertForm');
    const submitButton = rootElement.querySelector('[data-btn-submit]');
    const zonesJsonInput = rootElement.querySelector('[data-zones-json]');

    const dropzones = Array.from(rootElement.querySelectorAll('[data-dropzone]')).map((dropzoneElement) => {
        dropzoneElement.dataset.manualInit = '1';
        return { element: dropzoneElement, api: attachImageDropzone(dropzoneElement) };
    });

    const updateDropzoneCaption = (dropzoneEl) => {
        const areaEl = dropzoneEl.querySelector('.bo-dropzone__area');
        if (!areaEl) return;

        const previewImg =
            areaEl.querySelector('img:not([data-cf-ignore])') ||
            dropzoneEl.querySelector('img:not([data-cf-ignore])');
        const imgSrc = (previewImg?.getAttribute('src') || '').trim();
        const hasValidImgSrc = Boolean(
            previewImg &&
            imgSrc !== '' &&
            imgSrc !== '#' &&
            !imgSrc.endsWith('#') &&
            !imgSrc.endsWith('/create')
        );
        const hasPreview = hasValidImgSrc || dropzoneEl.dataset.hasPreview === '1';

        dropzoneEl.classList.toggle('has-preview', hasPreview);
        areaEl.classList.toggle('has-preview', hasPreview);

        const titleEl = areaEl.querySelector('.bo-dropzone__title');
        if (titleEl) {
            titleEl.textContent = hasPreview
                ? 'คลิกหรือลากไฟล์รูปภาพมาวางที่นี่เพื่อแทนที่'
                : 'คลิกหรือลากไฟล์รูปภาพมาวางที่นี่เพื่ออัปโหลด';
        }
    };

    dropzones.forEach(({ element: dropzoneEl }) => {
        const fileInput = dropzoneEl.querySelector('input[type="file"]');
        let updateFrame = null;

        const scheduleUpdate = () => {
            if (updateFrame !== null) {
                cancelAnimationFrame(updateFrame);
            }
            updateFrame = requestAnimationFrame(() => {
                updateFrame = null;
                updateDropzoneCaption(dropzoneEl);
            });
        };

        scheduleUpdate();
        fileInput?.addEventListener('change', scheduleUpdate);
        dropzoneEl.addEventListener('concert-dropzone-change', scheduleUpdate);
        dropzoneEl.addEventListener('click', (event) => {
            if (!event.target.closest('[data-dropzone-clear], [data-clear], .bo-dropzone__clear')) {
                scheduleUpdate();
            }
        });

        dropzoneEl.querySelector('[data-dropzone-clear]')?.addEventListener('click', scheduleUpdate);
    });

    const rteElement = rootElement.querySelector('[data-rich-text]');
    let rteApi = null;
    if (rteElement) {
        rteElement.dataset.manualInit = '1';
        rteApi = attachRichTextEditor(rteElement);
    }

    const matrixElement = rootElement.querySelector('[data-seat-matrix]');
    let currentMatrixRows = [];
    let currentUnavailableKeys = [];

    if (matrixElement) {
        matrixElement.dataset.manualInit = '1';
    }

    const matrixApi = initSeatMatrix(matrixElement, {
        onChange: ({ rows, unavailableKeys }) => {
            currentMatrixRows = rows;
            currentUnavailableKeys = unavailableKeys;
        },
    });

    let zones = [];
    let editingZoneIndex = null;
    let customRowConfig = {
        mode: 'PREFIX_AUTO_ALPHA',
        prefix: '',
        count: 3,
        lines: [],
    };

    const zoneListElement = rootElement.querySelector('[data-zone-list]');
    const zoneEmptyElement = rootElement.querySelector('[data-zone-empty]');
    const zoneCountElement = rootElement.querySelector('[data-zone-count]');
    const zonesErrorElement = rootElement.querySelector('[data-zones-error]');

    const zoneFormTitleElement = rootElement.querySelector('[data-zone-form-title]');
    const resetZoneButton = rootElement.querySelector('[data-btn-reset-zone]');
    const zoneNameInput = rootElement.querySelector('[data-zone-name]');
    const zoneTypeSelect = rootElement.querySelector('[data-zone-type]');
    const zonePriceInput = rootElement.querySelector('[data-zone-price]');
    const zoneColorInput = rootElement.querySelector('[data-zone-color]');
    const zoneColorHexElement = rootElement.querySelector('[data-zone-color-hex]');

    const seatedBuilderElement = rootElement.querySelector('[data-seated-builder]');
    const standingBuilderElement = rootElement.querySelector('[data-standing-builder]');
    const builderToolbarElement = rootElement.querySelector('.cf-builder-toolbar');
    const rowPatternSelect = rootElement.querySelector('[data-row-pattern]');
    const rowStartField = rootElement.querySelector('[data-row-start-field]');
    const totalRowsField = rootElement.querySelector('[data-total-rows-field]');
    const rowStartInput = rootElement.querySelector('[data-row-start]');
    const seatNumberStartInput = rootElement.querySelector('[data-seat-number-start]');
    const totalRowsInput = rootElement.querySelector('[data-total-rows]');
    const seatsPerRowInput = rootElement.querySelector('[data-seats-per-row]');
    const generateMatrixButton = rootElement.querySelector('[data-btn-generate-matrix]');

    const standingCapacityInput = rootElement.querySelector('[data-standing-capacity]');
    const standingCapacityPreviewElement = rootElement.querySelector('[data-standing-capacity-preview]');
    const zoneFormErrorElement = rootElement.querySelector('[data-zone-form-error]');
    const saveZoneButton = rootElement.querySelector('[data-btn-save-zone]');

    const customModalElement = rootElement.querySelector('[data-custom-row-modal]');
    const customModeRadios = Array.from(rootElement.querySelectorAll('[data-custom-mode]'));
    const customPrefixBox = rootElement.querySelector('[data-custom-prefix-box]');
    const customLinesBox = rootElement.querySelector('[data-custom-lines-box]');
    const customPrefixInput = rootElement.querySelector('[data-custom-prefix]');
    const customCountInput = rootElement.querySelector('[data-custom-count]');
    const customLinesTextarea = rootElement.querySelector('[data-custom-lines]');
    const customRowsErrorElement = rootElement.querySelector('[data-custom-rows-error]');
    const applyCustomRowsButton = rootElement.querySelector('[data-apply-custom-rows]');

    function getDuplicateRowMessage(duplicate) {
        return `ชื่อแถว "${duplicate.label}" ซ้ำกันที่แถว ${duplicate.firstIndex + 1} และ ${duplicate.duplicateIndex + 1}`;
    }

    function getZoneDuplicate(zoneItem) {
        if (zoneItem.zone_type === 'STANDING') {
            return null;
        }

        const rowLabels = (zoneItem.matrix_rows || []).map((rowItem) => rowItem.row);
        return findDuplicateSeatRowLabel(rowLabels);
    }

    function parseRowPattern() {
        const rawPattern = rowPatternSelect?.value || 'ALPHA_SEQUENCE:1';
        if (rawPattern.startsWith('ALPHA_SEQUENCE:')) {
            const width = Number(rawPattern.split(':')[1] || 1);
            return { patternType: 'ALPHA_SEQUENCE', width };
        }
        return { patternType: rawPattern, width: 1 };
    }

    function syncRowPatternUi() {
        const { patternType } = parseRowPattern();
        customSelectRefreshers.get(rowPatternSelect)?.();
        const isCustomRowPattern = patternType === 'CUSTOM_FULL' || patternType === 'PREFIX_AUTO_ALPHA';

        if (rowStartField) rowStartField.hidden = isCustomRowPattern;
        if (totalRowsField) totalRowsField.hidden = isCustomRowPattern;
        builderToolbarElement?.classList.toggle('is-custom-row-mode', isCustomRowPattern);
    }

    function syncZoneTypeUi() {
        const isStandingZone = zoneTypeSelect?.value === 'STANDING';
        customSelectRefreshers.get(zoneTypeSelect)?.();
        if (seatedBuilderElement) seatedBuilderElement.hidden = isStandingZone;
        if (standingBuilderElement) standingBuilderElement.hidden = !isStandingZone;
        syncStandingCapacityPreview();
        syncRowPatternUi();
    }

    function syncStandingCapacityPreview() {
        const capacity = Number(standingCapacityInput?.value);
        if (!standingCapacityPreviewElement) {
            return;
        }

        standingCapacityPreviewElement.textContent = capacity > 0
            ? `พื้นที่รองรับผู้ชม (ความจุ ${capacity.toLocaleString()} คน)`
            : 'พื้นที่รองรับผู้ชม (ระบุความจุสูงสุดด้านบน)';
    }

    function syncZonesJson() {
        if (zonesJsonInput) {
            zonesJsonInput.value = JSON.stringify(zones);
        }
        if (zoneCountElement) {
            zoneCountElement.textContent = `${zones.length} โซน`;
        }
        if (zones.length > 0 && zonesErrorElement) {
            zonesErrorElement.hidden = true;
        }
    }

    function calculateSeatedCapacity(rows, unavailableKeys) {
        const closedSet = new Set(unavailableKeys || []);
        let totalSeats = 0;
        let closedSeats = 0;
        rows.forEach((rowItem) => {
            rowItem.seats.forEach((seatItem) => {
                totalSeats += 1;
                if (closedSet.has(seatItem.key)) {
                    closedSeats += 1;
                }
            });
        });
        return Math.max(0, totalSeats - closedSeats);
    }

    function showZoneFormError(messageText) {
        if (zoneFormErrorElement) {
            zoneFormErrorElement.textContent = messageText;
            zoneFormErrorElement.hidden = false;
        }
    }

    function resetZoneForm() {
        editingZoneIndex = null;
        if (zoneFormTitleElement) zoneFormTitleElement.textContent = 'เพิ่มโซนใหม่';
        if (resetZoneButton) resetZoneButton.hidden = true;
        if (zoneNameInput) zoneNameInput.value = '';
        if (zoneTypeSelect) zoneTypeSelect.value = 'SEATED';
        if (zonePriceInput) zonePriceInput.value = '';
        if (zoneColorInput) zoneColorInput.value = DEFAULT_ZONE_COLOR;
        if (zoneColorHexElement) zoneColorHexElement.textContent = DEFAULT_ZONE_COLOR;
        if (rowPatternSelect) rowPatternSelect.value = 'ALPHA_SEQUENCE:1';
        if (rowStartInput) rowStartInput.value = DEFAULT_ROW_START;
        if (seatNumberStartInput) seatNumberStartInput.value = '1';
        if (totalRowsInput) totalRowsInput.value = String(DEFAULT_TOTAL_ROWS);
        if (seatsPerRowInput) seatsPerRowInput.value = String(DEFAULT_SEATS_PER_ROW);
        if (standingCapacityInput) standingCapacityInput.value = '';
        if (zoneFormErrorElement) {
            zoneFormErrorElement.textContent = '';
            zoneFormErrorElement.hidden = true;
        }
        currentMatrixRows = [];
        currentUnavailableKeys = [];
        matrixApi?.setMatrixFromJson([]);
        syncZoneTypeUi();
    }

    function loadZoneToForm(zoneIndex) {
        const targetZone = zones[zoneIndex];
        if (!targetZone) {
            return;
        }

        editingZoneIndex = zoneIndex;
        if (zoneFormTitleElement) zoneFormTitleElement.textContent = `แก้ไขโซน: ${targetZone.name}`;
        if (resetZoneButton) resetZoneButton.hidden = false;
        if (zoneNameInput) zoneNameInput.value = targetZone.name || '';
        if (zoneTypeSelect) zoneTypeSelect.value = targetZone.zone_type || 'SEATED';
        if (zonePriceInput) zonePriceInput.value = targetZone.price ?? 0;
        if (zoneColorInput) zoneColorInput.value = targetZone.color || DEFAULT_ZONE_COLOR;
        if (zoneColorHexElement) zoneColorHexElement.textContent = targetZone.color || DEFAULT_ZONE_COLOR;

        syncZoneTypeUi();

        if (targetZone.zone_type === 'STANDING') {
            if (standingCapacityInput) standingCapacityInput.value = targetZone.capacity || '';
            syncStandingCapacityPreview();
        } else {
            const patternValue = targetZone.pattern_type === 'ALPHA_SEQUENCE'
                ? `ALPHA_SEQUENCE:${targetZone.row_width || 1}`
                : (targetZone.pattern_type || 'ALPHA_SEQUENCE:1');

            if (rowPatternSelect) rowPatternSelect.value = patternValue;
            if (rowStartInput) rowStartInput.value = targetZone.row_alphabet_start || DEFAULT_ROW_START;
            if (seatNumberStartInput) seatNumberStartInput.value = targetZone.seat_number_start || 1;
            if (totalRowsInput) totalRowsInput.value = targetZone.total_rows || 1;
            if (seatsPerRowInput) seatsPerRowInput.value = targetZone.seats_per_row || 1;

            customRowConfig = {
                mode: targetZone.pattern_type === 'CUSTOM_FULL' ? 'CUSTOM_FULL' : 'PREFIX_AUTO_ALPHA',
                prefix: targetZone.prefix || '',
                count: targetZone.total_rows || 3,
                lines: targetZone.custom_items || [],
            };
            syncRowPatternUi();

            currentMatrixRows = JSON.parse(JSON.stringify(targetZone.matrix_rows || []));
            currentUnavailableKeys = [...(targetZone.unavailable_seats || [])];
            matrixApi?.setMatrixFromJson(currentMatrixRows);
        }
    }

    function buildZoneItemElement(zoneItem, zoneIndex) {
        const itemElement = document.createElement('div');
        itemElement.className = 'cf-zone-item';
        itemElement.dataset.zoneItem = String(zoneIndex);

        const infoContainer = document.createElement('div');
        infoContainer.className = 'cf-zone-item__info';

        const colorSwatch = document.createElement('span');
        colorSwatch.className = 'cf-zone-swatch';
        colorSwatch.style.backgroundColor = zoneItem.color || DEFAULT_ZONE_COLOR;

        const textContainer = document.createElement('div');
        textContainer.className = 'cf-zone-item__text';
        const zoneTitle = document.createElement('strong');
        zoneTitle.textContent = zoneItem.name;

        const zoneTypeText = zoneItem.zone_type === 'STANDING' ? 'โซนยืน' : 'โซนนั่ง';
        const zoneCapacityText = zoneItem.zone_type === 'STANDING'
            ? `ความจุ ${zoneItem.capacity} คน`
            : `ที่นั่งเปิดขาย ${zoneItem.capacity} ที่`;

        const zoneMeta = document.createElement('span');
        zoneMeta.className = 'cf-zone-meta';
        zoneMeta.textContent = `${zoneTypeText} • ${Number(zoneItem.price).toLocaleString()} บาท • ${zoneCapacityText}`;

        textContainer.appendChild(zoneTitle);
        textContainer.appendChild(zoneMeta);
        infoContainer.appendChild(colorSwatch);
        infoContainer.appendChild(textContainer);

        const actionsContainer = document.createElement('div');
        actionsContainer.className = 'cf-zone-item__actions';

        const cloneButton = document.createElement('button');
        cloneButton.type = 'button';
        cloneButton.className = 'bo-btn bo-btn--primary cf-zone-action cf-zone-action--copy';
        cloneButton.textContent = 'คัดลอกโซน';
        cloneButton.addEventListener('click', () => {
            const duplicatedZone = {
                ...zoneItem,
                name: `${zoneItem.name} (สำเนา)`,
                unavailable_seats: [...(zoneItem.unavailable_seats || [])],
                matrix_rows: JSON.parse(JSON.stringify(zoneItem.matrix_rows || [])),
                custom_items: [...(zoneItem.custom_items || [])],
            };
            zones.push(duplicatedZone);
            renderZoneList();
        });

        const editButton = document.createElement('button');
        editButton.type = 'button';
        editButton.className = 'bo-btn bo-btn--secondary cf-zone-action cf-zone-action--edit';
        editButton.textContent = 'แก้ไข';
        editButton.addEventListener('click', () => loadZoneToForm(zoneIndex));

        const deleteButton = document.createElement('button');
        deleteButton.type = 'button';
        deleteButton.className = 'bo-btn bo-btn--danger cf-zone-action cf-zone-action--delete';
        deleteButton.textContent = 'ลบ';
        deleteButton.addEventListener('click', () => {
            zones.splice(zoneIndex, 1);
            if (editingZoneIndex === zoneIndex) {
                resetZoneForm();
            } else if (editingZoneIndex !== null && editingZoneIndex > zoneIndex) {
                editingZoneIndex -= 1;
            }
            renderZoneList();
        });

        actionsContainer.appendChild(cloneButton);
        actionsContainer.appendChild(editButton);
        actionsContainer.appendChild(deleteButton);

        itemElement.appendChild(infoContainer);
        itemElement.appendChild(actionsContainer);
        return itemElement;
    }

    function renderZoneList() {
        if (!zoneListElement) {
            return;
        }

        zoneListElement.querySelectorAll('[data-zone-item]').forEach((element) => element.remove());

        if (!zones.length) {
            if (zoneEmptyElement) zoneEmptyElement.hidden = false;
            syncZonesJson();
            return;
        }

        if (zoneEmptyElement) zoneEmptyElement.hidden = true;

        zones.forEach((zoneItem, zoneIndex) => {
            zoneListElement.appendChild(buildZoneItemElement(zoneItem, zoneIndex));
        });

        syncZonesJson();
    }

    zoneColorInput?.addEventListener('input', () => {
        if (zoneColorHexElement) {
            zoneColorHexElement.textContent = zoneColorInput.value.toUpperCase();
        }
    });

    zoneTypeSelect?.addEventListener('change', syncZoneTypeUi);
    standingCapacityInput?.addEventListener('input', syncStandingCapacityPreview);
    rowPatternSelect?.addEventListener('change', syncRowPatternUi);
    rowPatternSelect?.addEventListener('custom-select-action', (event) => {
        if (event.detail?.action === 'custom-rows') {
            openCustomRowsModal();
        }
    });
    resetZoneButton?.addEventListener('click', resetZoneForm);

    generateMatrixButton?.addEventListener('click', () => {
        const { patternType, width } = parseRowPattern();
        const isCustomFull = patternType === 'CUSTOM_FULL';
        const isPrefixAuto = patternType === 'PREFIX_AUTO_ALPHA';

        const totalRows = isCustomFull
            ? customRowConfig.lines.length
            : (isPrefixAuto ? Number(customRowConfig.count || 1) : Number(totalRowsInput?.value || 1));
        const seatsPerRow = Number(seatsPerRowInput?.value || 1);

        if (!Number.isInteger(totalRows) || totalRows < 1 || totalRows > MAX_TOTAL_ROWS) {
            showZoneFormError(`จำนวนแถวต้องอยู่ระหว่าง 1 ถึง ${MAX_TOTAL_ROWS} แถว`);
            totalRowsInput?.focus();
            return;
        }
        if (!Number.isInteger(seatsPerRow) || seatsPerRow < 1 || seatsPerRow > MAX_SEATS_PER_ROW) {
            showZoneFormError(`ที่นั่งต่อแถวต้องอยู่ระหว่าง 1 ถึง ${MAX_SEATS_PER_ROW} ที่นั่ง`);
            seatsPerRowInput?.focus();
            return;
        }

        matrixApi?.setMatrixFromConfig({
            patternType,
            width,
            rowStart: rowStartInput?.value || DEFAULT_ROW_START,
            seatNumberStart: Number(seatNumberStartInput?.value || 1),
            totalRows,
            seatsPerRow,
            prefix: customRowConfig.prefix,
            customItems: customRowConfig.lines,
            unavailableKeys: currentUnavailableKeys,
        });
    });

    function syncCustomModalBoxes(selectedMode) {
        customPrefixBox?.closest('.cf-custom-mode-option')
            ?.classList.toggle('is-active', selectedMode === 'PREFIX_AUTO_ALPHA');
        customLinesBox?.closest('.cf-custom-mode-option')
            ?.classList.toggle('is-active', selectedMode === 'CUSTOM_FULL');
    }

    function openCustomRowsModal() {
        if (!customModalElement) {
            return;
        }
        customModeRadios.forEach((radioElement) => {
            radioElement.checked = false;
        });
        if (customPrefixInput) customPrefixInput.value = customRowConfig.prefix;
        if (customCountInput) customCountInput.value = String(customRowConfig.count);
        if (customLinesTextarea) customLinesTextarea.value = customRowConfig.lines.join('\n');
        if (customRowsErrorElement) {
            customRowsErrorElement.textContent = '';
            customRowsErrorElement.hidden = true;
        }
        syncCustomModalBoxes(null);
        customModalElement.hidden = false;
    }

    const closeCustomRowsModal = () => {
        if (customModalElement) customModalElement.hidden = true;
        rootElement.querySelector('#row_pattern_toggle')?.focus();
    };

    customModeRadios.forEach((radioElement) => {
        radioElement.addEventListener('change', () => syncCustomModalBoxes(radioElement.value));
    });

    customModalElement?.querySelectorAll('[data-close-custom-row]').forEach((closeElement) => {
        closeElement.addEventListener('click', closeCustomRowsModal);
    });

    customLinesTextarea?.addEventListener('input', () => {
        if (customRowsErrorElement) {
            customRowsErrorElement.textContent = '';
            customRowsErrorElement.hidden = true;
        }
    });

    applyCustomRowsButton?.addEventListener('click', () => {
        const selectedMode = customModeRadios.find((radioElement) => radioElement.checked)?.value || 'PREFIX_AUTO_ALPHA';
        const nextConfig = {
            mode: selectedMode,
            prefix: (customPrefixInput?.value || '').trim(),
            count: Math.max(1, Number(customCountInput?.value || 1)),
            lines: (customLinesTextarea?.value || '')
                .split('\n')
                .map((lineText) => lineText.trim())
                .filter(Boolean),
        };
        const labels = selectedMode === 'CUSTOM_FULL'
            ? generateSeatRowLabels({ patternType: selectedMode, customItems: nextConfig.lines })
            : generateSeatRowLabels({
                patternType: selectedMode,
                prefix: nextConfig.prefix,
                totalRows: nextConfig.count,
            });
        const duplicate = findDuplicateSeatRowLabel(labels);
        if (duplicate) {
            if (customRowsErrorElement) {
                customRowsErrorElement.textContent = getDuplicateRowMessage(duplicate);
                customRowsErrorElement.hidden = false;
            }
            return;
        }

        customRowConfig = nextConfig;

        if (rowPatternSelect) {
            rowPatternSelect.value = selectedMode;
        }
        syncRowPatternUi();
        closeCustomRowsModal();
    });

    saveZoneButton?.addEventListener('click', () => {
        const zoneName = (zoneNameInput?.value || '').trim();
        const zoneType = zoneTypeSelect?.value || 'SEATED';
        const zonePrice = Number(zonePriceInput?.value);
        const zoneColor = zoneColorInput?.value || DEFAULT_ZONE_COLOR;

        if (!zoneName) {
            showZoneFormError('กรุณากรอกชื่อโซน');
            return;
        }
        if (Number.isNaN(zonePrice) || zonePrice < 0) {
            showZoneFormError('กรุณากรอกราคาตั๋วให้ถูกต้อง');
            return;
        }

        let zonePayload = {
            name: zoneName,
            zone_type: zoneType,
            price: zonePrice,
            color: zoneColor,
            capacity: 0,
            total_rows: null,
            seats_per_row: null,
            seat_number_start: null,
            row_alphabet_start: null,
            pattern_type: null,
            row_width: null,
            prefix: null,
            custom_items: [],
            unavailable_seats: [],
            matrix_rows: [],
        };

        if (zoneType === 'STANDING') {
            const standingCapacity = Number(standingCapacityInput?.value);
            if (!standingCapacity || standingCapacity < 1) {
                showZoneFormError('กรุณากรอกจำนวนความจุสูงสุดของโซนยืน (อย่างน้อย 1 คน)');
                standingCapacityInput?.focus();
                return;
            }
            if (!Number.isInteger(standingCapacity) || standingCapacity > MAX_STANDING_CAPACITY) {
                showZoneFormError(`ความจุโซนยืนต้องไม่เกิน ${MAX_STANDING_CAPACITY.toLocaleString()} คน`);
                standingCapacityInput?.focus();
                return;
            }
            zonePayload.capacity = standingCapacity;
        } else {
            if (!currentMatrixRows.length) {
                showZoneFormError('กรุณากด "สร้างผัง" ก่อนเพิ่มโซนนั่ง');
                return;
            }
            if (currentMatrixRows.length > MAX_TOTAL_ROWS) {
                showZoneFormError(`จำนวนแถวต้องไม่เกิน ${MAX_TOTAL_ROWS} แถว`);
                return;
            }
            const seatsPerRow = currentMatrixRows[0]?.seats?.length || 0;
            if (!seatsPerRow || seatsPerRow > MAX_SEATS_PER_ROW) {
                showZoneFormError(`ที่นั่งต่อแถวต้องอยู่ระหว่าง 1 ถึง ${MAX_SEATS_PER_ROW} ที่นั่ง`);
                seatsPerRowInput?.focus();
                return;
            }
            const duplicate = findDuplicateSeatRowLabel(currentMatrixRows.map((rowItem) => rowItem.row));
            if (duplicate) {
                showZoneFormError(getDuplicateRowMessage(duplicate));
                return;
            }
            const { patternType, width } = parseRowPattern();
            const seatedCapacity = calculateSeatedCapacity(currentMatrixRows, currentUnavailableKeys);
            if (seatedCapacity < 1) {
                showZoneFormError('ต้องมีที่นั่งที่เปิดให้บริการอย่างน้อย 1 ที่นั่ง');
                return;
            }

            zonePayload = {
                ...zonePayload,
                capacity: seatedCapacity,
                total_rows: currentMatrixRows.length,
                seats_per_row: Number(seatsPerRowInput?.value || 1),
                seat_number_start: Number(seatNumberStartInput?.value || 1),
                row_alphabet_start: (rowStartInput?.value || DEFAULT_ROW_START).trim().toUpperCase(),
                pattern_type: patternType,
                row_width: width,
                prefix: patternType === 'PREFIX_AUTO_ALPHA' ? customRowConfig.prefix : null,
                custom_items: patternType === 'CUSTOM_FULL' ? [...customRowConfig.lines] : [],
                unavailable_seats: [...currentUnavailableKeys],
                matrix_rows: JSON.parse(JSON.stringify(currentMatrixRows)),
            };
        }

        if (editingZoneIndex !== null && zones[editingZoneIndex]) {
            zones[editingZoneIndex] = zonePayload;
        } else {
            zones.push(zonePayload);
        }

        renderZoneList();
        resetZoneForm();
    });

    const saleModeRadios = Array.from(rootElement.querySelectorAll('[data-sale-mode-radio]'));
    const scheduleStartBox = rootElement.querySelector('[data-schedule-start-box]');

    function syncSaleModeUi() {
        const selectedMode = saleModeRadios.find((radioElement) => radioElement.checked)?.value || 'unpublished';
        if (scheduleStartBox) {
            scheduleStartBox.hidden = selectedMode !== 'scheduled';
        }
    }

    saleModeRadios.forEach((radioElement) => radioElement.addEventListener('change', syncSaleModeUi));
    syncSaleModeUi();

    if (zonesJsonInput?.value) {
        try {
            const parsedZones = JSON.parse(zonesJsonInput.value);
            if (Array.isArray(parsedZones) && parsedZones.length > 0) {
                zones = parsedZones;
                renderZoneList();
            }
        } catch {
            zones = [];
            if (zonesErrorElement) {
                zonesErrorElement.textContent = 'ไม่สามารถโหลดข้อมูลโซนจากฟอร์มได้';
                zonesErrorElement.hidden = false;
            }
        }
    }

    async function validateStep(stepNumber) {
        if (stepNumber === 1) {
            const nameValue = rootElement.querySelector('[name="name"]')?.value.trim();
            const artistValue = rootElement.querySelector('[name="artist"]')?.value.trim();
            const dateValue = rootElement.querySelector('[name="event_date"]')?.value;
            const timeValue = rootElement.querySelector('[name="event_time"]')?.value;
            const venueValue = rootElement.querySelector('[name="venue"]')?.value.trim();
            const descriptionValue = rteApi
                ? rteApi.getHtml().trim()
                : (rootElement.querySelector('[name="description"]')?.value.trim() || '');
            const descriptionErrorElement = rootElement.querySelector('[data-description-error]');
            if (descriptionErrorElement) {
                descriptionErrorElement.hidden = Boolean(descriptionValue);
            }

            const phoneValue = rootElement.querySelector('[name="phone"]')?.value.trim();
            const lineValue = rootElement.querySelector('[name="line"]')?.value.trim();
            const facebookValue = rootElement.querySelector('[name="facebook"]')?.value.trim();
            const emailValue = rootElement.querySelector('[name="email"]')?.value.trim();
            const contactErrorElement = rootElement.querySelector('[data-contact-error]');

            const hasContactChannel = Boolean(phoneValue || lineValue || facebookValue || emailValue);
            if (contactErrorElement) {
                contactErrorElement.hidden = hasContactChannel;
            }

            if (!descriptionValue && descriptionErrorElement) {
                descriptionErrorElement.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
            if (!nameValue || !artistValue || !dateValue || !timeValue || !venueValue || !descriptionValue || !hasContactChannel) {
                formElement?.reportValidity();
                return false;
            }

            for (const dropzoneItem of dropzones) {
                if (dropzoneItem.element.closest('[data-step-panel="1"]')) {
                    const isFileValid = await dropzoneItem.api.validate();
                    if (!isFileValid) {
                        return false;
                    }
                }
            }
            return true;
        }

        if (stepNumber === 2) {
            for (const dropzoneItem of dropzones) {
                if (dropzoneItem.element.closest('[data-step-panel="2"]')) {
                    const isFileValid = await dropzoneItem.api.validate();
                    if (!isFileValid) {
                        return false;
                    }
                }
            }
            if (zones.length < 1) {
                if (zonesErrorElement) {
                    zonesErrorElement.textContent = 'กรุณาเพิ่มโซนอย่างน้อย 1 โซนก่อนไปขั้นตอนถัดไป';
                    zonesErrorElement.hidden = false;
                }
                return false;
            }
            const duplicateZoneIndex = zones.findIndex((zoneItem) => getZoneDuplicate(zoneItem));
            if (duplicateZoneIndex !== -1) {
                const duplicate = getZoneDuplicate(zones[duplicateZoneIndex]);
                if (zonesErrorElement) {
                    zonesErrorElement.textContent = `โซน "${zones[duplicateZoneIndex].name}" มี${getDuplicateRowMessage(duplicate)}`;
                    zonesErrorElement.hidden = false;
                }
                return false;
            }
            return true;
        }

        return true;
    }

    const pageTitleElement = rootElement.querySelector('[data-concert-form-title]');

    function syncPageTitle(stepNumber) {
        const activeStepLabel = rootElement.querySelector(
            `[data-stepper-item][data-step="${stepNumber}"] .bo-stepper__label`
        );
        if (pageTitleElement && activeStepLabel) {
            pageTitleElement.textContent = activeStepLabel.textContent.trim();
        }
    }

    const stepperApi = initStepper(rootElement, {
        validateStep,
        onStepChange: syncPageTitle,
    });
    syncPageTitle(stepperApi?.getCurrentStep() || 1);

    let isValidatedSubmit = false;

    formElement?.addEventListener('submit', async (event) => {
        // The shared confirmation dialog marks the form after the organizer confirms.
        if (formElement.dataset.confirmationAccepted === '1') {
            delete formElement.dataset.confirmationAccepted;
            return;
        }

        // Let the validated resubmission bubble to the shared confirmation dialog.
        if (isValidatedSubmit) {
            isValidatedSubmit = false;
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        rteApi?.sync();
        syncZonesJson();

        const isStepOneValid = await validateStep(1);
        if (!isStepOneValid) {
            stepperApi?.goToStep(1, true);
            return;
        }

        const isStepTwoValid = await validateStep(2);
        if (!isStepTwoValid) {
            stepperApi?.goToStep(2, true);
            return;
        }

        if (typeof formElement.requestSubmit === 'function') {
            isValidatedSubmit = true;
            formElement.requestSubmit(submitButton || undefined);
        } else {
            formElement.submit();
        }
    }, { capture: true });

    syncZoneTypeUi();
});

document.querySelectorAll('[data-time-hour]').forEach((hourSelect) => {
    const fieldName = hourSelect.dataset.timeHour;
    const minuteSelect = document.querySelector(`[data-time-minute="${fieldName}"]`);
    const targetInput = document.querySelector(`input[name="${fieldName}"]`);
    if (!minuteSelect || !targetInput) return;

    const syncTimeValue = () => {
        if (hourSelect.value && minuteSelect.value) {
            targetInput.value = `${hourSelect.value}:${minuteSelect.value}`;
        } else {
            targetInput.value = '';
        }
        targetInput.dispatchEvent(new Event('change', { bubbles: true }));
    };

    hourSelect.addEventListener('change', syncTimeValue);
    minuteSelect.addEventListener('change', syncTimeValue);
});

document.querySelectorAll('[data-time24-picker]').forEach((picker) => {
    const nativeInput = picker.querySelector('[data-time24-input]');
    const triggerBtn = picker.querySelector('[data-time24-trigger]');
    const labelEl = picker.querySelector('[data-time24-label]');
    const popoverEl = picker.querySelector('[data-time24-popover]');
    const hoursCol = picker.querySelector('[data-time24-hours]');
    const minutesCol = picker.querySelector('[data-time24-minutes]');
    if (!nativeInput || !triggerBtn || !labelEl || !popoverEl || !hoursCol || !minutesCol) return;

    let [selectedHour, selectedMinute] = (nativeInput.value || '').split(':');

    const renderOptions = () => {
        hoursCol.innerHTML = '';
        minutesCol.innerHTML = '';

        for (let h = 0; h < 24; h += 1) {
            const hh = String(h).padStart(2, '0');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `cf-time24__opt ${selectedHour === hh ? 'is-selected' : ''}`;
            btn.textContent = hh;
            btn.addEventListener('click', () => {
                selectedHour = hh;
                selectedMinute = selectedMinute || '00';
                applyTime();
                renderOptions();
            });
            hoursCol.appendChild(btn);
        }

        for (let m = 0; m < 60; m += 1) {
            const mm = String(m).padStart(2, '0');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `cf-time24__opt ${selectedMinute === mm ? 'is-selected' : ''}`;
            btn.textContent = mm;
            btn.addEventListener('click', () => {
                selectedHour = selectedHour || '00';
                selectedMinute = mm;
                applyTime();
                popoverEl.hidden = true;
            });
            minutesCol.appendChild(btn);
        }
    };

    const applyTime = () => {
        if (selectedHour && selectedMinute) {
            const formatted = `${selectedHour}:${selectedMinute}`;
            nativeInput.value = formatted;
            labelEl.textContent = formatted;
            nativeInput.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };

    triggerBtn.addEventListener('click', () => {
        renderOptions();
        popoverEl.hidden = !popoverEl.hidden;
    });

    document.addEventListener('click', (e) => {
        if (!picker.contains(e.target)) {
            popoverEl.hidden = true;
        }
    });
});
