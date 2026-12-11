/**
 * image-dropzone.js
 * จัดการการเลือกรูปภาพ ลากวาง แสดงตัวอย่าง และตรวจสอบขนาด/นามสกุลเบื้องต้นก่อนส่ง
 * Author: 67160298 พิชัย ทองพงษ์พันธ์
 * Created: 04/12/2569
 * Updated: 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
 */
const ALLOWED_MIME_TYPES = new Set(['image/jpeg', 'image/png']);
const ALLOWED_EXTENSIONS = new Set(['jpg', 'jpeg', 'png']);
const BYTES_PER_MEGABYTE = 1024 * 1024;
const DEFAULT_MAX_SIZE_MB = 5;

function readImageDimensions(file) {
    return new Promise((resolve, reject) => {
        const objectUrl = URL.createObjectURL(file);
        const imageElement = new Image();

        imageElement.onload = () => {
            resolve({
                width: imageElement.naturalWidth,
                height: imageElement.naturalHeight,
                previewUrl: objectUrl,
            });
        };

        imageElement.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            reject(new Error('ไม่สามารถอ่านขนาดรูปภาพได้'));
        };

        imageElement.src = objectUrl;
    });
}

export function attachImageDropzone(containerElement) {
    if (!containerElement) {
        return null;
    }

    const fileInput = containerElement.querySelector('[data-dropzone-input]');
    const dropArea = containerElement.querySelector('[data-dropzone-area]');
    const previewContainer = containerElement.querySelector('[data-dropzone-preview]');
    const previewImage = containerElement.querySelector('[data-dropzone-img]');
    const placeholderElement = containerElement.querySelector('[data-dropzone-placeholder]');
    const metaElement = containerElement.querySelector('[data-dropzone-meta]');
    const clearButton = containerElement.querySelector('[data-dropzone-clear]');
    const errorElement = containerElement.querySelector('[data-dropzone-error]');

    const maxSizeMb = Number(containerElement.dataset.maxSizeMb || DEFAULT_MAX_SIZE_MB);
    const minWidth = Number(containerElement.dataset.minWidth || 0);
    const minHeight = Number(containerElement.dataset.minHeight || 0);
    const hasExisting = containerElement.dataset.hasExisting === '1';
    const isRequired = containerElement.dataset.required === '1';

    let activeObjectUrl = null;

    function notifyDropzoneChange() {
        containerElement.dispatchEvent(new CustomEvent('concert-dropzone-change', {
            bubbles: true,
        }));
    }

    function showErrorMessage(messageText) {
        if (errorElement) {
            errorElement.textContent = messageText;
            errorElement.hidden = false;
        }
    }

    function clearErrorMessage() {
        if (errorElement) {
            errorElement.textContent = '';
            errorElement.hidden = true;
        }
    }

    function resetSelection() {
        if (activeObjectUrl) {
            URL.revokeObjectURL(activeObjectUrl);
            activeObjectUrl = null;
        }
        if (fileInput) {
            fileInput.value = '';
        }
        if (clearButton) {
            clearButton.hidden = true;
        }

        if (hasExisting && previewImage) {
            previewImage.src = containerElement.dataset.existingUrl || previewImage.src;
            if (previewContainer) previewContainer.hidden = false;
            if (placeholderElement) placeholderElement.hidden = true;
            if (metaElement) metaElement.textContent = 'ใช้รูปภาพเดิมในระบบ';
        } else {
            if (previewContainer) previewContainer.hidden = true;
            if (placeholderElement) placeholderElement.hidden = false;
            if (previewImage) {
                previewImage.removeAttribute('src');
            }
            if (metaElement) metaElement.textContent = '';
        }
        clearErrorMessage();
        notifyDropzoneChange();
    }

    async function handleSelectedFile(file) {
        clearErrorMessage();
        if (!file) {
            resetSelection();
            return false;
        }

        const extension = (file.name.split('.').pop() || '').toLowerCase();
        if (!ALLOWED_EXTENSIONS.has(extension) || !ALLOWED_MIME_TYPES.has(file.type)) {
            showErrorMessage('รองรับเฉพาะไฟล์นามสกุล .JPG และ .PNG เท่านั้น');
            return false;
        }

        const fileSizeMb = file.size / BYTES_PER_MEGABYTE;
        if (fileSizeMb > maxSizeMb) {
            showErrorMessage(`ขนาดไฟล์ต้องไม่เกิน ${maxSizeMb} MB`);
            return false;
        }

        try {
            const dimensions = await readImageDimensions(file);
            if ((minWidth && dimensions.width < minWidth) || (minHeight && dimensions.height < minHeight)) {
                URL.revokeObjectURL(dimensions.previewUrl);
                showErrorMessage(
                    `ขนาดรูปต้องไม่ต่ำกว่า ${minWidth} × ${minHeight} px (ไฟล์นี้ ${dimensions.width} × ${dimensions.height} px)`
                );
                return false;
            }

            if (activeObjectUrl) {
                URL.revokeObjectURL(activeObjectUrl);
            }
            activeObjectUrl = dimensions.previewUrl;

            if (previewImage) previewImage.src = activeObjectUrl;
            if (previewContainer) previewContainer.hidden = false;
            if (placeholderElement) placeholderElement.hidden = true;
            if (clearButton) clearButton.hidden = false;
            if (metaElement) {
                metaElement.textContent = `${file.name} (${dimensions.width}×${dimensions.height} px, ${fileSizeMb.toFixed(2)} MB)`;
            }

            notifyDropzoneChange();
            return true;
        } catch (error) {
            showErrorMessage(error.message || 'ไฟล์รูปภาพไม่ถูกต้อง');
            return false;
        }
    }

    dropArea?.addEventListener('click', () => fileInput?.click());
    dropArea?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            fileInput?.click();
        }
    });

    ['dragenter', 'dragover'].forEach((eventName) => {
        dropArea?.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropArea.classList.add('is-dragover');
        });
    });

    ['dragleave', 'drop'].forEach((eventName) => {
        dropArea?.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropArea.classList.remove('is-dragover');
        });
    });

    dropArea?.addEventListener('drop', (event) => {
        const droppedFiles = event.dataTransfer?.files;
        if (droppedFiles && droppedFiles.length > 0 && fileInput) {
            const transfer = new DataTransfer();
            transfer.items.add(droppedFiles[0]);
            fileInput.files = transfer.files;
            handleSelectedFile(droppedFiles[0]);
        }
    });

    fileInput?.addEventListener('change', () => {
        const selectedFile = fileInput.files?.[0];
        handleSelectedFile(selectedFile);
    });

    clearButton?.addEventListener('click', (event) => {
        event.stopPropagation();
        resetSelection();
    });

    return {
        validate: async () => {
            const selectedFile = fileInput?.files?.[0];
            if (selectedFile) {
                return handleSelectedFile(selectedFile);
            }
            if (hasExisting || !isRequired) {
                clearErrorMessage();
                return true;
            }
            showErrorMessage('กรุณาอัปโหลดรูปภาพ');
            return false;
        },
        hasFile: () => Boolean(fileInput?.files?.[0]) || hasExisting,
        reset: resetSelection,
    };
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-dropzone]').forEach((dropzoneElement) => {
        if (!dropzoneElement.dataset.manualInit) {
            attachImageDropzone(dropzoneElement);
        }
    });
});
