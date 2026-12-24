{{--
 * flash-alert.blade.php
 * ข้อความแจ้งผลหลังทำรายการ (Toast การ์ดขาว) ลอยมุมขวาบนใต้แถบด้านบน ใช้ใน layouts/backoffice และ layouts/user-account
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 25/12/2569
--}}
{{--
 * Controller ส่งข้อความผ่าน session:
 *   ->with('status', '...') หรือ ->with('success', '...')  = สำเร็จ (สีเขียว) วงแหวนนับถอยหลัง 4 วินาทีแล้วหายเอง (เอาเมาส์ชี้ = หยุดนับ)
 *   ->with('error', '...')                                 = ผิดพลาด (สีแดง) ค้างไว้จนกดปิด
 * CSS: resources/css/shared/flash-alert.css  JS: resources/js/shared/flash-alert.js
--}}
@if(session('status') || session('success') || session('error'))
  <div class="flash-stack" data-flash-stack>
    @if(session('status') || session('success'))
      <div class="flash-toast flash-toast--success" role="status" data-flash data-flash-autoclose>
        <span class="flash-toast__icon" aria-hidden="true">
          <svg class="flash-toast__ring" viewBox="0 0 36 36">
            <circle class="flash-toast__ring-track" cx="18" cy="18" r="16"></circle>
            <circle class="flash-toast__ring-progress" cx="18" cy="18" r="16" pathLength="100" data-flash-timer></circle>
          </svg>
          <svg class="flash-toast__glyph" viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"></path></svg>
        </span>
        <div class="flash-toast__body">
          <p class="flash-toast__title">ดำเนินการสำเร็จ</p>
          <p class="flash-toast__message">{{ session('status') ?? session('success') }}</p>
        </div>
        <button type="button" class="flash-toast__close" aria-label="ปิดข้อความ" data-flash-close>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"></path></svg>
        </button>
      </div>
    @endif

    @if(session('error'))
      <div class="flash-toast flash-toast--error" role="alert" data-flash>
        <span class="flash-toast__icon" aria-hidden="true">
          <svg class="flash-toast__ring" viewBox="0 0 36 36">
            <circle class="flash-toast__ring-track" cx="18" cy="18" r="16"></circle>
          </svg>
          <svg class="flash-toast__glyph" viewBox="0 0 24 24"><path d="M7 7l10 10M17 7 7 17"></path></svg>
        </span>
        <div class="flash-toast__body">
          <p class="flash-toast__title">เกิดข้อผิดพลาด</p>
          <p class="flash-toast__message">{{ session('error') }}</p>
        </div>
        <button type="button" class="flash-toast__close" aria-label="ปิดข้อความ" data-flash-close>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"></path></svg>
        </button>
      </div>
    @endif
  </div>
@endif
