import assert from 'node:assert/strict';
import test from 'node:test';
import { findDuplicateSeatRowLabel, generateSeatRowLabels } from '../../resources/js/backoffice/seat-row-labels.js';

test('alpha row labels continue uniquely after Z', () => {
    const labels = generateSeatRowLabels({
        patternType: 'ALPHA_SEQUENCE',
        width: 1,
        rowStart: 'A',
        totalRows: 28,
    });

    assert.deepEqual(labels.slice(0, 3), ['A', 'B', 'C']);
    assert.deepEqual(labels.slice(25), ['Z', 'AA', 'AB']);
    assert.equal(new Set(labels).size, labels.length);
});

test('fixed-width alpha patterns use sequential labels and continue at the next width', () => {
    const standardDoubleLabels = generateSeatRowLabels({
        patternType: 'ALPHA_SEQUENCE',
        width: 2,
        rowStart: 'A',
        totalRows: 3,
    });
    const standardTripleLabels = generateSeatRowLabels({
        patternType: 'ALPHA_SEQUENCE',
        width: 3,
        rowStart: 'A',
        totalRows: 3,
    });
    const doubleLabels = generateSeatRowLabels({
        patternType: 'ALPHA_SEQUENCE',
        width: 2,
        rowStart: 'Z',
        totalRows: 3,
    });
    const tripleLabels = generateSeatRowLabels({
        patternType: 'ALPHA_SEQUENCE',
        width: 3,
        rowStart: 'Z',
        totalRows: 3,
    });

    assert.deepEqual(standardDoubleLabels, ['AA', 'AB', 'AC']);
    assert.deepEqual(standardTripleLabels, ['AAA', 'AAB', 'AAC']);
    assert.deepEqual(doubleLabels, ['ZZ', 'AAA', 'AAB']);
    assert.deepEqual(tripleLabels, ['ZZZ', 'AAAA', 'AAAB']);
});

test('prefixed alpha labels continue uniquely after Z', () => {
    const labels = generateSeatRowLabels({
        patternType: 'PREFIX_AUTO_ALPHA',
        prefix: 'VIP-',
        totalRows: 28,
    });

    assert.deepEqual(labels.slice(25), ['VIP-Z', 'VIP-AA', 'VIP-AB']);
    assert.equal(new Set(labels).size, labels.length);
});

test('duplicate custom labels are found after trimming and case normalization', () => {
    assert.deepEqual(findDuplicateSeatRowLabel(['VIP', ' vip ']), {
        firstIndex: 0,
        duplicateIndex: 1,
        label: 'vip',
    });
    assert.deepEqual(findDuplicateSeatRowLabel(['Cafe', 'Café']), {
        firstIndex: 0,
        duplicateIndex: 1,
        label: 'Café',
    });
    assert.equal(findDuplicateSeatRowLabel(['VIP', 'VVIP']), null);
});
