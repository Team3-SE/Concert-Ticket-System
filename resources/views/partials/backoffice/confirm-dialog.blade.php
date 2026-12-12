{{--
* confirm-dialog.blade.php
* popup เล็กกลาง: ไอคอน (? หรือ ✓) + หัวข้อ + ข้อความ + กล่องรายละเอียด + ปุ่ม 1-2 ปุ่ม
* @Author 67160124 จิราณุ วรรณารักษ์
* @Create Date 09/12/2569
* @Update Date 09/12/2569 67160124 จิราณุ วรรณารักษ์
--}}
{{--
    ตัวแปรที่รับ:
    - $id              id ของ dialog
    - $icon            'question' หรือ 'success'
    - $title, $message ข้อความเริ่มต้น (JS เปลี่ยนได้)
    - $confirmText     ข้อความปุ่มยืนยัน
    - $confirmVariant  primary | danger | success
    - $cancelText      ข้อความปุ่มยกเลิก (ค่าเริ่มต้น 'ยกเลิก')
    - $showCancel      false = มีปุ่มเดียว (เช่น popup สำเร็จ)
    - $hasDetails      true = แสดงกล่องรายละเอียด (JS ใส่แถวเอง)
--}}
@php
    $icon = $icon ?? 'question';
    $confirmVariant = $confirmVariant ?? 'primary';
    $cancelText = $cancelText ?? 'ยกเลิก';
    $showCancel = $showCancel ?? true;
@endphp

<dialog id="{{ $id }}" class="bo-confirm" aria-labelledby="{{ $id }}-title" data-confirm-dialog>
    <div class="bo-confirm__icon bo-confirm__icon--{{ $icon }}" aria-hidden="true">
        {{ $icon === 'success' ? '✓' : '?' }}
    </div>

    <h2 id="{{ $id }}-title" class="bo-confirm__title" data-confirm-title>{{ $title ?? '' }}</h2>
    <p class="bo-confirm__message" data-confirm-message>{{ $message ?? '' }}</p>

    @if ($hasDetails ?? false)
        <dl class="bo-confirm__details" data-confirm-details></dl>
    @endif

    <div class="bo-confirm__actions">
        @if ($showCancel)
            <button type="button" class="bo-btn bo-btn--ghost" data-confirm-cancel>{{ $cancelText }}</button>
        @endif
        <button
            type="button"
            class="bo-btn bo-btn--{{ $confirmVariant }}"
            data-confirm-accept
        >{{ $confirmText ?? 'ยืนยัน' }}</button>
    </div>
</dialog>
