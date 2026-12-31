/**
 * rich-text-editor.js
 * จัดการปุ่มจัดรูปแบบข้อความ ขนาดตัวอักษร และคัดลอกเนื้อหาลง hidden input ก่อนส่งฟอร์ม
 * Author: 67160298 พิชัย ทองพงษ์พันธ์
 * Created: 04/12/2569
 * Updated: 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
 */
const MIN_FONT_SIZE_PX = 12;
const MAX_FONT_SIZE_PX = 32;
const EMPTY_EDITOR_HTML = new Set(['', '<br>', '<div><br></div>', '<p><br></p>']);
const ALLOWED_TAGS = new Set(['P', 'BR', 'STRONG', 'EM', 'U', 'S', 'UL', 'OL', 'LI', 'SPAN', 'DIV']);

function copySafeNode(sourceNode, targetDocument) {
    if (sourceNode.nodeType === Node.TEXT_NODE) {
        return targetDocument.createTextNode(sourceNode.textContent || '');
    }

    if (sourceNode.nodeType !== Node.ELEMENT_NODE) {
        return targetDocument.createDocumentFragment();
    }

    if (!ALLOWED_TAGS.has(sourceNode.tagName)) {
        const childFragment = targetDocument.createDocumentFragment();
        sourceNode.childNodes.forEach((childNode) => childFragment.appendChild(copySafeNode(childNode, targetDocument)));
        return childFragment;
    }

    const safeElement = targetDocument.createElement(sourceNode.tagName.toLowerCase());
    if (['P', 'DIV'].includes(sourceNode.tagName)) {
        const textAlign = sourceNode.style.textAlign;
        if (['left', 'center', 'right', 'justify'].includes(textAlign)) {
            safeElement.style.textAlign = textAlign;
        }
    }
    if (sourceNode.tagName === 'SPAN') {
        const fontSize = Number.parseInt(sourceNode.style.fontSize, 10);
        if (fontSize >= MIN_FONT_SIZE_PX && fontSize <= MAX_FONT_SIZE_PX) {
            safeElement.style.fontSize = `${fontSize}px`;
        }
    }
    sourceNode.childNodes.forEach((childNode) => safeElement.appendChild(copySafeNode(childNode, targetDocument)));
    return safeElement;
}

function createSafeFragment(htmlContent) {
    const parsedDocument = new DOMParser().parseFromString(String(htmlContent || ''), 'text/html');
    const safeFragment = document.createDocumentFragment();
    parsedDocument.body.childNodes.forEach((childNode) => safeFragment.appendChild(copySafeNode(childNode, document)));
    return safeFragment;
}

function serializeEditorContent(editorElement) {
    const serializer = new XMLSerializer();
    return Array.from(editorElement.childNodes)
        .map((childNode) => serializer.serializeToString(childNode))
        .join('');
}

