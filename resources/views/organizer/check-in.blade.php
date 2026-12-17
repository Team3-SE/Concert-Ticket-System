{{--
 * check-in.blade.php (Organizer)
 * ตรวจสอบสิทธิ์เข้างาน เลือกคอนเสิร์ต สแกนบัตร และดูประวัติการตรวจ
 * @Author 67160279 กนกพล แซ่ตั๊น
 * @Create Date 27/10/2569
 * @Update Date 04/12/2569 67160279 กนกพล แซ่ตั๊น
--}}
@extends('layouts.backoffice')

@section('title', 'ตรวจสอบสิทธิ์บัตรเข้างาน')
@section('body_class', 'page-organizer-check-in')

@section('content')
<div
  class="check-in-page"
  data-check-in
  data-scan-url="{{ $scanRoute }}"
  data-concert-id="{{ $selectedConcert?->c_id ?? '' }}">
  <header class="check-in-heading">
    <h1 class="bo-title">ตรวจสอบสิทธิ์บัตรเข้างาน</h1>

    @if($concerts->isNotEmpty())
      <div class="check-in-concert-picker" data-dropdown>
        <button
          type="button"
          class="check-in-concert-picker__button"
          aria-haspopup="true"
          aria-expanded="false"
          data-dropdown-toggle>
          <span class="check-in-concert-picker__selection">
            <span class="check-in-concert-picker__label">คอนเสิร์ตที่กำลังตรวจ</span>
            <span class="check-in-concert-picker__name">{{ $selectedConcert->name }}</span>
          </span>
          <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5"></path></svg>
        </button>

        <div class="check-in-concert-picker__menu" data-dropdown-menu hidden>
          @foreach($concerts as $concert)
            <a
              href="{{ $checkInRoute }}?concert_id={{ $concert->c_id }}"
              @class(['check-in-concert-picker__option', 'is-selected' => $selectedConcert->c_id === $concert->c_id])>
              <span class="check-in-concert-picker__option-name">{{ $concert->name }}</span>
              <span class="check-in-concert-picker__option-artist">{{ $concert->artist ?: 'ไม่ระบุศิลปิน' }}</span>
            </a>
          @endforeach
        </div>
      </div>
    @endif
  </header>

  @if($concerts->isEmpty())
    <section class="check-in-empty" role="status">
      <h2>ยังไม่มีคอนเสิร์ตสำหรับตรวจสอบ</h2>
      <p>
        @if(auth()->user()->role === \App\Models\AppUser::ROLE_STAFF)
          ยังไม่มีคอนเสิร์ตที่ได้รับมอบหมายและเปิดให้ตรวจสอบสิทธิ์
        @else
          ไม่มีคอนเสิร์ตในองค์กรที่เปิดจำหน่ายหรือปิดจำหน่ายและยังไม่เสร็จสิ้น
        @endif
      </p>
    </section>
  @else
    <section class="check-in-stats" aria-label="สถิติการเข้างาน">
      <article class="check-in-stat-card">
        <span>เข้างานแล้ว</span>
        <strong class="is-checked-in" data-check-in-stat="checked-in">{{ number_format($stats['checkedIn']) }}</strong>
      </article>
      <article class="check-in-stat-card">
        <span>ยังไม่เข้างาน</span>
        <strong class="is-not-checked-in" data-check-in-stat="not-checked-in">{{ number_format($stats['notCheckedIn']) }}</strong>
      </article>
      <article class="check-in-stat-card">
        <span>ตั๋วที่ขายได้</span>
        <strong data-check-in-stat="total">{{ number_format($stats['total']) }}</strong>
      </article>
    </section>

    <div class="check-in-columns">
      <section class="check-in-card check-in-scan-card" aria-labelledby="check-in-scan-title">
        <div class="check-in-scan-heading">
          <h2 id="check-in-scan-title">สแกน QR Code</h2>
          <button
            type="button"
            class="check-in-button check-in-camera-toggle"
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

        <div class="check-in-camera" data-check-in-camera>
          <video data-check-in-video autoplay muted playsinline aria-label="ภาพจากกล้องสำหรับสแกน QR Code" hidden></video>
          <div class="check-in-camera__placeholder" data-check-in-camera-placeholder>
            <span class="check-in-camera__frame" aria-hidden="true"></span>
            <p data-check-in-camera-message>กด “เปิดกล้อง” เพื่อเริ่มสแกน QR Code</p>
          </div>
        </div>

        <form class="check-in-manual-form" data-check-in-form>
          @csrf
          <label for="check-in-ticket-code">หมายเลข Ticket ID</label>
          <div class="check-in-manual-form__controls">
            <input
              id="check-in-ticket-code"
              name="ticket_code"
              type="text"
              inputmode="text"
              autocomplete="off"
              maxlength="500"
              placeholder="เช่น TKT-C000001-000001"
              required>
            <button type="submit" class="check-in-button check-in-button--primary check-in-submit-button" data-check-in-submit>
              ตรวจสอบ
            </button>
          </div>
        </form>

        <div class="check-in-result" data-check-in-result role="status" aria-live="polite" hidden>
          <strong data-check-in-result-title></strong>
          <p data-check-in-result-message></p>
        </div>
      </section>

      <section class="check-in-card check-in-history-card" aria-labelledby="check-in-history-title">
        <h2 id="check-in-history-title">ประวัติการสแกนล่าสุด</h2>

        <div class="check-in-table-card">
          <div class="check-in-table-wrap">
            <table class="check-in-table">
              <thead>
                <tr>
                  <th scope="col">เวลา</th>
                  <th scope="col">ชื่อ-นามสกุล</th>
                  <th scope="col">โซน / บัตร</th>
                  <th scope="col">สถานะ</th>
                </tr>
              </thead>
              <tbody data-check-in-history>
                @forelse($scanHistory as $log)
                  @php
                    $ticket = $log->ticket;
                    $booking = $ticket?->booking;
                    $zoneName = $booking?->zone_name_snapshot ?: $ticket?->zone?->name ?: 'ไม่ระบุโซน';
                    $seatName = $ticket?->seat_label_snapshot ?: $ticket?->seat?->label() ?: 'บัตรยืน';
                  @endphp
                  <tr @class(['is-fail' => ! $log->result]) data-check-in-history-row="{{ $log->tvl_id }}">
                    <td>{{ $log->validation_time?->format('H:i:s') }}</td>
                    <td>{{ $booking?->customer?->displayName() ?: 'ไม่ระบุชื่อ' }}</td>
                    <td>
                      <span>{{ $zoneName }}</span>
                      <small>{{ $seatName }}</small>
                    </td>
                    <td>
                      <span class="check-in-status {{ $log->result ? 'is-pass' : 'is-fail' }}">
                        {{ $log->result ? 'ผ่าน' : 'ไม่ผ่าน' }}
                      </span>
                    </td>
                  </tr>
                @empty
                  <tr data-check-in-history-empty>
                    <td colspan="4" class="check-in-table__empty">ยังไม่มีประวัติการสแกน</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>

          <div class="check-in-table-pagination">
            @include('partials.pagination', ['paginator' => $scanHistory, 'unit' => 'รายการ'])
          </div>
        </div>
      </section>
    </div>
  @endif
</div>
@endsection
