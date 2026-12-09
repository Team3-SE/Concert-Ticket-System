/**
 * seat-row-labels.js
 * สร้างชื่อแถวของที่นั่งให้ตรงกับรูปแบบ ALPHA_SEQUENCE, PREFIX_AUTO_ALPHA และ CUSTOM_FULL
 * Author: 67160298 พิชัย ทองพงษ์พันธ์
 * Created: 04/12/2569
 * Updated: 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
 */

const ALPHABET_LENGTH = 26;
const ASCII_UPPER_A = 65;
const ASCII_UPPER_Z = 90;
const MAX_PATTERN_WIDTH = 3;

function repeatCharacter(character, repeatCount) {
    return String(character).repeat(Math.max(1, repeatCount));
}

function convertLettersToIndex(letters) {
    const normalized = String(letters || '').trim().toUpperCase();
    if (!/^[A-Z]+$/.test(normalized)) {
        return null;
    }

    let indexValue = 0;

    for (let position = 0; position < normalized.length; position += 1) {
        const charCode = normalized.charCodeAt(position);
        indexValue = indexValue * ALPHABET_LENGTH + (charCode - ASCII_UPPER_A + 1);
    }

    return indexValue - 1;
}

function convertIndexToLetter(indexValue) {
    const numericIndex = Number(indexValue);
    let remaining = Number.isFinite(numericIndex) ? Math.max(0, Math.floor(numericIndex)) + 1 : 1;
    let label = '';

    while (remaining > 0) {
        remaining -= 1;
        label = String.fromCharCode(ASCII_UPPER_A + (remaining % ALPHABET_LENGTH)) + label;
        remaining = Math.floor(remaining / ALPHABET_LENGTH);
    }

    return label;
}

function getMinimumWidthOffset(width) {
    let offset = 0;

    for (let labelWidth = 1; labelWidth < width; labelWidth += 1) {
        offset += ALPHABET_LENGTH ** labelWidth;
    }

    return offset;
}

function normalizeRowLabel(label) {
    return String(label ?? '')
        .trim()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();
}

export function findDuplicateSeatRowLabel(labels) {
    if (!Array.isArray(labels)) {
        return null;
    }

    const firstIndexByLabel = new Map();
    for (let index = 0; index < labels.length; index += 1) {
        const label = String(labels[index] ?? '').trim();
        const normalizedLabel = normalizeRowLabel(label);
        if (!normalizedLabel) {
            continue;
        }

        if (firstIndexByLabel.has(normalizedLabel)) {
            return {
                firstIndex: firstIndexByLabel.get(normalizedLabel),
                duplicateIndex: index,
                label,
            };
        }

        firstIndexByLabel.set(normalizedLabel, index);
    }

    return null;
}

export function generateSeatRowLabels(options = {}) {
    const patternType = options.patternType || 'ALPHA_SEQUENCE';
    const requestedRows = Number(options.totalRows);
    const totalRows = Number.isFinite(requestedRows) ? Math.max(0, Math.floor(requestedRows)) : 0;

    if (patternType === 'CUSTOM_FULL') {
        const customItems = Array.isArray(options.customItems) ? options.customItems : [];
        return customItems.map((item) => String(item).trim()).filter(Boolean);
    }

    if (patternType === 'PREFIX_AUTO_ALPHA') {
        const prefix = String(options.prefix || '').trim();
        const rowLabels = [];
        for (let rowIndex = 0; rowIndex < totalRows; rowIndex += 1) {
            rowLabels.push(`${prefix}${convertIndexToLetter(rowIndex)}`);
        }
        return rowLabels;
    }

    const startText = String(options.rowStart || 'A').trim().toUpperCase();
    const requestedWidth = Number(options.width);
    const width = Number.isFinite(requestedWidth) && requestedWidth > 0
        ? Math.min(MAX_PATTERN_WIDTH, Math.max(1, Math.floor(requestedWidth)))
        : Math.min(MAX_PATTERN_WIDTH, Math.max(1, startText.length));
    const startLabel = width === 1
        ? startText
        : repeatCharacter(startText.charAt(0) || 'A', width);
    const minimumWidthOffset = getMinimumWidthOffset(width);
    const absoluteStartIndex = convertLettersToIndex(startLabel);
    const startIndex = Math.max(0, (absoluteStartIndex ?? minimumWidthOffset) - minimumWidthOffset);
    const rowLabels = [];

    for (let rowIndex = 0; rowIndex < totalRows; rowIndex += 1) {
        rowLabels.push(convertIndexToLetter(minimumWidthOffset + startIndex + rowIndex));
    }

    return rowLabels;
}
