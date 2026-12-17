{{--
 * concert-picker.blade.php
 * ปุ่ม "เลือกคอนเสิร์ต:" มุมขวาบนของหน้ารายการผู้ซื้อตั๋ว เมนูแต่ละรายการมี 2 บรรทัด (ชื่อคอนเสิร์ต + ศิลปิน)
 * @Author 67160141 พรไพลิน ศรีภา
 * @Create Date 09/12/2569
 * @Update Date 09/12/2569 67160141 พรไพลิน ศรีภา
--}}
{{--
 * แต่ละรายการเป็นลิงก์ ?concert_id= (เปลี่ยนคอนเสิร์ตแล้วล้างตัวกรองเดิม) ใช้ data-dropdown และคลาส .bo-select* กลาง
 * ใช้กับ : organizer/buyers/index.blade.php ($concerts, $selectedConcert)
--}}
<div class="buyers-concert-picker">
  <span class="buyers-concert-picker__caption" id="buyersConcertPickerCaption">เลือกคอนเสิร์ต:</span>

  @if(collect($concerts)->isEmpty())
    <span class="bo-select__toggle buyers-concert-picker__toggle is-empty">ยังไม่มีคอนเสิร์ตที่เปิดจำหน่าย</span>
  @else
    <div class="bo-select buyers-concert-picker__select" data-dropdown>
      <button class="bo-select__toggle buyers-concert-picker__toggle" type="button" data-dropdown-toggle
              aria-haspopup="true" aria-expanded="false" aria-describedby="buyersConcertPickerCaption">
        <span class="bo-select__label">{{ $selectedConcert['name'] ?? 'เลือกคอนเสิร์ต' }}</span>
        <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5"></path></svg>
      </button>
      <div class="bo-select__menu buyers-concert-picker__menu" data-dropdown-menu hidden>
        @foreach($concerts as $concert)
          <a href="{{ route('organizer.buyers.index', ['concert_id' => $concert['id']]) }}"
             @class(['bo-select__option', 'buyers-concert-picker__option', 'is-selected' => ($selectedConcert['id'] ?? null) === $concert['id']])
             @if(($selectedConcert['id'] ?? null) === $concert['id']) aria-current="true" @endif>
            <strong>{{ $concert['name'] }}</strong>
            <span>{{ $concert['artist'] ?: 'ไม่ระบุศิลปิน' }}</span>
          </a>
        @endforeach
      </div>
    </div>
  @endif
</div>
