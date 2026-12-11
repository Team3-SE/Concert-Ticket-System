{{--
 * reissue-modal.blade.php
 * popup ออกตั๋วใหม่ / เปลี่ยนที่นั่งของหน้ารายการผู้ซื้อตั๋ว: ข้อมูลผู้ซื้อ, dropdown โซน, ผังที่นั่ง และกล่องสรุปที่นั่งเดิม → ที่นั่งใหม่
 * @Author 67160141 พรไพลิน ศรีภา
 * @Create Date 09/12/2569
 * @Update Date 10/12/2569 67160141 พรไพลิน ศรีภา
--}}
{{--
 * ตั๋วโซนยืน: ซ่อนผังและ dropdown โซน แสดงกล่องคำอธิบายแทน (ออกเลขตั๋ว + QR ใหม่อย่างเดียว)
 * ข้อมูลทั้งหมดใส่ด้วย js/organizer/buyers.js หลัง fetch organizer.buyers.tickets.seat-map
 * ใช้กับ : organizer/buyers/index.blade.php
--}}
@component('partials.backoffice.modal', ['id' => 'reissueModal', 'class' => 'bo-modal--wide buyers-reissue'])
  @slot('header')
    <div class="buyers-reissue__heading">
      <h2 class="bo-modal__title" id="reissueModal-title">ออกตั๋วใหม่ / เปลี่ยนที่นั่ง</h2>
      <p class="buyers-reissue__codes">
        Order <span data-reissue-field="order_code">-</span>
        <span aria-hidden="true">·</span>
        Ticket <span data-reissue-field="ticket_code">-</span>
      </p>
    </div>

    <div class="bo-select buyers-reissue__zone" data-dropdown data-select data-reissue-zone>
      <input type="hidden" value="" data-select-input>
      <button class="bo-select__toggle" type="button" data-dropdown-toggle aria-haspopup="listbox" aria-expanded="false" aria-label="เลือกโซน">
        <span class="bo-select__value">
          <span class="bo-select__swatch" data-reissue-zone-swatch aria-hidden="true"></span>
          <span class="bo-select__label" data-select-label>โซน</span>
        </span>
        <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5"></path></svg>
      </button>
      <div class="bo-select__menu" role="listbox" data-dropdown-menu data-reissue-zone-options hidden></div>
    </div>
  @endslot

  <dl class="buyers-reissue__info">
    <div class="buyers-reissue__info-item">
      <dt>ผู้ซื้อ</dt>
      <dd data-reissue-field="buyer_name">-</dd>
    </div>
    <div class="buyers-reissue__info-item">
      <dt>เบอร์ติดต่อ</dt>
      <dd data-reissue-field="buyer_phone">-</dd>
    </div>
    <div class="buyers-reissue__info-item">
      <dt>ที่นั่งปัจจุบัน</dt>
      <dd class="buyers-reissue__current-seat">
        <span class="buyers-reissue__zone-tag" data-reissue-field="zone_name" data-reissue-zone-tag>-</span>
        <span data-reissue-field="seat_label">-</span>
      </dd>
    </div>
    <div class="buyers-reissue__info-item">
      <dt>สถานะการชำระเงิน</dt>
      <dd class="buyers-reissue__paid" data-reissue-field="payment_status">-</dd>
    </div>
  </dl>

  <div class="buyers-reissue__map" data-reissue-map>
    @include('partials.backoffice.seat-map', ['id' => 'reissueSeatMap', 'selectable' => true, 'stage' => false])
    {{-- โซนที่ราคาไม่เท่าตั๋วเดิม: ดูผังได้อย่างเดียว (buyers.js เปิด/ปิด) --}}
    <p class="buyers-reissue__notice" role="status" data-reissue-zone-notice hidden>โซนนี้ราคาไม่เท่ากับตั๋วเดิม ดูผังที่นั่งได้อย่างเดียว ย้ายที่นั่งมาโซนนี้ไม่ได้</p>
  </div>

  {{-- ตั๋วโซนยืน: ไม่มีผังที่นั่ง ออกเลขตั๋ว + QR ใหม่อย่างเดียว (buyers.js สลับแสดงแทนผัง) --}}
  <div class="buyers-reissue__standing" data-reissue-standing hidden>
    <span class="buyers-reissue__standing-icon" aria-hidden="true">i</span>
    <div>
      <strong>ตั๋วโซนยืนไม่มีที่นั่งให้เลือก</strong>
      <p>ระบบจะออกเลขตั๋วและ QR Code ใหม่ให้ในโซนเดิม ตั๋วใบเดิมจะใช้เข้างานไม่ได้อีก (ใช้กรณีตั๋วหายหรือ QR Code หลุด)</p>
    </div>
  </div>

  <p class="buyers-reissue__error" role="alert" data-reissue-error hidden></p>

  <section class="buyers-reissue__summary" aria-label="สรุปการเลือกที่นั่ง">
    <h3>สรุปการเลือกที่นั่ง</h3>
    <div class="buyers-reissue__summary-row">
      <div class="buyers-reissue__seat buyers-reissue__seat--old">
        ที่นั่งเดิม <span data-reissue-field="seat_text">-</span>
      </div>
      <span class="buyers-reissue__arrow" aria-hidden="true">→</span>
      <div class="buyers-reissue__seat buyers-reissue__seat--new">
        <span data-reissue-new-label>ที่นั่งใหม่</span> <span data-reissue-new-seat>ยังไม่ได้เลือก</span>
      </div>
    </div>
  </section>

  @slot('footer')
    <button class="bo-btn bo-btn--secondary" type="button" data-modal-close>ย้อนกลับ</button>
    <button class="bo-btn bo-btn--primary" type="button" data-reissue-submit disabled>ยืนยัน</button>
  @endslot
@endcomponent
