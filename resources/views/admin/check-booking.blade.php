{{-- 
 * check-booking.blade.php
 * หน้าตรวจสอบรายการจองและรายละเอียดการชำระเงินสำหรับ Admin
 * @Author 67160434 จิตฏิยากร โสภา
 * @Create Date 08/12/2569
 * @Update Date 08/12/2569 67160434 จิตฏิยากร โสภา
--}}
@extends('layouts.backoffice')

@section('title', 'ตรวจสอบการจอง')
@section('body_class', 'page-admin-check-booking')

@section('content')
  @php
    $statusClasses = [
      'paid' => 'check-booking__status--paid',
      'pending' => 'check-booking__status--pending',
      'failed' => 'check-booking__status--failed',
      'expired' => 'check-booking__status--expired',
    ];
    $selectedStatus = $filters['status'] ?? '';
    $firstPage = max(1, $bookings->currentPage() - 2);
    $lastPage = min($bookings->lastPage(), $bookings->currentPage() + 2);
  @endphp

  <div class="check-booking" data-check-booking>
    <h1 class="check-booking__title">ตรวจสอบการจอง</h1>

    <form class="check-booking__filters" method="GET" action="{{ route('admin.bookings.index') }}" data-filter-form>
      <label class="check-booking__search">
        <span class="check-booking__search-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 4.5 4.5"></path></svg>
        </span>
        <span class="sr-only">ค้นหาชื่องานคอนเสิร์ต รหัสการจอง และชื่อลูกค้า</span>
        <input
          type="search"
          name="search"
          value="{{ $filters['search'] ?? '' }}"
          placeholder="ค้นหาชื่องานคอนเสิร์ต รหัสการจอง และชื่อลูกค้า"
          autocomplete="off"
          data-search-input
        >
      </label>

      <div class="check-booking__filter" data-status-dropdown>
        <input type="hidden" name="status" value="{{ $selectedStatus }}" data-status-value>
        <button class="check-booking__filter-toggle" type="button" aria-haspopup="true" aria-expanded="false" data-status-toggle>
          <span data-status-label>{{ $statuses[$selectedStatus] ?? 'สถานะทั้งหมด' }}</span>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
        </button>
        <div class="check-booking__filter-menu" data-status-menu hidden>
          @foreach($statuses as $value => $label)
            <button type="button" data-status-option data-value="{{ $value }}">{{ $label }}</button>
          @endforeach
        </div>
      </div>
    </form>

    <section class="check-booking__table-card" aria-label="รายการจอง">
      <div class="check-booking__table-scroll">
        <table class="check-booking__table">
          <thead>
            <tr>
              <th scope="col">รหัสการจอง</th>
              <th scope="col">ลูกค้า</th>
              <th scope="col">งานคอนเสิร์ต</th>
              <th scope="col">สถานะการชำระเงิน</th>
              <th scope="col">รายละเอียด</th>
            </tr>
          </thead>
          <tbody>
            @forelse($bookings as $booking)
              <tr>
                <td class="check-booking__code"><strong>{{ $booking['code'] }}</strong></td>
                <td>{{ $booking['customer_name'] }}</td>
                <td class="check-booking__concert">
                  <strong>{{ $booking['organizer_name'] }}</strong>
                  <span>{{ $booking['concert_name'] }}</span>
                </td>
                <td>
                  <span class="check-booking__status {{ $statusClasses[$booking['status']] ?? '' }}">
                    {{ $booking['status_label'] }}
                  </span>
                </td>
                <td>
                  <button class="check-booking__details-button" type="button" data-modal-open="{{ $booking['id'] }}">ตรวจสอบ</button>
                </td>
              </tr>
            @empty
              <tr>
                <td class="check-booking__empty" colspan="5">ไม่พบรายการจอง</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>

      <footer class="check-booking__pagination">
        <p>แสดง {{ $bookings->firstItem() ?? 0 }} - {{ $bookings->lastItem() ?? 0 }} จากทั้งหมด <strong>{{ $bookings->total() }}</strong> รายการ</p>
        <nav class="check-booking__pages" aria-label="แบ่งหน้ารายการ">
          @if($bookings->onFirstPage())
            <span class="check-booking__page-control is-disabled" aria-disabled="true">« ก่อนหน้า</span>
          @else
            <a class="check-booking__page-control" href="{{ $bookings->previousPageUrl() }}">« ก่อนหน้า</a>
          @endif

          @for($page = $firstPage; $page <= $lastPage; $page++)
            <a
              class="check-booking__page-number {{ $page === $bookings->currentPage() ? 'is-current' : '' }}"
              href="{{ $bookings->url($page) }}"
              @if($page === $bookings->currentPage()) aria-current="page" @endif
            >{{ $page }}</a>
          @endfor

          @if($bookings->hasMorePages())
            <a class="check-booking__page-control" href="{{ $bookings->nextPageUrl() }}">ถัดไป »</a>
          @else
            <span class="check-booking__page-control is-disabled" aria-disabled="true">ถัดไป »</span>
          @endif
        </nav>
      </footer>
    </section>

    @foreach($bookings as $booking)
      <div class="check-booking__modal-backdrop" data-booking-modal="{{ $booking['id'] }}" hidden>
        <section class="check-booking__modal" role="dialog" aria-modal="true" aria-labelledby="booking-modal-title-{{ $booking['id'] }}" tabindex="-1">
          <header class="check-booking__modal-header">
            <div class="check-booking__modal-heading">
              <div class="check-booking__modal-title-row">
                <h2 id="booking-modal-title-{{ $booking['id'] }}">{{ $booking['code'] }}</h2>
                <span class="check-booking__status {{ $statusClasses[$booking['status']] ?? '' }}">{{ $booking['status_label'] }}</span>
              </div>
              <p>{{ $booking['organizer_name'] }} · {{ $booking['concert_name'] }}</p>
            </div>
            <button class="check-booking__modal-close" type="button" aria-label="ปิดรายละเอียด" data-modal-close>×</button>
          </header>

          <div class="check-booking__modal-body">
            <section class="check-booking__detail-section" aria-labelledby="booking-customer-{{ $booking['id'] }}">
              <h3 id="booking-customer-{{ $booking['id'] }}">ข้อมูลผู้จอง</h3>
              <div class="check-booking__detail-card">
                <dl class="check-booking__details">
                  <dt>ชื่อลูกค้า:</dt><dd>{{ $booking['customer_name'] }}</dd>
                  <dt>อีเมล:</dt><dd>{{ $booking['customer_email'] }}</dd>
                  <dt>เบอร์โทรศัพท์:</dt><dd>{{ $booking['customer_phone'] }}</dd>
                </dl>
              </div>
            </section>

            <section class="check-booking__detail-section" aria-labelledby="booking-payment-{{ $booking['id'] }}">
              <h3 id="booking-payment-{{ $booking['id'] }}">รายละเอียดการจอง</h3>
              <div class="check-booking__detail-card">
                <dl class="check-booking__details">
                  <dt>ที่นั่ง:</dt><dd>{{ $booking['seat_description'] }}</dd>
                  <dt>ยอดชำระ:</dt><dd>{{ $booking['amount'] }}</dd>
                  <dt>ช่องทางชำระเงิน:</dt><dd>{{ $booking['payment_method'] }}</dd>
                  <dt>สถานะการเงิน:</dt>
                  <dd><span class="check-booking__status {{ $statusClasses[$booking['status']] ?? '' }}">{{ $booking['status_label'] }}</span></dd>
                  <dt>วันที่ทำรายการ:</dt><dd>{{ $booking['booking_date'] }}</dd>
                </dl>
              </div>
            </section>

            <section class="check-booking__audit-section" aria-labelledby="booking-audit-{{ $booking['id'] }}">
              <h3 id="booking-audit-{{ $booking['id'] }}">ประวัติการทำรายการ (Audit Log)</h3>
              <div class="check-booking__audit-entry">
                <span class="check-booking__audit-dot" aria-hidden="true"></span>
                <div class="check-booking__audit-heading">
                  <strong>สร้างรายการจอง</strong>
                  <time>{{ $booking['booking_date'] }}</time>
                </div>
                <p>โดย: ระบบ</p>
                <div class="check-booking__audit-note">{{ $booking['audit_note'] }}</div>
              </div>
            </section>
          </div>
        </section>
      </div>
    @endforeach
  </div>
@endsection
