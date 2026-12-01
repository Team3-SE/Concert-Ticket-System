{{--
 * empty-state.blade.php
 * หน้าว่างของหน้าบัญชีผู้ใช้ (ตั๋วของฉัน / ประวัติการสั่งซื้อ) ภาพวาดเส้น ข้อความ และปุ่มไปเลือกคอนเสิร์ต
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 01/12/2569
 * @Update Date 01/12/2569 67160292 ธีรเมธ พลสาย
--}}
{{--
 * @include('user.account.partials.empty-state', ['variant' => 'ticket'|'order', 'title' => '...', 'text' => '...', 'cta' => '...'])
 * - variant = ticket ภาพตั๋ว | order ภาพใบเสร็จ
--}}
<div class="acct-empty">
  @if($variant === 'ticket')
    <svg class="acct-empty__art acct-empty__art--ticket" width="176" height="80" viewBox="0 0 220 100" fill="none" aria-hidden="true">
      <rect x="2" y="2" width="216" height="96" rx="12" fill="#fff" stroke="#0b2f63" stroke-width="3"/>
      <rect x="22" y="26" width="90" height="10" rx="5" fill="#dfe5f2"/>
      <rect x="22" y="46" width="60" height="8" rx="4" fill="#dfe5f2"/>
      <rect x="22" y="66" width="76" height="8" rx="4" fill="#dfe5f2"/>
      <line x1="150" y1="14" x2="150" y2="86" stroke="#0b2f63" stroke-width="2.5" stroke-dasharray="4 6" stroke-linecap="round"/>
      <circle cx="185" cy="50" r="14" fill="#f7941d"/>
    </svg>
  @else
    <svg class="acct-empty__art acct-empty__art--order" width="132" height="84" viewBox="0 0 165 105" fill="none" aria-hidden="true">
      <path d="M14 4h137a10 10 0 0 1 10 10v77l-12-7-12 7-12-7-12 7-12-7-12 7-12-7-12 7-12-7-12 7-12-7-12 7V14A10 10 0 0 1 14 4z" fill="#fff" stroke="#0b2f63" stroke-width="3" stroke-linejoin="round"/>
      <rect x="26" y="22" width="60" height="9" rx="4.5" fill="#dfe5f2"/>
      <rect x="26" y="42" width="112" height="7" rx="3.5" fill="#dfe5f2"/>
      <rect x="26" y="58" width="96" height="7" rx="3.5" fill="#dfe5f2"/>
      <circle cx="132" cy="26" r="7" fill="#f7941d"/>
    </svg>
  @endif

  <p class="acct-empty__title">{{ $title }}</p>
  <p class="acct-empty__desc">{{ $text }}</p>
  <a class="acct-empty__cta" href="{{ url('/') }}">{{ $cta }}</a>
</div>
