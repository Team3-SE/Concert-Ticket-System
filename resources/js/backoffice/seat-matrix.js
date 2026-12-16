/**
 * seat-matrix.js
 * วาดผังที่นั่ง STAGE ชื่อแถว เลขที่นั่ง และสลับสถานะว่าง/ไม่เปิดให้บริการ
 * Author: 67160298 พิชัย ทองพงษ์พันธ์
 * Created: 04/12/2569
 * Updated: 16/12/2569 67160298 พิชัย ทองพงษ์พันธ์
 */
import { generateSeatRowLabels } from './seat-row-labels.js';

export function buildMatrixDataFromConfig(config = {}) {
    const rowLabels = generateSeatRowLabels({
        patternType: config.patternType || 'ALPHA_SEQUENCE',
        width: config.width || 1,
        rowStart: config.rowStart || 'A',
        totalRows: config.totalRows || 1,
        prefix: config.prefix || '',
        customItems: config.customItems || [],
    });

    const seatStart = Math.max(1, Number(config.seatNumberStart) || 1);
    const seatsPerRow = Math.max(1, Number(config.seatsPerRow) || 1);
    const unavailableSet = new Set(Array.isArray(config.unavailableKeys) ? config.unavailableKeys : []);

    return rowLabels.map((rowLabel) => {
        const seats = [];
        for (let seatOffset = 0; seatOffset < seatsPerRow; seatOffset += 1) {
            const seatNumber = seatStart + seatOffset;
            const seatKey = `${rowLabel}-${seatNumber}`;
            seats.push({
                key: seatKey,
                row: rowLabel,
                number: seatNumber,
                status: unavailableSet.has(seatKey) ? 'UNAVAILABLE' : 'AVAILABLE',
            });
        }
        return { row: rowLabel, seats };
    });
}

