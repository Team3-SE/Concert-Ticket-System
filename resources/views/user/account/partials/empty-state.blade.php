{{--
 * empty-state.blade.php
 * หน้าว่างของหน้าบัญชีผู้ใช้ (ตั๋วของฉัน / ประวัติการสั่งซื้อ) แสดงโครงของจริงแบบจาง ๆ พร้อมข้อความและปุ่มไปเลือกคอนเสิร์ต
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 01/12/2569
 * @Update Date 01/12/2569 67160292 ธีรเมธ พลสาย
--}}
{{--
 * @include('user.account.partials.empty-state', ['variant' => 'ticket'|'order', 'title' => '...', 'text' => '...', 'cta' => '...'])
 * - variant = ticket แสดงการ์ดตั๋วจาง ๆ | order แสดงตารางคำสั่งซื้อจาง ๆ
--}}
<div class="acct-empty">
  <div class="acct-empty__ghost" aria-hidden="true">
    @if($variant === 'ticket')
      <div class="acct-empty__ticket">
        <span class="acct-empty__date"></span>
        <span class="acct-empty__lines">
          <i class="acct-empty__bar acct-empty__bar--title"></i>
          <i class="acct-empty__bar acct-empty__bar--meta"></i>
          <span class="acct-empty__tags"><i></i><i></i></span>
        </span>
        <span class="acct-empty__btn"></span>
      </div>
    @else
      <div class="acct-empty__table">
        <div class="acct-empty__row acct-empty__row--head"><i></i><i></i><i></i><i></i></div>
        <div class="acct-empty__row"><i></i><i></i><i></i><i class="is-accent"></i></div>
        <div class="acct-empty__row"><i></i><i></i><i></i><i></i></div>
      </div>
    @endif
  </div>

  <div class="acct-empty__body">
    <div class="acct-empty__text">
      <p class="acct-empty__title">{{ $title }}</p>
      <p class="acct-empty__desc">{{ $text }}</p>
    </div>
    <a class="acct-empty__cta" href="{{ url('/') }}">{{ $cta }}</a>
  </div>
</div>
