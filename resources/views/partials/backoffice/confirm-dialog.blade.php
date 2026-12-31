{{--
 * confirm-dialog.blade.php
 * popup เล็กกลางจอ: ไอคอน + หัวข้อ + ข้อความ + ปุ่ม ใช้ทั้ง popup ยืนยัน (?) และ popup แจ้งผลสำเร็จ (✓)
 * @Author 67160141 พรไพลิน ศรีภา
 * @Create Date 09/12/2569
 * @Update Date 09/12/2569 67160124 จิราณุ วรรณารักษ์
--}}
{{--
 * เปิดด้วย js/backoffice/confirm-dialog.js
 * @include('partials.backoffice.confirm-dialog', [
 *     'id' => 'reissueConfirm', 'icon' => '?',          // icon: '?' = ยืนยัน (เทา), '✓' = สำเร็จ (เขียว), '!' = เตือน (แดง)
 *     'title' => 'ยืนยันการเปลี่ยนตั๋ว', 'message' => 'ข้อมูลของตั๋วจะถูกบันทึก',
 *     'confirmText' => 'ยืนยัน', 'cancelText' => 'ยกเลิก',   // ไม่ส่ง cancelText = มีปุ่มเดียว
 *     'confirmVariant' => 'danger',                       // สีปุ่มยืนยัน: primary (ค่าเริ่มต้น) | danger | success
 *     'hasDetails' => true,                               // มีกล่องรายละเอียด (JS ใส่แถวผ่าน options.details)
 * ])
 * - JS: import { openConfirm } from '../backoffice/confirm-dialog.js';
 *       if (await openConfirm('reissueConfirm')) { ... }   // true = กดปุ่มยืนยัน, false = ยกเลิก/Esc
--}}
@php
  $icon = $icon ?? '?';
  $iconVariant = match ($icon) {
      '✓' => 'success',
      '!' => 'danger',
      default => 'question',
  };
  $cancelText = $cancelText ?? null;
  $confirmVariant = $confirmVariant ?? 'primary';
@endphp
<dialog id="{{ $id }}" class="bo-confirm" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-message" data-confirm-dialog>
  <div class="bo-confirm__icon bo-confirm__icon--{{ $iconVariant }}" aria-hidden="true">{{ $icon }}</div>
  <h2 class="bo-confirm__title" id="{{ $id }}-title" data-confirm-title>{{ $title ?? 'ยืนยันการทำรายการ' }}</h2>
  <p class="bo-confirm__message" id="{{ $id }}-message" data-confirm-message>{{ $message ?? '' }}</p>
  @if($hasDetails ?? false)
    <dl class="bo-confirm__details" data-confirm-details hidden></dl>
  @endif
  <div @class(['bo-confirm__actions', 'bo-confirm__actions--single' => $cancelText === null])>
    @if($cancelText !== null)
      <button class="bo-btn bo-btn--secondary" type="button" data-confirm-cancel>{{ $cancelText }}</button>
    @endif
    <button class="bo-btn bo-btn--{{ $confirmVariant }}" type="button" data-confirm-ok>{{ $confirmText ?? 'ตกลง' }}</button>
  </div>
</dialog>
