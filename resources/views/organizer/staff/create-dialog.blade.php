{{--
 * create-dialog.blade.php
 * popup เพิ่มบัญชี Staff (ชื่อผู้ใช้ รหัสผ่าน ยืนยันรหัสผ่าน) ส่งไป organizer.staff.store
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 21/12/2569
--}}
{{--
 * เปิดด้วยปุ่ม data-modal-open="staffCreateDialog" (backoffice/modal.js)
 * ถ้าบันทึกไม่ผ่าน error อยู่ใน error bag staffCreate (StoreStaffRequest) และ staff.js เปิด popup ค้างไว้ (data-open-on-load)
--}}
<dialog
    id="staffCreateDialog"
    class="staff-dialog staff-create-dialog"
    data-open-on-load="{{ $errors->staffCreate->any() ? 'true' : 'false' }}"
    aria-labelledby="staff-create-title"
>
    <div class="staff-dialog-heading">
        <div>
            <p class="staff-dialog-eyebrow">STAFF ACCESS</p>
            <h2 id="staff-create-title">เพิ่มบัญชี Staff</h2>
        </div>
        <button type="button" class="staff-dialog-close" aria-label="ปิดหน้าต่าง" data-modal-close>&times;</button>
    </div>

    @if($errors->staffCreate->any())
        <div class="staff-form-errors" role="alert">
            @foreach($errors->staffCreate->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form class="staff-dialog-form" method="POST" action="{{ route('organizer.staff.store') }}">
        @csrf
        <div class="staff-form-field">
            <label for="staff-username">ชื่อผู้ใช้</label>
            <div class="staff-input-wrap">
                <input id="staff-username" type="text" name="username" value="{{ old('username') }}" placeholder="เช่น staff_praew" autocomplete="username" required>
            </div>
        </div>
        <div class="staff-form-field">
            <label for="staff-password">รหัสผ่าน</label>
            <div class="staff-input-wrap pw-wrap">
                <input id="staff-password" type="password" name="password" placeholder="อย่างน้อย 8 ตัวอักษร" required minlength="8" autocomplete="new-password">
                <button type="button" class="pw-toggle" data-toggle-password aria-label="แสดง/ซ่อนรหัสผ่าน"><svg class="eye-open" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-closed" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6.5 10-6.5c1.6 0 3 .4 4.2 1M22 12s-3.5 6.5-10 6.5c-1.6 0-3-.4-4.2-1M9.9 9.9a3 3 0 0 0 4.2 4.2M3 3l18 18"/></svg></button>
            </div>
            <ul class="staff-password-hints">
                <li>รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร</li>
                <li>รหัสผ่านต้องมีตัวอักษรภาษาอังกฤษพิมพ์เล็ก พิมพ์ใหญ่ และตัวเลข</li>
            </ul>
        </div>
        <div class="staff-form-field">
            <label for="staff-password-confirmation">ยืนยันรหัสผ่าน</label>
            <div class="staff-input-wrap pw-wrap">
                <input id="staff-password-confirmation" type="password" name="password_confirmation" placeholder="กรอกรหัสผ่านอีกครั้ง" required minlength="8" autocomplete="new-password">
                <button type="button" class="pw-toggle" data-toggle-password aria-label="แสดง/ซ่อนรหัสผ่าน"><svg class="eye-open" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-closed" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6.5 10-6.5c1.6 0 3 .4 4.2 1M22 12s-3.5 6.5-10 6.5c-1.6 0-3-.4-4.2-1M9.9 9.9a3 3 0 0 0 4.2 4.2M3 3l18 18"/></svg></button>
            </div>
        </div>
        <div class="staff-dialog-actions">
            <button type="button" class="staff-button staff-button--secondary" data-modal-close>ยกเลิก</button>
            <button type="submit" class="staff-button staff-button--primary">บันทึก</button>
        </div>
    </form>
</dialog>
