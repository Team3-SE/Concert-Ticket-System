{{--
* date-picker.blade.php
คอมโพเนนต์ปฏิทินเลือกวันที่สำหรับฟอร์มหลังบ้าน
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 10/12/2569
* @Update Date 10/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
@php
    $id = $id ?? 'date';
    $name = $name ?? $id;
    $value = $value ?? '';
    $placeholder = $placeholder ?? 'ระบุวันที่';
    $errorKey = $errorKey ?? null;
    $required = (bool) ($required ?? false);
    $inputAttributes = $inputAttributes ?? [];
@endphp
<div class="cf-cal" data-cal-picker>
    <input
        type="date"
        id="{{ $id }}"
        name="{{ $name }}"
        class="bo-input cf-cal__native @if ($errorKey) @error($errorKey) is-invalid @enderror @endif"
        value="{{ $value }}"
        data-cal-input
        @if ($required) required @endif
        @foreach ($inputAttributes as $attributeName => $attributeValue)
            {{ $attributeName }}="{{ $attributeValue }}"
        @endforeach
    >
    <button type="button" class="bo-input cf-cal__display" data-cal-trigger>
        <span data-cal-label>
            @if ($value)
                {{ \Illuminate\Support\Carbon::parse($value)->format('d/m/Y') }}
            @else
                {{ $placeholder }}
            @endif
        </span>
        <span class="cf-cal__icon" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                <line x1="16" y1="2" x2="16" y2="6"></line>
                <line x1="8" y1="2" x2="8" y2="6"></line>
                <line x1="3" y1="10" x2="21" y2="10"></line>
            </svg>
        </span>
    </button>

    <div class="cf-cal__popover" data-cal-popover hidden>
        <div class="cf-cal__head">
            <button type="button" class="cf-cal__nav" data-cal-prev aria-label="เดือนก่อนหน้า">&lsaquo;</button>
            <div class="cf-cal__selectors">
                <button type="button" class="cf-cal__pick-btn" data-cal-month-btn></button>
                <button type="button" class="cf-cal__pick-btn" data-cal-year-btn></button>
            </div>
            <button type="button" class="cf-cal__nav" data-cal-next aria-label="เดือนถัดไป">&rsaquo;</button>
        </div>

        <div class="cf-cal__menu" data-cal-month-menu hidden></div>
        <div class="cf-cal__menu cf-cal__menu--years" data-cal-year-menu hidden></div>

        <div data-cal-grid-wrap>
            <div class="cf-cal__weekdays">
                <span>อา</span><span>จ</span><span>อ</span><span>พ</span><span>พฤ</span><span>ศ</span><span>ส</span>
            </div>
            <div class="cf-cal__days" data-cal-days></div>
        </div>

        <div class="cf-cal__footer">
            <button type="button" class="cf-cal__today-btn" data-cal-today>วันนี้</button>
        </div>
    </div>
</div>
