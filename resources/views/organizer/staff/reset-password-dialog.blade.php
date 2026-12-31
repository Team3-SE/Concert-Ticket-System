{{--
 * reset-password-dialog.blade.php
 * popup ตั้งรหัสผ่านใหม่ของ Staff 1 คน ส่งไป organizer.staff.password
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 21/12/2569
--}}
{{--
 * @include('organizer.staff.reset-password-dialog', ['staff' => $staff, 'hasErrors' => bool])
 * - เปิดด้วยปุ่ม data-modal-open="staff-reset-dialog-{u_id}" ในเมนูจัดการบัญชี (backoffice/modal.js)
 * - hasErrors = true เมื่อบันทึกไม่ผ่านจากฟอร์มของ Staff คนนี้ (ดูจาก _staff_form_context) แล้ว staff.js เปิด popup ค้างไว้
--}}
<dialog
    id="staff-reset-dialog-{{ $staff->u_id }}"
    class="staff-dialog staff-reset-dialog"
    data-open-on-load="{{ $hasErrors ? 'true' : 'false' }}"
    aria-labelledby="staff-reset-title-{{ $staff->u_id }}"
>
    <div class="staff-dialog-heading">
        <div>
            <h2 id="staff-reset-title-{{ $staff->u_id }}">ตั้งรหัสผ่านใหม่</h2>
        </div>
        <button type="button" class="staff-dialog-close" aria-label="ปิดหน้าต่าง" data-modal-close>&times;</button>
    </div>

    @if($hasErrors)
        <div class="staff-form-errors" role="alert">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form class="staff-dialog-form" method="POST" action="{{ route('organizer.staff.password', $staff->u_id) }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="_staff_form_context" value="reset-{{ $staff->u_id }}">

        <div class="staff-form-field">
            <label for="staff-new-password-{{ $staff->u_id }}">รหัสผ่านใหม่</label>
            <div class="staff-input-wrap pw-wrap">
                <input id="staff-new-password-{{ $staff->u_id }}" type="password" name="password" placeholder="กรอกรหัสผ่านใหม่" required minlength="8" autocomplete="new-password">
                <button type="button" class="pw-toggle" data-toggle-password aria-label="แสดง/ซ่อนรหัสผ่าน"><svg class="eye-open" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-closed" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6.5 10-6.5c1.6 0 3 .4 4.2 1M22 12s-3.5 6.5-10 6.5c-1.6 0-3-.4-4.2-1M9.9 9.9a3 3 0 0 0 4.2 4.2M3 3l18 18"/></svg></button>
            </div>
        </div>

        <div class="staff-form-field">
            <label for="staff-password-confirmation-{{ $staff->u_id }}">ยืนยันรหัสผ่านใหม่</label>
            <div class="staff-input-wrap pw-wrap">
                <input id="staff-password-confirmation-{{ $staff->u_id }}" type="password" name="password_confirmation" placeholder="กรอกรหัสผ่านใหม่อีกครั้ง" required minlength="8" autocomplete="new-password">
                <button type="button" class="pw-toggle" data-toggle-password aria-label="แสดง/ซ่อนรหัสผ่าน"><svg class="eye-open" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-closed" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6.5 10-6.5c1.6 0 3 .4 4.2 1M22 12s-3.5 6.5-10 6.5c-1.6 0-3-.4-4.2-1M9.9 9.9a3 3 0 0 0 4.2 4.2M3 3l18 18"/></svg></button>
            </div>
        </div>

        <div class="staff-dialog-actions">
            <button type="button" class="staff-button staff-button--secondary" data-modal-close>ยกเลิก</button>
            <button type="submit" class="staff-button staff-button--primary">ยืนยัน</button>
        </div>
    </form>
</dialog>
