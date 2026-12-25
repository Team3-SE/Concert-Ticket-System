{{--
 * check-concert.blade.php
 * หน้าจอตรวจสอบรายละเอียดคอนเสิร์ต ผังที่นั่งจำลองสถานะปัจจุบัน และรายงานจำนวนตั๋วแยกตามโซน
 * @Author 67160434 จิตฏิยากร โสภา
 * @Create Date 25/11/2569
 * @Update Date 25/12/2569 67160434 จิตฏิยากร โสภา
--}}

@extends('layouts.backoffice')

@section('title', 'ตรวจสอบคอนเสิร์ต - ' . ($concert->name ?? 'TEAM 3 Ticket'))
@section('body_class', 'bo page-organizer-check-concert')

@push('head')
    @vite(['resources/css/organizer/checkconcert/check-concert.css'])
@endpush

@section('content')
<div
    class="check-concert-container"
    data-concert-id="{{ $concert->c_id }}"
    data-realtime-url="{{ route('organizer.concerts.check.realtime', ['concertId' => $concert->c_id]) }}"
>
    {{-- ส่วนหัวหน้าจอ: ชื่อคอนเสิร์ต วันที่/สถานที่ และปุ่มจัดการมุมขวาบน --}}
    <header class="concert-top-header">
        <div class="concert-top-header__info">
            <h1 class="concert-main-title">{{ $concert->name }}</h1>
            <p class="concert-sub-meta">
                วันที่แสดง: {{ $concert->event_datetime?->thDateLong() ?? '-' }}
                | สถานที่: {{ $concert->venue ?? '-' }}
            </p>
        </div>

        <div class="concert-top-header__actions">
            <form
                method="POST"
                action="{{ route('organizer.concerts.update-status', ['concertId' => $concert->c_id]) }}"
                class="status-action-form"
                id="concertStatusActionForm"
                data-confirmation-title="{{ $statusConfig['confirmationModal']['title'] ?? '' }}"
                data-confirmation-message="{{ $statusConfig['confirmationModal']['message'] ?? '' }}"
                @if(empty($statusConfig['targetStatus'])) hidden @endif
            >
                @csrf
                <input type="hidden" name="target_status" value="{{ $statusConfig['targetStatus'] ?? '' }}">
                <button
                    type="submit"
                    id="concertStatusActionButton"
                    class="btn-top-action {{ $statusConfig['actionButtonClass'] ?? '' }}"
                >
                    {{ $statusConfig['actionButtonLabel'] }}
                </button>
            </form>

            <button type="button" class="btn-top-action btn-top-action--edit" disabled title="ปุ่มแก้ไขยังไม่พร้อมใช้งาน">
                แก้ไขคอนเสิร์ต
            </button>
        </div>
    </header>

    {{-- การ์ดสรุปข้อมูลตัวเลขและสถานะ 5 ใบ --}}
    <section class="summary-cards-grid" aria-label="สรุปยอดขายและสถานะคอนเสิร์ต">
        <div class="summary-card">
            <span class="summary-card__label">รายได้รวมของคอนเสิร์ต</span>
            <strong class="summary-card__value" id="realtimeTotalRevenue">{{ number_format($totalRevenue) }} บาท</strong>
        </div>

        <div class="summary-card">
            <span class="summary-card__label">ตั๋วขายแล้ว</span>
            <strong class="summary-card__value" id="realtimeSoldTickets">{{ number_format($soldTickets) }} ใบ</strong>
        </div>

        <div class="summary-card">
            <span class="summary-card__label">ที่นั่งคงเหลือ</span>
            <strong class="summary-card__value" id="realtimeRemainingSeats">{{ number_format($remainingSeats) }} ที่นั่ง</strong>
        </div>

        <div class="summary-card">
            <span class="summary-card__label">ที่นั่งทั้งหมด</span>
            <strong class="summary-card__value" id="realtimeTotalSeats">{{ number_format($totalSeats) }} ที่นั่ง</strong>
        </div>

        <div class="summary-card">
            <span class="summary-card__label">สถานะ</span>
            <strong class="summary-card__value {{ $statusConfig['textClass'] }}" id="realtimeConcertStatus">
                {{ $statusConfig['label'] }}
            </strong>
        </div>
    </section>

    {{-- ส่วนผังที่นั่งจำลองสถานะปัจจุบัน และรายงานจำนวนตั๋วแยกตามโซน --}}
    <div class="seat-and-report-layout {{ $isWideLayout ? 'layout-stacked' : 'layout-split' }}">
        {{-- ฝั่งผังที่นั่ง --}}
        <section class="seat-map-section">
            <div class="section-heading-with-bar">
                <span class="heading-orange-bar"></span>
                <h2 class="section-heading-title">ผังที่นั่งจำลองสถานะปัจจุบัน (Real-time Seat Map)</h2>
            </div>

            {{-- แท็บปุ่มเลือกโซนสีทึบ พร้อมขอบสีส้มเมื่อถูกเลือก --}}
            @if($zoneReports->isNotEmpty())
            <div class="zone-pill-tabs" id="zoneFilterTabs">
                @foreach($zoneReports as $zoneIndex => $zone)
                    <button
                        type="button"
                        class="zone-pill-btn {{ $zoneIndex === 0 ? 'is-active' : '' }}"
                        data-zone-id="{{ $zone['id'] }}"
                        data-seat-columns="{{ $seatColumnsByZone[(string) $zone['id']] ?? 0 }}"
                        data-zone-color="{{ $zone['colorHex'] }}"
                        data-zone-type="{{ $zone['zoneType'] }}"
                        aria-pressed="{{ $zoneIndex === 0 ? 'true' : 'false' }}"
                        style="background-color: {{ $zone['colorHex'] }}; color: #ffffff;"
                    >
                        {{ $zone['name'] }}
                    </button>
                @endforeach
            </div>

            {{-- ผังที่นั่งแยกตามโซน --}}
            @foreach($zoneReports as $zoneIndex => $zone)
                @php
                    $zoneRows = $seatMapsByZone[(string) $zone['id']] ?? [];
                    $zoneSeatColumns = (int) ($seatColumnsByZone[(string) $zone['id']] ?? 0);
                @endphp

                <div
                    class="zone-seat-board {{ $zoneIndex === 0 ? 'is-visible' : '' }}"
                    data-zone-board="{{ $zone['id'] }}"
                >
                    @if($zone['zoneType'] === 'STANDING')
                        @php
                            $standingCapacity = max(0, (int) $zone['totalSeats']);
                            $standingSold = max(0, (int) $zone['soldSeats']);
                            $standingHeld = max(0, (int) ($zone['heldTickets'] ?? 0));
                            $standingAvailable = max(0, (int) $zone['remainingSeats']);
                            $standingCheckedIn = max(0, (int) $zone['checkedInTickets']);
                            $standingCheckedIn = min($standingCheckedIn, $standingSold);
                            $standingNotCheckedIn = max(0, $standingSold - $standingCheckedIn);
                            $standingPercent = function (int $count) use ($standingCapacity): float {
                                return $standingCapacity > 0 ? ($count / $standingCapacity) * 100 : 0;
                            };
                            $standingSoldPercent = $standingPercent($standingSold);
                            $standingHeldPercent = $standingPercent($standingHeld);
                            $standingAvailablePercent = $standingPercent($standingAvailable);
                            $standingCheckedInPercentOfSold = $standingSold > 0
                                ? ($standingCheckedIn / $standingSold) * 100
                                : 0;
                            $standingCheckedInPercent = $standingPercent($standingCheckedIn);
                            $standingNotCheckedInPercent = $standingPercent($standingNotCheckedIn);
                        @endphp
                        <article
                            class="standing-zone-card {{ $statusConfig['isCheckInMode'] ? 'standing-zone-card--check-in' : 'standing-zone-card--sales' }}"
                            data-standing-zone-card="{{ $zone['id'] }}"
                            data-is-check-in="{{ $statusConfig['isCheckInMode'] ? '1' : '0' }}"
                        >
                            <header class="standing-zone-card__header">
                                <div class="standing-zone-card__identity">
                                    <span class="standing-zone-card__zone-dot" aria-hidden="true"></span>
                                    <div>
                                        <h3 class="standing-zone-card__name">{{ $zone['name'] }}</h3>
                                        <p class="standing-zone-card__detail" data-standing-detail>
                                            ความจุ {{ number_format($standingCapacity) }} คน
                                            <span aria-hidden="true">|</span>
                                            ราคา {{ number_format($zone['price']) }} บาท/ใบ
                                        </p>
                                    </div>
                                </div>
                                <p class="standing-zone-card__total">
                                    @if($statusConfig['isCheckInMode'])
                                        <strong class="standing-zone-card__total-value" data-standing-checked-in>{{ number_format($standingCheckedIn) }}</strong>
                                        <span data-standing-capacity-total>/ {{ number_format($standingCapacity) }} ใบ</span>
                                    @else
                                        <strong class="standing-zone-card__total-value" data-standing-sold>{{ number_format($standingSold) }}</strong>
                                        <span data-standing-capacity-total>/ {{ number_format($standingCapacity) }} ใบ</span>
                                    @endif
                                </p>
                            </header>

                            <div class="standing-zone-progress" role="progressbar" aria-label="สถานะตั๋วโซนยืน">
                                @if($statusConfig['isCheckInMode'])
                                    <span class="standing-zone-progress__segment standing-zone-progress__segment--checked-in" data-standing-progress-checked-in style="width: {{ number_format($standingCheckedInPercent, 4, '.', '') }}%;"></span>
                                    <span class="standing-zone-progress__segment standing-zone-progress__segment--not-checked-in" data-standing-progress-not-checked-in style="width: {{ number_format($standingNotCheckedInPercent, 4, '.', '') }}%;"></span>
                                    <span class="standing-zone-progress__segment standing-zone-progress__segment--available" data-standing-progress-available style="width: {{ number_format($standingAvailablePercent, 4, '.', '') }}%;"></span>
                                @else
                                    <span class="standing-zone-progress__segment standing-zone-progress__segment--sold" data-standing-progress-sold style="width: {{ number_format($standingSoldPercent, 4, '.', '') }}%;"></span>
                                    <span class="standing-zone-progress__segment standing-zone-progress__segment--pending" data-standing-progress-pending style="width: {{ number_format($standingHeldPercent, 4, '.', '') }}%;"></span>
                                    <span class="standing-zone-progress__segment standing-zone-progress__segment--available" data-standing-progress-available style="width: {{ number_format($standingAvailablePercent, 4, '.', '') }}%;"></span>
                                @endif
                            </div>

                            <div class="standing-zone-summary">
                                @if($statusConfig['isCheckInMode'])
                                    <section class="standing-zone-summary__item">
                                        <h4><span class="standing-zone-summary__dot standing-zone-summary__dot--checked-in"></span>เข้างานแล้ว</h4>
                                        <p><strong data-standing-summary-checked-in>{{ number_format($standingCheckedIn) }} คน</strong> <span data-standing-summary-checked-in-percent>{{ number_format($standingCheckedInPercentOfSold, 1) }}% ของที่ขาย</span></p>
                                    </section>
                                    <section class="standing-zone-summary__item">
                                        <h4><span class="standing-zone-summary__dot standing-zone-summary__dot--not-checked-in"></span>ยังไม่เข้างาน</h4>
                                        <p><strong data-standing-summary-not-checked-in>{{ number_format($standingNotCheckedIn) }} ใบ</strong> <span data-standing-summary-not-checked-in-percent>{{ number_format($standingNotCheckedInPercent, 1) }}%</span></p>
                                    </section>
                                    <section class="standing-zone-summary__item">
                                        <h4><span class="standing-zone-summary__dot standing-zone-summary__dot--available"></span>ว่าง</h4>
                                        <p><strong data-standing-summary-available>{{ number_format($standingAvailable) }} ใบ</strong></p>
                                    </section>
                                @else
                                    <section class="standing-zone-summary__item">
                                        <h4><span class="standing-zone-summary__dot standing-zone-summary__dot--sold"></span>ขายแล้ว</h4>
                                        <p><strong data-standing-summary-sold>{{ number_format($standingSold) }} ใบ</strong> <span data-standing-summary-sold-percent>{{ number_format($standingSoldPercent, 1) }}%</span></p>
                                    </section>
                                    <section class="standing-zone-summary__item">
                                        <h4><span class="standing-zone-summary__dot standing-zone-summary__dot--pending"></span>กำลังทำรายการ</h4>
                                        <p><strong data-standing-summary-pending>{{ number_format($standingHeld) }} ใบ</strong> <span data-standing-summary-pending-percent>{{ number_format($standingHeldPercent, 1) }}%</span></p>
                                    </section>
                                    <section class="standing-zone-summary__item">
                                        <h4><span class="standing-zone-summary__dot standing-zone-summary__dot--available"></span>คงเหลือ</h4>
                                        <p><strong data-standing-summary-available>{{ number_format($standingAvailable) }} ใบ</strong> <span data-standing-summary-available-percent>{{ number_format($standingAvailablePercent, 1) }}%</span></p>
                                    </section>
                                @endif
                            </div>
                        </article>
                    @else
                        <div class="seat-matrix-scroll">
                            <div class="seat-matrix-container">
                                @if($zoneSeatColumns > 0)
                                    <div class="seat-stage">STAGE</div>
                                @endif

                                {{-- แถวเลขคอลัมน์ด้านบน --}}
                                @if($zoneSeatColumns > 0)
                                    <div class="seat-col-numbers-row" style="--seat-columns: {{ $zoneSeatColumns }};">
                                        <span class="seat-row-spacer"></span>
                                        <div class="seat-col-numbers">
                                            @for($columnNumber = 1; $columnNumber <= $zoneSeatColumns; $columnNumber++)
                                                <span class="seat-col-num">{{ $columnNumber }}</span>
                                            @endfor
                                        </div>
                                        <span class="seat-row-spacer"></span>
                                    </div>
                                @endif

                                {{-- แถวที่นั่ง --}}
                                @forelse($zoneRows as $rowLabel => $seatRow)
                                    <div class="seat-matrix-row">
                                        <span class="seat-row-label">{{ $rowLabel }}</span>

                                        <div class="seat-cells-group" style="--seat-columns: {{ $zoneSeatColumns }};">
                                            @foreach($seatRow as $seat)
                                                @php
                                                    $seatStateClass = 'seat-box--available';
                                                    $showPersonIcon = false;
                                                    $showCrossIcon = false;
                                                    $showPendingIcon = false;

                                                    if ($seat['status'] === 'DISABLED') {
                                                        $seatStateClass = 'seat-box--disabled';
                                                        $showCrossIcon = true;
                                                    } elseif ($statusConfig['isCheckInMode']) {
                                                        if ($seat['status'] === 'SOLD' && $seat['isCheckedIn']) {
                                                            $seatStateClass = 'seat-box--checked-in';
                                                            $showPersonIcon = true;
                                                        } elseif ($seat['status'] === 'SOLD') {
                                                            $seatStateClass = 'seat-box--not-checked-in';
                                                            $showPersonIcon = true;
                                                        }
                                                    } else {
                                                        if ($seat['status'] === 'SOLD') {
                                                            $seatStateClass = 'seat-box--sold';
                                                            $showPersonIcon = true;
                                                        } elseif ($seat['status'] === 'LOCKED') {
                                                            $seatStateClass = 'seat-box--locked';
                                                            $showPendingIcon = true;
                                                        }
                                                    }
                                                @endphp

                                                <span
                                                    class="seat-box {{ $seatStateClass }}"
                                                    data-seat-id="{{ $seat['id'] }}"
                                                    style="--seat-zone-color: {{ $zone['colorHex'] }}; grid-column: {{ max(1, (int) $seat['number']) }};"
                                                    title="โซน {{ $zone['name'] }} แถว {{ $rowLabel }} ที่นั่ง {{ $seat['number'] }}"
                                                >
                                                    @if($showPersonIcon)
                                                        <svg viewBox="0 0 24 24" class="seat-box__icon" aria-hidden="true">
                                                            <path fill="#FFFFFF" d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/>
                                                        </svg>
                                                    @elseif($showPendingIcon)
                                                        <span class="seat-box__pending" aria-hidden="true">•••</span>
                                                    @elseif($showCrossIcon)
                                                        <svg viewBox="0 0 24 24" class="seat-box__icon" aria-hidden="true">
                                                            <path fill="currentColor" d="M18.3 5.71a1 1 0 0 0-1.41 0L12 10.59 7.11 5.7A1 1 0 0 0 5.7 7.11L10.59 12 5.7 16.89a1 1 0 1 0 1.41 1.41L12 13.41l4.89 4.89a1 1 0 0 0 1.41-1.41L13.41 12l4.89-4.89a1 1 0 0 0 0-1.4z"/>
                                                        </svg>
                                                    @endif
                                                </span>
                                            @endforeach
                                        </div>

                                        <span class="seat-row-label">{{ $rowLabel }}</span>
                                    </div>
                                @empty
                                    <p class="empty-seat-text">ยังไม่มีข้อมูลผังที่นั่งในโซนนี้</p>
                                @endforelse
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
            @else
                <p class="empty-seat-text">ยังไม่มีข้อมูลโซนสำหรับคอนเสิร์ตนี้</p>
            @endif

            {{-- Legend อธิบายสัญลักษณ์ด้านล่างผังที่นั่ง --}}
            <div
                class="seat-legend-bar"
                @if(($zoneReports->first()['zoneType'] ?? null) === 'STANDING') hidden @endif
            >
                <div id="checkInLegend" class="seat-legend-content" @if(!$statusConfig['isCheckInMode']) hidden @endif>
                    <div class="legend-entry">
                        <span class="seat-box seat-box--available legend-box" style="--seat-zone-color: {{ $zoneReports->first()['colorHex'] ?? '#4d7ee0' }};"></span>
                        <span>ว่าง</span>
                    </div>
                    <div class="legend-entry">
                        <span class="seat-box seat-box--not-checked-in legend-box">
                            <svg viewBox="0 0 24 24" class="seat-box__icon"><path fill="#FFFFFF" d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                        </span>
                        <span>ยังไม่เข้างาน</span>
                    </div>
                    <div class="legend-entry">
                        <span class="seat-box seat-box--checked-in legend-box">
                            <svg viewBox="0 0 24 24" class="seat-box__icon"><path fill="#FFFFFF" d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                        </span>
                        <span>เข้างานแล้ว</span>
                    </div>
                    <div class="legend-entry">
                        <span class="seat-box seat-box--disabled legend-box">
                            <svg viewBox="0 0 24 24" class="seat-box__icon"><path fill="currentColor" d="M18.3 5.71a1 1 0 0 0-1.41 0L12 10.59 7.11 5.7A1 1 0 0 0 5.7 7.11L10.59 12 5.7 16.89a1 1 0 1 0 1.41 1.41L12 13.41l4.89 4.89a1 1 0 0 0 1.41-1.41L13.41 12l4.89-4.89a1 1 0 0 0 0-1.4z"/></svg>
                        </span>
                        <span>ไม่เปิดให้บริการ</span>
                    </div>
                </div>
                <div id="salesLegend" class="seat-legend-content" @if($statusConfig['isCheckInMode']) hidden @endif>
                    <div class="legend-entry">
                        <span class="seat-box seat-box--available legend-box" style="--seat-zone-color: {{ $zoneReports->first()['colorHex'] ?? '#4d7ee0' }};"></span>
                        <span>ว่าง</span>
                    </div>
                    <div class="legend-entry">
                        <span class="seat-box seat-box--sold legend-box">
                            <svg viewBox="0 0 24 24" class="seat-box__icon"><path fill="#FFFFFF" d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                        </span>
                        <span>ขายแล้ว</span>
                    </div>
                    <div class="legend-entry">
                        <span class="seat-box seat-box--locked legend-box">
                            <span class="seat-box__pending" aria-hidden="true">•••</span>
                        </span>
                        <span>กำลังทำรายการ</span>
                    </div>
                    <div class="legend-entry">
                        <span class="seat-box seat-box--disabled legend-box">
                            <svg viewBox="0 0 24 24" class="seat-box__icon"><path fill="currentColor" d="M18.3 5.71a1 1 0 0 0-1.41 0L12 10.59 7.11 5.7A1 1 0 0 0 5.7 7.11L10.59 12 5.7 16.89a1 1 0 1 0 1.41 1.41L12 13.41l4.89 4.89a1 1 0 0 0 1.41-1.41L13.41 12l4.89-4.89a1 1 0 0 0 0-1.4z"/></svg>
                        </span>
                        <span>ไม่เปิดให้บริการ</span>
                    </div>
                </div>
            </div>
        </section>

        {{-- ฝั่งตารางรายงานจำนวนตั๋วแยกตามโซน --}}
        <section class="zone-report-section">
            <div class="section-heading-with-bar">
                <span class="heading-orange-bar"></span>
                <h2 class="section-heading-title">รายงานจำนวนตั๋วแยกตามโซน</h2>
            </div>

            <div class="zone-report-card">
                <table class="zone-report-table">
                    <thead>
                        <tr>
                            <th>ชื่อโซน</th>
                            <th>ราคา</th>
                            <th>ตั๋วคงเหลือ</th>
                            <th>รายได้โซน</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($zoneReports as $zone)
                            <tr data-zone-row-id="{{ $zone['id'] }}">
                                <td>
                                    <div class="zone-title-cell">
                                        <span class="zone-square-dot" style="background-color: {{ $zone['colorHex'] }};"></span>
                                        <span>{{ $zone['name'] }}</span>
                                    </div>
                                </td>
                                <td>{{ number_format($zone['price']) }} บาท</td>
                                <td>
                                    <span
                                        class="remaining-pill {{ $zone['remainingSeats'] === 0 ? 'remaining-pill--zero' : 'remaining-pill--available' }}"
                                        data-zone-remaining
                                    >
                                        {{ number_format($zone['remainingSeats']) }} ที่นั่ง
                                    </span>
                                </td>
                                <td data-zone-revenue>{{ number_format($zone['zoneRevenue']) }} บาท</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<dialog
    class="status-confirm-dialog"
    id="statusConfirmationDialog"
    aria-labelledby="statusConfirmationTitle"
    aria-describedby="statusConfirmationMessage"