export function initSeatMatrix(containerElement, options = {}) {
    if (!containerElement) {
        return null;
    }

    const gridElement = containerElement.querySelector('[data-seat-grid]');
    if (!gridElement) {
        return null;
    }

    let rowsData = [];

    function getUnavailableKeys() {
        const closedKeys = [];
        rowsData.forEach((rowItem) => {
            rowItem.seats.forEach((seatItem) => {
                if (seatItem.status === 'UNAVAILABLE') {
                    closedKeys.push(seatItem.key);
                }
            });
        });
        return closedKeys;
    }

    function getSummaryCounts() {
        let totalSeats = 0;
        let availableSeats = 0;
        let unavailableSeats = 0;

        rowsData.forEach((rowItem) => {
            rowItem.seats.forEach((seatItem) => {
                totalSeats += 1;
                if (seatItem.status === 'UNAVAILABLE') {
                    unavailableSeats += 1;
                } else {
                    availableSeats += 1;
                }
            });
        });

        return {
            total: totalSeats,
            available: availableSeats,
            unavailable: unavailableSeats,
        };
    }

    function renderEmptyMessage(messageText) {
        gridElement.textContent = '';
        const emptyParagraph = document.createElement('p');
        emptyParagraph.className = 'bo-help';
        emptyParagraph.textContent = messageText;
        gridElement.appendChild(emptyParagraph);
    }

    function renderMatrix() {
    gridElement.textContent = '';

    if (!rowsData.length) {
        renderEmptyMessage('ยังไม่มีผังที่นั่ง');
        return;
    }

    const longestRowLabelLength = rowsData.reduce((longestLength, rowItem) => {
        return Math.max(longestLength, String(rowItem.row || '').length);
    }, 1);
    const rowLabelWidth = Math.min(72, Math.max(24, longestRowLabelLength * 8 + 16));
    gridElement.style.setProperty('--row-label-width', `${rowLabelWidth}px`);

    const fragment = document.createDocumentFragment();
    const firstRowSeats = rowsData[0]?.seats || [];

    if (firstRowSeats.length > 0) {
        const headerRow = document.createElement('div');
        headerRow.className = 'bo-seat-matrix__col-headers';

        const leftSpacer = document.createElement('span');
        leftSpacer.className = 'bo-seat-row__label';
        headerRow.appendChild(leftSpacer);

        const numbersWrapper = document.createElement('div');
        numbersWrapper.className = 'bo-seat-row__seats';

        firstRowSeats.forEach((seatItem) => {
            const numCell = document.createElement('span');
            numCell.className = 'bo-seat-col-num';
            numCell.textContent = String(seatItem.number);
            numbersWrapper.appendChild(numCell);
        });

        headerRow.appendChild(numbersWrapper);

        const rightSpacer = document.createElement('span');
        rightSpacer.className = 'bo-seat-row__label bo-seat-row__label--right';
        headerRow.appendChild(rightSpacer);

        fragment.appendChild(headerRow);
    }

    rowsData.forEach((rowItem) => {
        const rowElement = document.createElement('div');
        rowElement.className = 'bo-seat-row';

        const labelElement = document.createElement('div');
        labelElement.className = 'bo-seat-row__label';
        labelElement.textContent = rowItem.row;
        rowElement.appendChild(labelElement);

        const seatsWrapper = document.createElement('div');
        seatsWrapper.className = 'bo-seat-row__seats';

        rowItem.seats.forEach((seatItem) => {
            const isUnavailable = seatItem.status === 'UNAVAILABLE';
            const seatButton = document.createElement('button');
            seatButton.type = 'button';
            seatButton.className = `bo-seat-btn ${isUnavailable ? 'is-unavailable' : 'is-available'}`;
            seatButton.title = `แถว ${seatItem.row} ที่นั่ง ${seatItem.number} (${isUnavailable ? 'ไม่เปิดให้บริการ' : 'ว่าง'})`;
            seatButton.setAttribute('aria-label', `แถว ${seatItem.row} ที่นั่ง ${seatItem.number}`);
            seatButton.dataset.seatKey = seatItem.key;

            if (isUnavailable) {
                const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                icon.setAttribute('viewBox', '0 0 24 24');
                icon.setAttribute('class', 'bo-seat-btn__icon');
                icon.setAttribute('aria-hidden', 'true');

                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('fill', 'currentColor');
                path.setAttribute('d', 'M18.3 5.71a1 1 0 0 0-1.41 0L12 10.59 7.11 5.7A1 1 0 0 0 5.7 7.11L10.59 12 5.7 16.89a1 1 0 1 0 1.41 1.41L12 13.41l4.89 4.89a1 1 0 0 0 1.41-1.41L13.41 12l4.89-4.89a1 1 0 0 0 0-1.4z');
                icon.appendChild(path);
                seatButton.appendChild(icon);
            }

            seatButton.addEventListener('click', () => {
                seatItem.status = seatItem.status === 'UNAVAILABLE' ? 'AVAILABLE' : 'UNAVAILABLE';
                renderMatrix();
                if (typeof options.onChange === 'function') {
                    options.onChange({
                        rows: rowsData,
                        unavailableKeys: getUnavailableKeys(),
                        counts: getSummaryCounts(),
                    });
                }
            });

            seatsWrapper.appendChild(seatButton);
        });

        rowElement.appendChild(seatsWrapper);

        const rightLabelElement = document.createElement('div');
        rightLabelElement.className = 'bo-seat-row__label bo-seat-row__label--right';
        rightLabelElement.textContent = rowItem.row;
        rowElement.appendChild(rightLabelElement);

        fragment.appendChild(rowElement);
    });

    gridElement.appendChild(fragment);
}

    function setMatrixFromJson(jsonOrRows) {
        try {
            const parsed = typeof jsonOrRows === 'string' ? JSON.parse(jsonOrRows) : jsonOrRows;
            rowsData = Array.isArray(parsed) ? parsed : [];
        } catch {
            rowsData = [];
        }
        renderMatrix();
    }

    function setMatrixFromConfig(config) {
        rowsData = buildMatrixDataFromConfig(config);
        renderMatrix();
        if (typeof options.onChange === 'function') {
            options.onChange({
                rows: rowsData,
                unavailableKeys: getUnavailableKeys(),
                counts: getSummaryCounts(),
            });
        }
    }

    if (Array.isArray(options.initialRows)) {
        rowsData = options.initialRows;
        renderMatrix();
    }

    return {
        render: renderMatrix,
        setMatrixFromConfig,
        setMatrixFromJson,
        getRows: () => rowsData,
        getUnavailableKeys,
        getSummaryCounts,
    };
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-seat-matrix]').forEach((matrixElement) => {
        if (!matrixElement.dataset.manualInit) {
            initSeatMatrix(matrixElement);
        }
    });
});