export function attachRichTextEditor(containerElement) {
    if (!containerElement) {
        return null;
    }

    // The editor can be reached by both the page initializer and the shared
    // backoffice initializer. Reuse its API instead of registering handlers twice.
    if (containerElement.dataset.rteInitialized === '1') {
        return containerElement.__rteApi || null;
    }

    const editorElement = containerElement.querySelector('[data-rte-editor]');
    const hiddenInput = containerElement.querySelector('[data-rte-input]');
    const sizePicker = containerElement.querySelector('[data-rte-size-picker]');
    const sizeTrigger = containerElement.querySelector('[data-rte-size-trigger]');
    const sizeMenu = containerElement.querySelector('[data-rte-size-menu]');
    const sizeLabel = containerElement.querySelector('[data-rte-size-label]');
    const sizeOptions = Array.from(containerElement.querySelectorAll('[data-rte-size-option]'));
    const clearButton = containerElement.querySelector('[data-rte-clear]');

    if (!editorElement || !hiddenInput) {
        return null;
    }

    const minSize = Number(containerElement.dataset.minSize || MIN_FONT_SIZE_PX);
    const maxSize = Number(containerElement.dataset.maxSize || MAX_FONT_SIZE_PX);

    if (editorElement.dataset.initialHtml) {
        editorElement.replaceChildren(createSafeFragment(editorElement.dataset.initialHtml));
        delete editorElement.dataset.initialHtml;
    }

    function syncEditorContent() {
        const currentHtml = serializeEditorContent(editorElement).trim();
        hiddenInput.value = EMPTY_EDITOR_HTML.has(currentHtml) ? '' : currentHtml;
    }

    containerElement.querySelectorAll('[data-rte-cmd]').forEach((commandButton) => {
        commandButton.addEventListener('click', () => {
            const commandName = commandButton.dataset.rteCmd;
            editorElement.focus();
            document.execCommand(commandName, false, null);
            syncEditorContent();
        });
    });

    function closeSizeMenu(returnFocus = false) {
        if (!sizeMenu || !sizeTrigger) return;
        sizeMenu.hidden = true;
        sizeTrigger.setAttribute('aria-expanded', 'false');
        if (returnFocus) sizeTrigger.focus();
    }

    function applyFontSize(selectedPixels) {
        if (!selectedPixels || selectedPixels < minSize || selectedPixels > maxSize) {
            return;
        }

        editorElement.focus();
        const selection = window.getSelection();
        if (selection && selection.rangeCount > 0 && !selection.isCollapsed) {
            const range = selection.getRangeAt(0);
            const sizeSpan = document.createElement('span');
            sizeSpan.style.fontSize = `${selectedPixels}px`;
            sizeSpan.appendChild(range.extractContents());
            range.insertNode(sizeSpan);
        }
        syncEditorContent();
    }

    sizeTrigger?.addEventListener('mousedown', (event) => event.preventDefault());
    sizeTrigger?.addEventListener('click', () => {
        if (!sizeMenu || !sizeTrigger) return;
        sizeMenu.hidden = !sizeMenu.hidden;
        sizeTrigger.setAttribute('aria-expanded', String(!sizeMenu.hidden));
    });

    sizeOptions.forEach((optionElement) => {
        optionElement.addEventListener('mousedown', (event) => event.preventDefault());
        optionElement.addEventListener('click', () => {
            const selectedPixels = Number(optionElement.dataset.rteSizeOption);
            if (sizeLabel) sizeLabel.textContent = `${selectedPixels} px`;
            sizeOptions.forEach((item) => item.setAttribute('aria-selected', String(item === optionElement)));
            applyFontSize(selectedPixels);
            closeSizeMenu();
        });
    });

    sizeTrigger?.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeSizeMenu(true);
        if (event.key === 'ArrowDown' && sizeMenu) {
            event.preventDefault();
            sizeMenu.hidden = false;
            sizeTrigger.setAttribute('aria-expanded', 'true');
            sizeOptions[0]?.focus();
        }
    });

    sizeMenu?.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeSizeMenu(true);
    });

    document.addEventListener('click', (event) => {
        if (sizePicker && !sizePicker.contains(event.target)) closeSizeMenu();
    });

    clearButton?.addEventListener('click', () => {
        editorElement.focus();
        document.execCommand('removeFormat', false, null);
        syncEditorContent();
    });

    editorElement.addEventListener('input', syncEditorContent);
    editorElement.addEventListener('blur', syncEditorContent);

    const parentForm = containerElement.closest('form');
    parentForm?.addEventListener('submit', syncEditorContent);

    const api = {
        getHtml: () => {
            syncEditorContent();
            return hiddenInput.value;
        },
        setHtml: (htmlContent) => {
            editorElement.replaceChildren(createSafeFragment(htmlContent));
            syncEditorContent();
        },
        sync: syncEditorContent,
    };

    containerElement.dataset.rteInitialized = '1';
    containerElement.__rteApi = api;

    return api;
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-rich-text]').forEach((rteElement) => {
        if (!rteElement.dataset.manualInit) {
            attachRichTextEditor(rteElement);
        }
    });
});
