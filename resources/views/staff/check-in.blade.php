{{--
 * check-in.blade.php (Staff)
 * หน้าตรวจสอบสิทธิ์เข้างานสำหรับเจ้าหน้าที่ ออกแบบ Mobile First
 * @Author 67160279 กนกพล แซ่ตั๊น
 * @Create Date 27/10/2569
 * @Update Date 25/12/2569 67160292 ธีรเมธ พลสาย
--}}
@extends('layouts.staff')

@section('title', 'ตรวจสอบสิทธิ์บัตรเข้างาน')
@section('body_class', 'page-staff-check-in')

@section('content')
<div
  class="staff-check-in-page"
  data-check-in
  data-scan-url="{{ $scanRoute }}"
  data-concert-id="{{ $selectedConcert?->c_id ?? '' }}">
  @if($concerts->isNotEmpty())
    <div class="staff-check-in-concert-picker" data-dropdown>
      <button
        type="button"
        class="staff-check-in-concert-picker__button"
        aria-haspopup="true"
        aria-expanded="false"
        data-dropdown-toggle>
        <span class="staff-check-in-concert-picker__selection">
          <span class="staff-check-in-concert-picker__label">คอนเสิร์ตที่กำลังตรวจ</span>
          <span class="staff-check-in-concert-picker__name">{{ $selectedConcert->name }}</span>
        </span>
        <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5"></path></svg>
      </button>

      <div class="staff-check-in-concert-picker__menu" data-dropdown-menu hidden>
        @foreach($concerts as $concert)
          <a
            href="{{ $checkInRoute }}?concert_id={{ $concert->c_id }}"
            @class(['staff-check-in-concert-picker__option', 'is-selected' => $selectedConcert->c_id === $concert->c_id])>
            <span>{{ $concert->name }}</span>
            <small>{{ $concert->artist ?: 'ไม่ระบุศิลปิน' }}</small>
          </a>
        @endforeach
      </div>
    </div>

    <section class="staff-check-in-stats" aria-label="สถิติการเข้างาน">
      <article class="staff-check-in-stat">
        <span>เข้างานแล้ว</span>
        <strong class="is-checked-in" data-check-in-stat="checked-in">{{ number_format($stats['checkedIn']) }}</strong>
      </article>
      <article class="staff-check-in-stat">
        <span>ยังไม่เข้างาน</span>
        <strong class="is-not-checked-in" data-check-in-stat="not-checked-in">{{ number_format($stats['notCheckedIn']) }}</strong>
      </article>
      <article class="staff-check-in-stat">
        <span>ตั๋วทั้งหมด</span>
        <strong data-check-in-stat="total">{{ number_format($stats['total']) }}</strong>
      </article>
    </section>

    <section class="staff-check-in-scanner" aria-labelledby="staff-check-in-scan-title">
      <div class="staff-check-in-scanner__heading">
        <h1 id="staff-check-in-scan-title">สแกน QR Code</h1>
      </div>
      <div class="staff-check-in-camera" data-check-in-camera>
        <video data-check-in-video autoplay muted playsinline aria-label="ภาพจากกล้องสำหรับสแกน QR Code" hidden></video>
        <div class="staff-check-in-camera__placeholder" data-check-in-camera-placeholder>
          <span class="staff-check-in-camera__frame" aria-hidden="true"></span>
          <p data-check-in-camera-message>วาง QR Code ในกรอบ</p>
        </div>
        <button
          type="button"
          class="staff-check-in-camera__toggle"
          data-check-in-camera-toggle
          aria-label="เปิดกล้อง"
          aria-pressed="false"
          title="เปิดกล้อง">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M4 7.5h3l1.5-2h7l1.5 2h3A1.5 1.5 0 0 1 21.5 9v9a1.5 1.5 0 0 1-1.5 1.5H4A1.5 1.5 0 0 1 2.5 18V9A1.5 1.5 0 0 1 4 7.5Z"></path>
            <circle cx="12" cy="13.5" r="3.5"></circle>
          </svg>
        </button>
      </div>
    </section>

    <section class="staff-check-in-history" aria-labelledby="staff-check-in-history-title">
      <h2 id="staff-check-in-history-title">ประวัติการสแกนล่าสุด</h2>
      <div class="staff-check-in-history__list" data-check-in-history data-check-in-compact-history>
        @forelse($scanHistory as $log)
          @php
            $ticket = $log->ticket;
            $booking = $ticket?->booking;
            $zoneName = $booking?->zone_name_snapshot ?: $ticket?->zone?->name ?: 'ไม่ระบุโซน';
            $seatName = $ticket?->seat_label_snapshot ?: $ticket?->seat?->label() ?: 'บัตรยืน';
          @endphp
          <article @class(['staff-check-in-history__row', 'is-fail' => ! $log->result]) data-check-in-history-row="{{ $log->tvl_id }}">
            <time class="staff-check-in-history__time">{{ $log->validation_time?->format('H:i') }}</time>
            <div class="staff-check-in-history__details">
              <strong>{{ $booking?->customer?->displayName() ?: 'ไม่ระบุชื่อ' }}</strong>
              <span>{{ $zoneName }} {{ $seatName }}</span>
            </div>
            <span class="staff-check-in-status {{ $log->result ? 'is-pass' : 'is-fail' }}">
              {{ $log->result ? 'ผ่าน' : 'ไม่ผ่าน' }}
            </span>
          </article>
        @empty
          <p class="staff-check-in-history__empty" data-check-in-history-empty>ยังไม่มีประวัติการสแกน</p>
        @endforelse
        {{-- ยังไม่มีประวัติ = ไม่ต้องแสดงตัวแบ่งหน้า (ไม่งั้นขึ้น "ไม่มีรายการสแกน" ซ้ำกับข้อความด้านบน) --}}
        @if($scanHistory->total() > 0)
          <div class="staff-check-in-pagination">
            @include('partials.pagination', ['paginator' => $scanHistory, 'unit' => 'รายการสแกน'])
          </div>
        @endif
      </div>
    </section>
  @else
    <section class="staff-check-in-empty" role="status">
      <h1>ยังไม่มีคอนเสิร์ตสำหรับตรวจสอบ</h1>
      <p>ยังไม่มีคอนเสิร์ตที่ได้รับมอบหมายและเปิดให้ตรวจสอบสิทธิ์</p>
    </section>
  @endif

  @if($concerts->isNotEmpty())
    <form class="staff-check-in-manual" data-check-in-form>
      @csrf
      <label class="sr-only" for="staff-check-in-ticket-code">รหัสตั๋ว</label>
      <input
        id="staff-check-in-ticket-code"
        name="ticket_code"
        type="text"
        inputmode="text"
        autocomplete="off"
        maxlength="500"
        placeholder="พิมพ์รหัสตั๋วถ้าสแกนไม่ได้"
        required>
      <button type="submit" class="staff-check-in-manual__submit" data-check-in-submit>ตรวจ</button>
    </form>

    <div class="staff-check-in-result" data-check-in-result role="status" aria-live="polite" hidden>
      <strong data-check-in-result-title></strong>
      <p data-check-in-result-message></p>
    </div>
  @endif
</div>
@endsection
