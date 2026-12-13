{{--
* modal.blade.php
* กรอบ popup กลาง: หัวข้อ + ปุ่ม ×, เนื้อหา, แถบปุ่มล่างพื้นเทา ใช้ <dialog>
* @Author 67160124 จิราณุ วรรณารักษ์
* @Create Date 09/12/2569
* @Update Date 09/12/2569 67160124 จิราณุ วรรณารักษ์
--}}
{{--
    วิธีใช้:
    @component('partials.backoffice.modal', ['id' => 'my-modal', 'title' => 'หัวข้อ'])
        เนื้อหา
        @slot('footer')
            <button type="button" class="bo-btn bo-btn--ghost" data-modal-close>ยกเลิก</button>
        @endslot
    @endcomponent
--}}
<dialog id="{{ $id }}" class="bo-modal {{ $class ?? '' }}" aria-labelledby="{{ $id }}-title">
    <div class="bo-modal__header">
        <h2 id="{{ $id }}-title" class="bo-modal__title" data-modal-title>{{ $title ?? '' }}</h2>
        <button type="button" class="bo-modal__close" data-modal-close aria-label="ปิด">&times;</button>
    </div>

    <div class="bo-modal__body">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="bo-modal__footer">
            {{ $footer }}
        </div>
    @endisset
</dialog>
