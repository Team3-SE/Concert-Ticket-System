{{--
* account-status-modal.blade.php
* popup ระงับ/ปลดระงับบัญชี 2 โหมด + popup ยืนยันซ้ำ + popup สำเร็จ ใส่หน้าละครั้งเดียว
* @Author 67160124 จิราณุ วรรณารักษ์
* @Create Date 09/12/2569
* @Update Date 09/12/2569 67160124 จิราณุ วรรณารักษ์
--}}
{{--
    ปุ่มที่เปิด popup ต้องมี:
    data-account-status-open
    data-update-url="{{ route('admin.users.status.update', $user->getKey()) }}"
    data-user-name="..." data-user-contact="..."
    data-current-status="active" หรือ "banned"
    ข้อความทั้งหมดของแต่ละโหมดอยู่ใน resources/js/backoffice/account-status.js
--}}
@component('partials.backoffice.modal', [
    'id' => 'account-status-modal',
    'title' => 'ยืนยันการระงับบัญชีผู้ใช้งาน (Ban User)',
    'class' => 'bo-account-status',
])
    <div class="bo-account-status__user">
        <span class="bo-account-status__name" data-account-status-name></span>
        <span class="bo-account-status__contact" data-account-status-contact></span>
    </div>

    <label for="account-status-reason" class="bo-field__label">
        <span data-account-status-reason-label>เหตุผลการระงับบัญชี</span>
        <span class="bo-field__required" data-account-status-required>*</span>
    </label>
    <textarea
        id="account-status-reason"
        class="bo-field__textarea"
        rows="4"
        maxlength="500"
        placeholder="กรอกเหตุผล"
        data-account-status-reason
    ></textarea>
    <p class="bo-field__error" data-account-status-error hidden></p>

    @slot('footer')
        <button type="button" class="bo-btn bo-btn--secondary" data-modal-close>ยกเลิก</button>
        <button type="button" class="bo-btn bo-btn--danger" data-account-status-submit>ระงับบัญชี</button>
    @endslot
@endcomponent

@include('partials.backoffice.confirm-dialog', [
    'id' => 'account-status-confirm',
    'icon' => '?',
    'title' => 'ยืนยันการระงับบัญชี',
    'confirmText' => 'ยืนยัน',
    'cancelText' => 'ยกเลิก',
    'confirmVariant' => 'danger',
])

@include('partials.backoffice.confirm-dialog', [
    'id' => 'account-status-success',
    'icon' => '✓',
    'title' => 'ระงับบัญชีสำเร็จ',
    'confirmText' => 'ตกลง',
    'confirmVariant' => 'primary',
    'hasDetails' => true,
])
