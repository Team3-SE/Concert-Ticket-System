{{--
* image-dropzone.blade.php
กล่องอัปโหลดรูปภาพแบบคลิกหรือลากวางพร้อมแสดงตัวอย่างและตรวจสอบสเปกเบื้องต้น
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
@php
    $name = $name ?? 'image';
    $id = $id ?? $name;
    $accept = $accept ?? '.jpg,.jpeg,.png,image/jpeg,image/png';
    $maxSizeMb = $maxSizeMb ?? 5;
    $minWidth = $minWidth ?? 400;
    $minHeight = $minHeight ?? 400;
    $ratioLabel = $ratioLabel ?? '-';
    $currentUrl = $currentUrl ?? null;
    $required = (bool) ($required ?? false);
@endphp
<div
    class="bo-dropzone"
    data-dropzone
    data-max-size-mb="{{ $maxSizeMb }}"
    data-min-width="{{ $minWidth }}"
    data-min-height="{{ $minHeight }}"
    data-has-existing="{{ $currentUrl ? '1' : '0' }}"
    data-required="{{ $required ? '1' : '0' }}"
>
    <input
        type="file"
        id="{{ $id }}"
        name="{{ $name }}"
        accept="{{ $accept }}"
        class="bo-dropzone__input"
        data-dropzone-input
    >

    <div class="bo-dropzone__area" data-dropzone-area tabindex="0" role="button">
        <div class="bo-dropzone__preview" data-dropzone-preview @unless($currentUrl) hidden @endunless>
            <img
                src="{{ $currentUrl ?? '' }}"
                alt="ตัวอย่างรูปภาพ {{ $name }}"
                class="bo-dropzone__img"
                data-dropzone-img
            >
        </div>

        <div class="bo-dropzone__placeholder" data-dropzone-placeholder @if($currentUrl) hidden @endif>
            <p class="bo-dropzone__title">คลิกเพื่อเลือกรูปภาพ หรือลากไฟล์มาวางที่นี่</p>
            <p class="bo-help">
                รองรับไฟล์ JPG, PNG • สัดส่วน {{ $ratioLabel }} • ขนาดขั้นต่ำ {{ $minWidth }}&times;{{ $minHeight }} px • ขนาดไม่เกิน {{ $maxSizeMb }} MB
            </p>
        </div>
    </div>

    <div class="bo-dropzone__footer">
        <span class="bo-help" data-dropzone-meta>
            {{ $currentUrl ? 'มีรูปภาพเดิมในระบบ (เลือกไฟล์ใหม่เพื่อแทนที่)' : 'ยังไม่ได้เลือกรูปภาพ' }}
        </span>
        <button type="button" class="bo-btn bo-btn--ghost" data-dropzone-clear hidden>
            ล้างไฟล์ที่เลือก
        </button>
    </div>

    <span class="bo-error" data-dropzone-error hidden></span>
</div>
