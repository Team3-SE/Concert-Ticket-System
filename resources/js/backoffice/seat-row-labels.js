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
    const normalized = String(letters || 'A').trim().toUpperCase();
    let indexValue = 0;

    for (let position = 0; position < normalized.length; position += 1) {
        const charCode = normalized.charCodeAt(position);
        if (charCode < ASCII_UPPER_A || charCode > ASCII_UPPER_Z) {
            return 0;
        }
        indexValue = indexValue * ALPHABET_LENGTH + (charCode - ASCII_UPPER_A);
    }

    return indexValue;
}

function convertIndexToLetter(indexValue) {
    const safeIndex = Math.max(0, Number(indexValue) || 0);
    return String.fromCharCode(ASCII_UPPER_A + (safeIndex % ALPHABET_LENGTH));
}

export function generateSeatRowLabels(options = {}) {
    const patternType = options.patternType || 'ALPHA_SEQUENCE';
    const totalRows = Math.max(0, Number(options.totalRows) || 0);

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
    const width = Number(options.width) || Math.min(MAX_PATTERN_WIDTH, Math.max(1, startText.length));
    const startIndex = convertLettersToIndex(startText.charAt(0) || 'A');
    const rowLabels = [];

    for (let rowIndex = 0; rowIndex < totalRows; rowIndex += 1) {
        const letter = convertIndexToLetter(startIndex + rowIndex);
        rowLabels.push(repeatCharacter(letter, width));
    }

    return rowLabels;
}
