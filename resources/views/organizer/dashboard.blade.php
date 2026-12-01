{{--
 * dashboard.blade.php (Organizer)
 * แผงควบคุม: รายงานภาพรวมการขาย – หน้าแรกของ Organizer หลัง login
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 27/10/2569
 * @Update Date 01/12/2569 67160434 จิตฏิยากร โสภา
--}}
@extends('layouts.backoffice')

@section('title', 'แผงควบคุม')
@section('body_class', 'page-organizer-dashboard')

@section('content')
<div class="organizer-dashboard" data-organizer-dashboard>
  <div class="dashboard-heading-row">
    <h1 class="dashboard-title">รายงานภาพรวมการขาย</h1>

    <form class="dashboard-filter" method="GET" action="{{ route('organizer.dashboard') }}">
      <label for="dashboard-view">มุมมอง:</label>
      <div class="dashboard-custom-dropdown" data-dashboard-dropdown data-input-name="view" data-selected-value="{{ $viewMode }}">
        <input type="hidden" name="view" value="{{ $viewMode }}">
        <button class="dashboard-dropdown-button" type="button" aria-haspopup="listbox" aria-expanded="false" data-dashboard-dropdown-button>
          <span>{{ $viewMode === 'month' ? 'รายเดือน (Month)' : 'รายปี (Year)' }}</span>
          <span class="dashboard-dropdown-arrow" aria-hidden="true"></span>
        </button>
        <div class="dashboard-dropdown-menu" role="listbox" hidden data-dashboard-dropdown-menu>
          <button type="button" role="option" data-dashboard-option data-value="month" @if($viewMode === 'month') aria-selected="true" @endif>รายเดือน (Month)</button>
          <button type="button" role="option" data-dashboard-option data-value="year" @if($viewMode === 'year') aria-selected="true" @endif>รายปี (Year)</button>
        </div>
      </div>

      <span class="dashboard-period-label">ช่วงเวลา:</span>
      @if($viewMode === 'month')
        <div class="dashboard-custom-dropdown" data-dashboard-dropdown data-input-name="month" data-selected-value="{{ $selectedMonth }}">
          <input type="hidden" name="month" value="{{ $selectedMonth }}">
          <button class="dashboard-dropdown-button" type="button" aria-haspopup="listbox" aria-expanded="false" data-dashboard-dropdown-button>
            <span>{{ $monthNames[$selectedMonth] }}</span>
            <span class="dashboard-dropdown-arrow" aria-hidden="true"></span>
          </button>
          <div class="dashboard-dropdown-menu dashboard-dropdown-menu--month" role="listbox" hidden data-dashboard-dropdown-menu>
          @foreach($monthNames as $monthNumber => $monthName)
            <button type="button" role="option" data-dashboard-option data-value="{{ $monthNumber }}" @if((int) $monthNumber === (int) $selectedMonth) aria-selected="true" @endif>{{ $monthName }}</button>
          @endforeach
          </div>
        </div>
      @endif

      <div class="dashboard-custom-dropdown" data-dashboard-dropdown data-input-name="year" data-selected-value="{{ $selectedYear }}">
        <input type="hidden" name="year" value="{{ $selectedYear }}">
        <button class="dashboard-dropdown-button" type="button" aria-haspopup="listbox" aria-expanded="false" data-dashboard-dropdown-button>
          <span>ปี {{ $selectedYear }}</span>
          <span class="dashboard-dropdown-arrow" aria-hidden="true"></span>
        </button>
        <div class="dashboard-dropdown-menu dashboard-dropdown-menu--year" role="listbox" hidden data-dashboard-dropdown-menu>
        @foreach($availableYears as $buddhistYear)
          <button type="button" role="option" data-dashboard-option data-value="{{ $buddhistYear }}" @if((int) $buddhistYear === (int) $selectedYear) aria-selected="true" @endif>ปี {{ $buddhistYear }}</button>
        @endforeach
        </div>
      </div>
    </form>
  </div>

  <section class="dashboard-kpi-grid" aria-label="สรุปข้อมูลการขาย">
    <article class="dashboard-kpi-card">
      <h2>ยอดขายตั๋วรวมทั้งหมด</h2>
      <strong>{{ number_format((float) $periodRevenue, 0) }} บาท</strong>
      @if($viewMode === 'month')
        @if($growthPercent < 0)
          <span class="dashboard-kpi-status is-negative">▼ {{ number_format($growthPercent, 1) }}% จากเดือนที่แล้ว</span>
        @else
          <span class="dashboard-kpi-status is-positive">▲ +{{ number_format($growthPercent, 1) }}% จากเดือนที่แล้ว</span>
        @endif
      @else
        <span class="dashboard-kpi-status is-positive">▲ ภาพรวมรายได้ตลอดปี</span>
      @endif
    </article>

    <article class="dashboard-kpi-card">
      <h2>ตั๋วขายสำเร็จ / จำนวนทั้งหมด</h2>
      <strong>{{ number_format($ticketSoldCount) }} / {{ number_format($ticketCapacity) }}</strong>
      <span class="dashboard-kpi-status is-positive">อัตราการขาย {{ number_format($salesPercent, 1) }}%</span>
    </article>

    <article class="dashboard-kpi-card">
      <h2>{{ $viewMode === 'month' ? 'การจองหลุด (หมดเวลาชำระ)' : 'การจองหลุดรวม' }}</h2>
      <strong class="is-expired">{{ number_format($expiredBookingCount) }} ใบ</strong>
      <span class="dashboard-kpi-status is-expired">คิดเป็น {{ number_format($expiredPercent, 1) }}% ของยอดจอง</span>
    </article>

    <article class="dashboard-kpi-card">
      <h2>จำนวนคอนเสิร์ตทั้งหมด</h2>
      <strong>{{ number_format($concertCount) }} งาน</strong>
      <span class="dashboard-kpi-status is-active">● {{ number_format($activeConcertCount) }} งานกำลังเปิดขาย</span>
    </article>
  </section>

  <section class="dashboard-chart-card">
    @if($viewMode === 'month')
      <h2>ยอดรายได้รายวัน ({{ count($chartData) }} วัน - {{ $monthNames[$selectedMonth] }} {{ $selectedYear }})</h2>
    @else
      <h2>ยอดรายได้รายเดือน (ประจำปี {{ $selectedYear }})</h2>
    @endif

    <div class="dashboard-chart" role="img" aria-label="กราฟแสดงยอดรายได้">
      <div class="dashboard-chart-axis" aria-hidden="true">
        @foreach(array_reverse($chartAxisLevels) as $axisLevel)
          <span>{{ $axisLevel === 0 ? '0' : rtrim(rtrim(number_format($axisLevel / 1000, 1, '.', ''), '0'), '.') . 'k' }}</span>
        @endforeach
      </div>

      <div class="dashboard-chart-plot">
        <div class="dashboard-chart-grid" aria-hidden="true">
          @foreach($chartAxisLevels as $axisLevel)
            @php
              $gridPosition = $chartAxisMaximum > 0 ? (($axisLevel / $chartAxisMaximum) * 100) : 0;
            @endphp
            <span class="{{ $axisLevel === 0 ? 'is-baseline' : '' }}" style="bottom: {{ number_format($gridPosition, 2) }}%"></span>
          @endforeach
        </div>

        <div class="dashboard-chart-bars {{ $viewMode === 'year' ? 'is-year' : '' }}">
          @foreach($chartData as $chartIndex => $chartValue)
            @php
              $barHeight = $chartAxisMaximum > 0 ? (($chartValue / $chartAxisMaximum) * 100) : 0;
              $chartLabel = $viewMode === 'month'
                ? (string) $chartIndex
                : mb_substr(['', 'ม.ค', 'ก.พ', 'มี.ค', 'เม.ย', 'พ.ค', 'มิ.ย', 'ก.ค', 'ส.ค', 'ก.ย', 'ต.ค', 'พ.ย', 'ธ.ค'][$chartIndex], 0);
              $shortValue = $chartValue >= 1000
                ? rtrim(rtrim(number_format($chartValue / 1000, 1, '.', ''), '0'), '.') . 'k'
                : number_format($chartValue, 0);
            @endphp
            <div class="dashboard-chart-column" title="{{ number_format($chartValue, 0) }} บาท">
              @if($chartValue > 0)
                <span class="dashboard-chart-value" style="bottom: calc({{ number_format($barHeight, 2) }}% + 8px)">{{ $shortValue }}</span>
                <div class="dashboard-chart-bar" style="height: {{ number_format($barHeight, 2) }}%"></div>
              @endif
              <span class="dashboard-chart-label">{{ $chartLabel }}</span>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </section>

  <section class="dashboard-payment-card">
    <h2>สัดส่วนช่องทางการชำระเงิน</h2>

    <div class="dashboard-payment-row">
      <div class="dashboard-payment-label">
        <span>QR PromptPay</span>
        <strong class="is-promptpay">{{ number_format($paymentData['promptpay'], 0) }}%</strong>
      </div>
      <div class="dashboard-payment-track">
        <div class="dashboard-payment-bar is-promptpay" style="width: {{ number_format($paymentData['promptpay'], 1) }}%"></div>
      </div>
    </div>

    <div class="dashboard-payment-row">
      <div class="dashboard-payment-label">
        <span>บัตรเครดิต / เดบิต (Credit/Debit)</span>
        <strong class="is-credit">{{ number_format($paymentData['creditCard'], 0) }}%</strong>
      </div>
      <div class="dashboard-payment-track">
        <div class="dashboard-payment-bar is-credit" style="width: {{ number_format($paymentData['creditCard'], 1) }}%"></div>
      </div>
    </div>
  </section>
</div>
@endsection
