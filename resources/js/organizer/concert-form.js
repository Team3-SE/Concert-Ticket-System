/**
 * concert-form.js
 * จัดการสถานะและปฏิสัมพันธ์ของหน้าสร้าง/แก้ไขคอนเสิร์ต 3 ขั้นตอน
 * Author: 67160298 พิชัย ทองพงษ์พันธ์
 * Created: 04/12/2569
 * Updated: 05/12/2569 67160298 พิชัย ทองพงษ์พันธ์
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

document.addEventListener('DOMContentLoaded', () => {
    const rootElement = document.querySelector('[data-concert-form]');
    if (!rootElement) {
        return;
    }

    const formElement = rootElement.querySelector('#concertForm');
    const submitButton = rootElement.querySelector('[data-btn-submit]');
    const zonesJsonInput = rootElement.querySelector('[data-zones-json]');

    const dropzones = Array.from(rootElement.querySelectorAll('[data-dropzone]')).map((dropzoneElement) => {
        dropzoneElement.dataset.manualInit = '1';
        return { element: dropzoneElement, api: attachImageDropzone(dropzoneElement) };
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
    const rowPatternSelect = rootElement.querySelector('[data-row-pattern]');
    const rowStartField = rootElement.querySelector('[data-row-start-field]');
    const totalRowsField = rootElement.querySelector('[data-total-rows-field]');
    const rowStartInput = rootElement.querySelector('[data-row-start]');
    const seatNumberStartInput = rootElement.querySelector('[data-seat-number-start]');
    const totalRowsInput = rootElement.querySelector('[data-total-rows]');
    const seatsPerRowInput = rootElement.querySelector('[data-seats-per-row]');
    const generateMatrixButton = rootElement.querySelector('[data-btn-generate-matrix]');

    const customRowSummaryElement = rootElement.querySelector('[data-custom-row-summary]');
    const customRowPreviewElement = rootElement.querySelector('[data-custom-row-preview]');
    const openCustomRowsButton = rootElement.querySelector('[data-btn-open-custom-rows]');

    const standingCapacityInput = rootElement.querySelector('[data-standing-capacity]');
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
        const isCustomFull = patternType === 'CUSTOM_FULL';
        const isPrefixAuto = patternType === 'PREFIX_AUTO_ALPHA';

        if (rowStartField) rowStartField.hidden = isCustomFull || isPrefixAuto;
        if (totalRowsField) totalRowsField.hidden = isCustomFull || isPrefixAuto;
        if (customRowSummaryElement) customRowSummaryElement.hidden = !isCustomFull && !isPrefixAuto;

        if (customRowPreviewElement) {
            if (isPrefixAuto) {
                const labels = generateSeatRowLabels({
                    patternType: 'PREFIX_AUTO_ALPHA',
                    prefix: customRowConfig.prefix,
                    totalRows: customRowConfig.count,
                });
                customRowPreviewElement.textContent = labels.length
                    ? `แถวที่สร้าง: ${labels.join(', ')}`
                    : 'ยังไม่ได้กำหนดคำนำหน้า';
            } else if (isCustomFull) {
                const labels = generateSeatRowLabels({
                    patternType: 'CUSTOM_FULL',
                    customItems: customRowConfig.lines,
                });
                const duplicate = findDuplicateSeatRowLabel(labels);
                customRowPreviewElement.textContent = duplicate
                    ? getDuplicateRowMessage(duplicate)
                    : (labels.length ? `แถวที่สร้าง: ${labels.join(', ')}` : 'ยังไม่ได้กรอกรายชื่อแถว');
            }
        }
    }

    function syncZoneTypeUi() {
        const isStandingZone = zoneTypeSelect?.value === 'STANDING';
        if (seatedBuilderElement) seatedBuilderElement.hidden = isStandingZone;
        if (standingBuilderElement) standingBuilderElement.hidden = !isStandingZone;
        syncRowPatternUi();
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
        cloneButton.className = 'bo-btn bo-btn--ghost';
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
        editButton.className = 'bo-btn bo-btn--secondary';
        editButton.textContent = 'แก้ไข';
        editButton.addEventListener('click', () => loadZoneToForm(zoneIndex));

        const deleteButton = document.createElement('button');
        deleteButton.type = 'button';
        deleteButton.className = 'bo-btn bo-btn--danger';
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
    rowPatternSelect?.addEventListener('change', syncRowPatternUi);
    resetZoneButton?.addEventListener('click', resetZoneForm);

    generateMatrixButton?.addEventListener('click', () => {
        const { patternType, width } = parseRowPattern();
        const isCustomFull = patternType === 'CUSTOM_FULL';
        const isPrefixAuto = patternType === 'PREFIX_AUTO_ALPHA';

        const totalRows = isCustomFull
            ? customRowConfig.lines.length
            : (isPrefixAuto ? Number(customRowConfig.count || 1) : Number(totalRowsInput?.value || 1));

        matrixApi?.setMatrixFromConfig({
            patternType,
            width,
            rowStart: rowStartInput?.value || DEFAULT_ROW_START,
            seatNumberStart: Number(seatNumberStartInput?.value || 1),
            totalRows,
            seatsPerRow: Number(seatsPerRowInput?.value || 1),
            prefix: customRowConfig.prefix,
            customItems: customRowConfig.lines,
            unavailableKeys: currentUnavailableKeys,
        });
    });

    function syncCustomModalBoxes(selectedMode) {
        if (customPrefixBox) customPrefixBox.hidden = selectedMode !== 'PREFIX_AUTO_ALPHA';
        if (customLinesBox) customLinesBox.hidden = selectedMode !== 'CUSTOM_FULL';
    }

    openCustomRowsButton?.addEventListener('click', () => {
        if (!customModalElement) {
            return;
        }
        const { patternType } = parseRowPattern();
        const activeMode = patternType === 'CUSTOM_FULL' ? 'CUSTOM_FULL' : 'PREFIX_AUTO_ALPHA';
        customModeRadios.forEach((radioElement) => {
            radioElement.checked = radioElement.value === activeMode;
        });
        if (customPrefixInput) customPrefixInput.value = customRowConfig.prefix;
        if (customCountInput) customCountInput.value = String(customRowConfig.count);
        if (customLinesTextarea) customLinesTextarea.value = customRowConfig.lines.join('\n');
        if (customRowsErrorElement) {
            customRowsErrorElement.textContent = '';
            customRowsErrorElement.hidden = true;
        }
        syncCustomModalBoxes(activeMode);
        customModalElement.hidden = false;
    });

    customModeRadios.forEach((radioElement) => {
        radioElement.addEventListener('change', () => syncCustomModalBoxes(radioElement.value));
    });

    customModalElement?.querySelectorAll('[data-close-custom-row]').forEach((closeElement) => {
        closeElement.addEventListener('click', () => {
            customModalElement.hidden = true;
        });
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
        customModalElement.hidden = true;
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
                return;
            }
            zonePayload.capacity = standingCapacity;
        } else {
            if (!currentMatrixRows.length) {
                showZoneFormError('กรุณากด "สร้างผัง" ก่อนเพิ่มโซนนั่ง');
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

            const phoneValue = rootElement.querySelector('[name="phone"]')?.value.trim();
            const lineValue = rootElement.querySelector('[name="line"]')?.value.trim();
            const facebookValue = rootElement.querySelector('[name="facebook"]')?.value.trim();
            const emailValue = rootElement.querySelector('[name="email"]')?.value.trim();
            const contactErrorElement = rootElement.querySelector('[data-contact-error]');

            const hasContactChannel = Boolean(phoneValue || lineValue || facebookValue || emailValue);
            if (contactErrorElement) {
                contactErrorElement.hidden = hasContactChannel;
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

    const stepperApi = initStepper(rootElement, { validateStep });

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
