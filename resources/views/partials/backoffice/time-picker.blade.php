{{--
* time-picker.blade.php
คอมโพเนนต์เลือกเวลาสำหรับฟอร์มหลังบ้าน
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 10/12/2569
* @Update Date 10/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
@php
    $id = $id ?? 'time';
    $name = $name ?? $id;
    $value = $value ?? '';
    $placeholder = $placeholder ?? 'ระบุเวลา';
    $errorKey = $errorKey ?? null;
    $required = (bool) ($required ?? false);
    $lang = $lang ?? null;
    $inputAttributes = $inputAttributes ?? [];
@endphp
<div class="cf-wheel-time" data-wheel-time-picker>
    <input
        type="time"
        id="{{ $id }}"
        name="{{ $name }}"
        @if ($lang) lang="{{ $lang }}" @endif
        class="bo-input cf-wheel-time__native @if ($errorKey) @error($errorKey) is-invalid @enderror @endif"
        value="{{ $value }}"
        data-wheel-time-input
        @if ($required) required @endif
        @foreach ($inputAttributes as $attributeName => $attributeValue)
            {{ $attributeName }}="{{ $attributeValue }}"
        @endforeach
    >
    <button type="button" class="bo-input cf-wheel-time__display" data-wheel-time-trigger>
        <span data-wheel-time-label>{{ $value ?: $placeholder }}</span>
        <span class="cf-wheel-time__icon" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="9"></circle>
                <polyline points="12 7 12 12 15.5 14"></polyline>
            </svg>
        </span>
    </button>

    <div class="cf-wheel-time__popover" data-wheel-time-popover hidden>
        <div class="cf-wheel-time__header">
            <span>ชั่วโมง</span>
            <span>นาที</span>
        </div>
        <div class="cf-wheel-time__drum">
            <div class="cf-wheel-time__highlight" aria-hidden="true"></div>
            <div class="cf-wheel-time__col" data-wheel-hours></div>
            <div class="cf-wheel-time__col" data-wheel-minutes></div>
        </div>
    </div>
</div>
