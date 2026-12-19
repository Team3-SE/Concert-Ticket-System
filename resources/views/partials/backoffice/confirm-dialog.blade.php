{{--
 * confirm-dialog.blade.php
 * popup เล็กกลางจอ: ไอคอน + หัวข้อ + ข้อความ + ปุ่ม ใช้ทั้ง popup ยืนยัน (?) และ popup แจ้งผลสำเร็จ (✓)
 * @Author 67160141 พรไพลิน ศรีภา
 * @Create Date 09/12/2569
 * @Update Date 09/12/2569 67160141 พรไพลิน ศรีภา
--}}
{{--
 * เปิดด้วย js/backoffice/confirm-dialog.js
 * @include('partials.backoffice.confirm-dialog', [
 *     'id' => 'reissueConfirm', 'icon' => '?',          // icon: '?' = ยืนยัน (เทา), '✓' = สำเร็จ (เขียว), '!' = เตือน (แดง)
 *     'title' => 'ยืนยันการเปลี่ยนตั๋ว', 'message' => 'ข้อมูลของตั๋วจะถูกบันทึก',
 *     'confirmText' => 'ยืนยัน', 'cancelText' => 'ยกเลิก',   // ไม่ส่ง cancelText = มีปุ่มเดียว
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
@endphp
<dialog id="{{ $id }}" class="bo-confirm" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-message" data-confirm-dialog>
  <div class="bo-confirm__icon bo-confirm__icon--{{ $iconVariant }}" aria-hidden="true">{{ $icon }}</div>
  <h2 class="bo-confirm__title" id="{{ $id }}-title">{{ $title }}</h2>
  <p class="bo-confirm__message" id="{{ $id }}-message" data-confirm-message>{{ $message ?? '' }}</p>
  <div @class(['bo-confirm__actions', 'bo-confirm__actions--single' => $cancelText === null])>
    @if($cancelText !== null)
      <button class="bo-btn bo-btn--secondary" type="button" data-confirm-cancel>{{ $cancelText }}</button>
    @endif
    <button class="bo-btn bo-btn--primary" type="button" data-confirm-ok>{{ $confirmText ?? 'ตกลง' }}</button>
  </div>
</dialog>
* confirm-dialog.blade.php
หน้าต่างยืนยันการทำรายการกลางสำหรับฟอร์มหลังบ้าน
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
<div class="bo-confirm" data-confirm-dialog hidden role="dialog" aria-modal="true" aria-labelledby="boConfirmTitle">
    <div class="bo-confirm__backdrop" data-confirm-cancel></div>
    <div class="bo-confirm__panel">
        <h3 id="boConfirmTitle" class="bo-confirm__title" data-confirm-title>ยืนยันการทำรายการ</h3>
        <p class="bo-confirm__message" data-confirm-message>คุณต้องการดำเนินการต่อใช่หรือไม่?</p>
        <div class="bo-confirm__actions">
            <button type="button" class="bo-btn bo-btn--secondary" data-confirm-cancel>ยกเลิก</button>
            <button type="button" class="bo-btn bo-btn--primary" data-confirm-ok>ยืนยัน</button>
        </div>
    </div>
</div>