>
    <div class="status-confirm-dialog__icon" aria-hidden="true">?</div>
    <h2 id="statusConfirmationTitle">{{ $statusConfig['confirmationModal']['title'] ?? '' }}</h2>
    <p id="statusConfirmationMessage">{{ $statusConfig['confirmationModal']['message'] ?? '' }}</p>
    <div class="status-confirm-dialog__actions">
        <button type="button" class="status-confirm-dialog__cancel" id="statusConfirmationCancel">ยกเลิก</button>
        <button type="button" class="status-confirm-dialog__confirm" id="statusConfirmationConfirm">ยืนยัน</button>
    </div>
</dialog>
@endsection

@push('scripts')
<script>
    // กำหนดค่าคงที่สำหรับไอคอน SVG และเกณฑ์ผังกว้าง
    const WIDE_LAYOUT_SEAT_THRESHOLD = @json($wideLayoutSeatThreshold);
    const ICON_PERSON_SVG = '<svg viewBox="0 0 24 24" class="seat-box__icon" aria-hidden="true"><path fill="#FFFFFF" d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>';
    const ICON_CROSS_SVG = '<svg viewBox="0 0 24 24" class="seat-box__icon" aria-hidden="true"><path fill="currentColor" d="M18.3 5.71a1 1 0 0 0-1.41 0L12 10.59 7.11 5.7A1 1 0 0 0 5.7 7.11L10.59 12 5.7 16.89a1 1 0 1 0 1.41 1.41L12 13.41l4.89 4.89a1 1 0 0 0 1.41-1.41L13.41 12l4.89-4.89a1 1 0 0 0 0-1.4z"/></svg>';
    const ICON_PENDING_HTML = '<span class="seat-box__pending" aria-hidden="true">•••</span>';

    document.addEventListener('DOMContentLoaded', () => {
        initZonePillTabs();
        initStatusConfirmationModal();
        initRealtimePolling();
    });

    /**
     * initZonePillTabs()
     * สลับปุ่มโซนที่ถูกเลือกพร้อมกรอบสีส้มและแสดงผังที่นั่งเฉพาะโซนนั้น
     *
     * @return void
     */
    function initZonePillTabs() {
        const tabButtons = document.querySelectorAll('#zoneFilterTabs .zone-pill-btn');
        const zoneBoards = document.querySelectorAll('.zone-seat-board');
        const seatAndReportLayout = document.querySelector('.seat-and-report-layout');
        const seatLegendBar = document.querySelector('.seat-legend-bar');
        const availableLegendBoxes = document.querySelectorAll('.seat-legend-content .seat-box--available');

        tabButtons.forEach((button) => {
            button.addEventListener('click', () => {
                tabButtons.forEach((itemButton) => itemButton.classList.remove('is-active'));
                tabButtons.forEach((itemButton) => itemButton.setAttribute('aria-pressed', 'false'));
                button.classList.add('is-active');
                button.setAttribute('aria-pressed', 'true');

                const selectedZoneId = button.getAttribute('data-zone-id');
                const selectedZoneType = button.getAttribute('data-zone-type');
                if (seatLegendBar) {
                    seatLegendBar.hidden = selectedZoneType === 'STANDING';
                }
                const zoneColor = button.getAttribute('data-zone-color');
                if (zoneColor) {
                    availableLegendBoxes.forEach((legendBox) => {
                        legendBox.style.setProperty('--seat-zone-color', zoneColor);
                    });
                }
                zoneBoards.forEach((board) => {
                    if (board.getAttribute('data-zone-board') === selectedZoneId) {
                        board.classList.add('is-visible');
                    } else {
                        board.classList.remove('is-visible');
                    }
                });

                const seatColumns = Number(button.getAttribute('data-seat-columns'));
                if (seatAndReportLayout) {
                    seatAndReportLayout.classList.toggle('layout-stacked', seatColumns > WIDE_LAYOUT_SEAT_THRESHOLD);
                    seatAndReportLayout.classList.toggle('layout-split', seatColumns <= WIDE_LAYOUT_SEAT_THRESHOLD);
                }
            });
        });
    }

    /**
     * initStatusConfirmationModal()
     * ยืนยันก่อนส่งคำขอเปลี่ยนสถานะคอนเสิร์ต
     *
     * @return void
     */
    function initStatusConfirmationModal() {
        const form = document.getElementById('concertStatusActionForm');
        const dialog = document.getElementById('statusConfirmationDialog');
        const title = document.getElementById('statusConfirmationTitle');
        const message = document.getElementById('statusConfirmationMessage');
        const cancelButton = document.getElementById('statusConfirmationCancel');
        const confirmButton = document.getElementById('statusConfirmationConfirm');
        let isConfirmed = false;

        form.addEventListener('submit', (event) => {
            if (isConfirmed) {
                return;
            }

            event.preventDefault();

            if (!form.dataset.confirmationTitle || !form.dataset.confirmationMessage) {
                console.error('Concert status confirmation is missing its title or message.');
                return;
            }

            if (typeof dialog.showModal !== 'function') {
                console.error('The browser does not support the concert status confirmation dialog.');
                return;
            }

            title.textContent = form.dataset.confirmationTitle;
            message.textContent = form.dataset.confirmationMessage;
            dialog.showModal();
        });

        cancelButton.addEventListener('click', () => dialog.close());
        confirmButton.addEventListener('click', () => {
            isConfirmed = true;
            form.requestSubmit();
        });
    }

    /**
     * initRealtimePolling()
     * ฟังการเปลี่ยนแปลงของคอนเสิร์ตแบบ Real-time (ขาย/ล็อกที่นั่ง/ชำระเงิน/เปลี่ยนสถานะ/เช็กอิน) แล้วดึงข้อมูลล่าสุดมาแสดง
     * ถ้า WebSocket ใช้ไม่ได้ ตัวเชื่อมจะดึงข้อมูลซ้ำเป็นช่วง ๆ แทนเอง
     *
     * @return void
     */
    function initRealtimePolling() {
        const container = document.querySelector('.check-concert-container');
        const realtimeUrl = container ? container.getAttribute('data-realtime-url') : null;
        const concertId = container ? container.getAttribute('data-concert-id') : null;

        if (!realtimeUrl || !concertId || !window.ConcertRealtime) {
            return;
        }

        window.ConcertRealtime.connect({
            channels: [{
                name: `concert.${concertId}.sales`,
                isPrivate: true,
                events: ['SalesStatsUpdated'],
            }],
            profile: 'dashboard',
            onSignal: () => refreshConcertStatus(realtimeUrl),
        });
    }

    /**
     * refreshConcertStatus(realtimeUrl)
     * ดึงสถานะคอนเสิร์ต ผังที่นั่ง และรายงานยอดขายล่าสุดมาแสดง
     *
     * @param String realtimeUrl ที่อยู่ API ข้อมูลล่าสุด
     * @return Promise<void>
     */
    async function refreshConcertStatus(realtimeUrl) {
        try {
            const response = await fetch(realtimeUrl, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error(`Concert status refresh failed: ${response.status}`);
            }

            const payload = await response.json();
            updateSummaryCards(payload);
            updateStatusAction(payload);
            updateSeatMatrix(payload.seatMapsByZone, payload.isCheckInMode);
            updateSeatLegend(payload.isCheckInMode);
            updateZoneReportTable(payload.zoneReports);
            updateStandingZoneCards(payload.zoneReports, payload.isCheckInMode);
        } catch (error) {
            console.error('Concert status refresh failed.', error);
            throw error;   // ให้ตัวเชื่อม Real-time ลองใหม่แบบ backoff
        }
    }

    /**
     * updateSummaryCards(payload)
     * อัปเดตตัวเลขและข้อความสถานะในการ์ดสรุป 5 ใบด้านบน
     *
     * @param Object payload ข้อมูลสรุปยอดขายและสถานะคอนเสิร์ตล่าสุด
     * @return void
     */
    function updateSummaryCards(payload) {
        document.getElementById('realtimeTotalRevenue').textContent = payload.totalRevenue;
        document.getElementById('realtimeSoldTickets').textContent = payload.soldTickets;
        document.getElementById('realtimeRemainingSeats').textContent = payload.remainingSeats;
        document.getElementById('realtimeTotalSeats').textContent = payload.totalSeats;

        const statusElement = document.getElementById('realtimeConcertStatus');
        statusElement.textContent = payload.statusLabel;
        statusElement.className = `summary-card__value ${payload.statusTextClass}`;
    }

    /**
     * updateStatusAction(payload)
     * อัปเดตปุ่มจัดการสถานะให้ตรงกับสถานะล่าสุดของคอนเสิร์ต
     *
     * @param Object payload ข้อมูลปุ่มสถานะล่าสุด
     * @return void
     */
    function updateStatusAction(payload) {
        const form = document.getElementById('concertStatusActionForm');
        const button = document.getElementById('concertStatusActionButton');
        const targetStatusInput = form.querySelector('input[name="target_status"]');

        form.hidden = !payload.actionTargetStatus;
        if (!payload.actionTargetStatus) {
            return;
        }

        const confirmationModal = payload.actionConfirmationModal;
        form.dataset.confirmationTitle = confirmationModal ? confirmationModal.title : '';
        form.dataset.confirmationMessage = confirmationModal ? confirmationModal.message : '';
        targetStatusInput.value = payload.actionTargetStatus;
        button.textContent = payload.actionButtonLabel;
        button.className = `btn-top-action ${payload.actionButtonClass}`;
    }

    /**
     * updateSeatMatrix(seatMapsByZone, isCheckInMode)
     * อัปเดตสีและสัญลักษณ์ของกล่องที่นั่งทั้งหมดตามสถานะล่าสุด
     *
     * @param Object seatMapsByZone ข้อมูลที่นั่งแยกตามโซนและแถว
     * @param Boolean isCheckInMode สถานะโหมดการแสดงผลเช็กอินเข้างาน
     * @return void
     */
    function updateSeatMatrix(seatMapsByZone, isCheckInMode) {
        Object.values(seatMapsByZone).forEach((rowsInZone) => {
            Object.values(rowsInZone).forEach((seatsInRow) => {
                seatsInRow.forEach((seat) => {
                    const seatBox = document.querySelector(`.seat-box[data-seat-id="${seat.id}"]`);
                    if (!seatBox) {
                        return;
                    }

                    let stateClass = 'seat-box--available';
                    let innerHtml = '';

                    if (seat.status === 'DISABLED') {
                        stateClass = 'seat-box--disabled';
                        innerHtml = ICON_CROSS_SVG;
                    } else if (isCheckInMode) {
                        if (seat.status === 'SOLD' && seat.isCheckedIn) {
                            stateClass = 'seat-box--checked-in';
                            innerHtml = ICON_PERSON_SVG;
                        } else if (seat.status === 'SOLD') {
                            stateClass = 'seat-box--not-checked-in';
                            innerHtml = ICON_PERSON_SVG;
                        }
                    } else {
                        if (seat.status === 'SOLD') {
                            stateClass = 'seat-box--sold';
                            innerHtml = ICON_PERSON_SVG;
                        } else if (seat.status === 'LOCKED') {
                            stateClass = 'seat-box--locked';
                            innerHtml = ICON_PENDING_HTML;
                        }
                    }

                    seatBox.className = `seat-box ${stateClass}`;
                    seatBox.innerHTML = innerHtml;
                });
            });
        });
    }

    /**
     * updateSeatLegend(isCheckInMode)
     * สลับ Legend ให้ตรงกับโหมดจำหน่ายหรือโหมดตรวจเข้างาน
     *
     * @param Boolean isCheckInMode สถานะโหมดการแสดงผลเช็กอินเข้างาน
     * @return void
     */
    function updateSeatLegend(isCheckInMode) {
        document.getElementById('checkInLegend').hidden = !isCheckInMode;
        document.getElementById('salesLegend').hidden = isCheckInMode;
        const activeZoneButton = document.querySelector('#zoneFilterTabs .zone-pill-btn.is-active');
        const seatLegendBar = document.querySelector('.seat-legend-bar');
        if (seatLegendBar && activeZoneButton) {
            seatLegendBar.hidden = activeZoneButton.getAttribute('data-zone-type') === 'STANDING';
        }
    }

    /**
     * updateZoneReportTable(zoneReports)
     * อัปเดตป้ายจำนวนตั๋วคงเหลือและรายได้รวมของแต่ละโซนในตารางรายงาน
     *
     * @param Array zoneReports รายการข้อมูลรายงานยอดขายรายโซน
     * @return void
     */
    function updateZoneReportTable(zoneReports) {
        zoneReports.forEach((zone) => {
            const row = document.querySelector(`tr[data-zone-row-id="${zone.id}"]`);
            if (!row) {
                return;
            }

            const remainingPill = row.querySelector('[data-zone-remaining]');
            const revenueCell = row.querySelector('[data-zone-revenue]');

            if (remainingPill) {
                remainingPill.textContent = `${zone.remainingSeats.toLocaleString()} ที่นั่ง`;
                remainingPill.className = `remaining-pill ${zone.remainingSeats === 0 ? 'remaining-pill--zero' : 'remaining-pill--available'}`;
            }

            if (revenueCell) {
                revenueCell.textContent = `${zone.zoneRevenue.toLocaleString()} บาท`;
            }
        });
    }

    /**
     * updateStandingZoneCards(zoneReports, isCheckInMode)
     * อัปเดตการ์ดโซนยืนและความกว้าง Progress Bar ตามข้อมูลล่าสุด
     *
     * @param Array zoneReports รายงานข้อมูลโซนล่าสุด
     * @param Boolean isCheckInMode โหมดตรวจเข้างานหรือโหมดขายบัตร
     * @return void
     */
    function updateStandingZoneCards(zoneReports, isCheckInMode) {
        zoneReports.forEach((zone) => {
            if (zone.zoneType !== 'STANDING') {
                return;
            }

            const card = document.querySelector(`[data-standing-zone-card="${zone.id}"]`);
            if (!card) {
                return;
            }

            const desiredMode = isCheckInMode ? '1' : '0';
            if (card.dataset.isCheckIn !== desiredMode) {
                const modeHeaderCount = isCheckInMode
                    ? '<strong class="standing-zone-card__total-value" data-standing-checked-in>0</strong>'
                    : '<strong class="standing-zone-card__total-value" data-standing-sold>0</strong>';
                const progressSegments = isCheckInMode
                    ? '<span class="standing-zone-progress__segment standing-zone-progress__segment--checked-in" data-standing-progress-checked-in style="width: 0%;"></span><span class="standing-zone-progress__segment standing-zone-progress__segment--not-checked-in" data-standing-progress-not-checked-in style="width: 0%;"></span><span class="standing-zone-progress__segment standing-zone-progress__segment--available" data-standing-progress-available style="width: 0%;"></span>'
                    : '<span class="standing-zone-progress__segment standing-zone-progress__segment--sold" data-standing-progress-sold style="width: 0%;"></span><span class="standing-zone-progress__segment standing-zone-progress__segment--pending" data-standing-progress-pending style="width: 0%;"></span><span class="standing-zone-progress__segment standing-zone-progress__segment--available" data-standing-progress-available style="width: 0%;"></span>';
                const summaryItems = isCheckInMode
                    ? '<section class="standing-zone-summary__item"><h4><span class="standing-zone-summary__dot standing-zone-summary__dot--checked-in"></span>เข้างานแล้ว</h4><p><strong data-standing-summary-checked-in>0 คน</strong> <span data-standing-summary-checked-in-percent>0.0% ของที่ขาย</span></p></section><section class="standing-zone-summary__item"><h4><span class="standing-zone-summary__dot standing-zone-summary__dot--not-checked-in"></span>ยังไม่เข้างาน</h4><p><strong data-standing-summary-not-checked-in>0 ใบ</strong> <span data-standing-summary-not-checked-in-percent>0.0%</span></p></section><section class="standing-zone-summary__item"><h4><span class="standing-zone-summary__dot standing-zone-summary__dot--available"></span>ว่าง</h4><p><strong data-standing-summary-available>0 ใบ</strong></p></section>'
                    : '<section class="standing-zone-summary__item"><h4><span class="standing-zone-summary__dot standing-zone-summary__dot--sold"></span>ขายแล้ว</h4><p><strong data-standing-summary-sold>0 ใบ</strong> <span data-standing-summary-sold-percent>0.0%</span></p></section><section class="standing-zone-summary__item"><h4><span class="standing-zone-summary__dot standing-zone-summary__dot--pending"></span>กำลังทำรายการ</h4><p><strong data-standing-summary-pending>0 ใบ</strong> <span data-standing-summary-pending-percent>0.0%</span></p></section><section class="standing-zone-summary__item"><h4><span class="standing-zone-summary__dot standing-zone-summary__dot--available"></span>คงเหลือ</h4><p><strong data-standing-summary-available>0 ใบ</strong> <span data-standing-summary-available-percent>0.0%</span></p></section>';

                card.innerHTML =
                    '<header class="standing-zone-card__header"><div class="standing-zone-card__identity"><span class="standing-zone-card__zone-dot" aria-hidden="true"></span><div>' +
                    `<h3 class="standing-zone-card__name">${String(zone.name).replace(/[<>]/g, '')}</h3>` +
                    `<p class="standing-zone-card__detail" data-standing-detail>ความจุ ${Number(zone.totalSeats || 0).toLocaleString()} คน <span aria-hidden="true">|</span> ราคา ${Number(zone.price || 0).toLocaleString()} บาท/ใบ</p>` +
                    '</div></div><p class="standing-zone-card__total">' + modeHeaderCount +
                    `<span data-standing-capacity-total>/ ${Number(zone.totalSeats || 0).toLocaleString()} ใบ</span></p></header>` +
                    `<div class="standing-zone-progress" role="progressbar" aria-label="สถานะตั๋วโซนยืน">${progressSegments}</div>` +
                    `<div class="standing-zone-summary">${summaryItems}</div>`;
            }

            card.dataset.isCheckIn = isCheckInMode ? '1' : '0';
            card.classList.toggle('standing-zone-card--check-in', isCheckInMode);
            card.classList.toggle('standing-zone-card--sales', !isCheckInMode);

            const capacity = Math.max(0, Number(zone.totalSeats || 0));
            const sold = Math.max(0, Number(zone.soldSeats || 0));
            const held = Math.max(0, Number(zone.heldTickets || 0));
            const available = Math.max(0, Number(zone.remainingSeats || 0));
            const checkedIn = Math.min(sold, Math.max(0, Number(zone.checkedInTickets || 0)));
            const notCheckedIn = Math.max(0, sold - checkedIn);
            const capacityPercent = (count) => capacity > 0 ? (count / capacity) * 100 : 0;
            const soldPercent = sold > 0 ? (checkedIn / sold) * 100 : 0;

            const setText = (selector, value) => {
                const element = card.querySelector(selector);
                if (element) {
                    element.textContent = value;
                }
            };
            const setWidth = (selector, percent) => {
                const element = card.querySelector(selector);
                if (element) {
                    element.style.width = `${percent}%`;
                }
            };

            const detail = card.querySelector('[data-standing-detail]');
            if (detail) {
                detail.innerHTML =
                    `ความจุ ${capacity.toLocaleString()} คน <span aria-hidden="true">|</span> ราคา ${Number(zone.price || 0).toLocaleString()} บาท/ใบ`;
            }
            setText('[data-standing-capacity-total]', `/ ${capacity.toLocaleString()} ใบ`);

            if (isCheckInMode) {
                setText('[data-standing-checked-in]', checkedIn.toLocaleString());
                setWidth('[data-standing-progress-checked-in]', capacityPercent(checkedIn));
                setWidth('[data-standing-progress-not-checked-in]', capacityPercent(notCheckedIn));
                setWidth('[data-standing-progress-available]', capacityPercent(available));
                setText('[data-standing-summary-checked-in]', `${checkedIn.toLocaleString()} คน`);
                setText('[data-standing-summary-checked-in-percent]', `${soldPercent.toFixed(1)}% ของที่ขาย`);
                setText('[data-standing-summary-not-checked-in]', `${notCheckedIn.toLocaleString()} ใบ`);
                setText('[data-standing-summary-not-checked-in-percent]', `${capacityPercent(notCheckedIn).toFixed(1)}%`);
                setText('[data-standing-summary-available]', `${available.toLocaleString()} ใบ`);
            } else {
                setText('[data-standing-sold]', sold.toLocaleString());
                setWidth('[data-standing-progress-sold]', capacityPercent(sold));
                setWidth('[data-standing-progress-pending]', capacityPercent(held));
                setWidth('[data-standing-progress-available]', capacityPercent(available));
                setText('[data-standing-summary-sold]', `${sold.toLocaleString()} ใบ`);
                setText('[data-standing-summary-sold-percent]', `${capacityPercent(sold).toFixed(1)}%`);
                setText('[data-standing-summary-pending]', `${held.toLocaleString()} ใบ`);
                setText('[data-standing-summary-pending-percent]', `${capacityPercent(held).toFixed(1)}%`);
                setText('[data-standing-summary-available]', `${available.toLocaleString()} ใบ`);
                setText('[data-standing-summary-available-percent]', `${capacityPercent(available).toFixed(1)}%`);
            }
        });
    }
</script>
@endpush
