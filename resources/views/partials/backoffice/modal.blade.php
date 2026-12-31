{{--
 * modal.blade.php
 * กรอบ popup ใหญ่กลางของหลังบ้าน: หัวข้อ, เนื้อหา, ปุ่มด้านล่าง ใช้ <dialog> เปิด/ปิดด้วย js/backoffice/modal.js
 * @Author 67160141 พรไพลิน ศรีภา
 * @Create Date 09/12/2569
 * @Update Date 09/12/2569 67160124 จิราณุ วรรณารักษ์
--}}
{{--
 * @component('partials.backoffice.modal', ['id' => 'reissueModal', 'title' => 'ออกตั๋วใหม่', 'class' => 'bo-modal--wide'])
 *     @slot('header') ... (ไม่ส่ง = แสดง title เป็นหัวข้อ) @endslot
 *     เนื้อหา popup
 *     @slot('footer') <button data-modal-close>ย้อนกลับ</button> ... @endslot
 * @endcomponent
 * - เปิดจากปุ่ม: <button data-modal-open="reissueModal">, ปิด: ปุ่มใดก็ได้ใน popup ที่มี data-modal-close หรือกด Esc
 * - เปิด/ปิดจาก JS: import { openModal, closeModal } from '../backoffice/modal.js'
--}}
<dialog id="{{ $id }}" class="bo-modal {{ $class ?? '' }}" aria-labelledby="{{ $id }}-title" data-modal>
  <div class="bo-modal__panel">
    <header class="bo-modal__header">
      @isset($header)
        {{ $header }}
      @else
        <h2 class="bo-modal__title" id="{{ $id }}-title" data-modal-title>{{ $title ?? '' }}</h2>
      @endisset
    </header>

    <div class="bo-modal__body">
      {{ $slot }}
    </div>

    @isset($footer)
      <footer class="bo-modal__footer">
        {{ $footer }}
      </footer>
    @endisset
  </div>
</dialog>
