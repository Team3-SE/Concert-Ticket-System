{{--
 * index.blade.php
 * หน้ารายการผู้ซื้อตั๋วของ Organizer: เลือกคอนเสิร์ต, ค้นหา, กรองโซน/สถานะ, ตาราง 7 คอลัมน์, แบ่งหน้า
 * @Author 67160141 พรไพลิน ศรีภา
 * @Create Date 09/12/2569
 * @Update Date 15/12/2569 67160292 ธีรเมธ พลสาย
--}}
{{--
 * และปุ่ม "ออกตั๋วใหม่" (เปลี่ยนที่นั่ง) สำหรับแถวที่ชำระแล้ว
 * ตัวแปรที่ BuyerController@index ต้องส่งมา:
 *   $concerts         รายการคอนเสิร์ตใน dropdown   [['id' => 24, 'name' => 'MIDNIGHT WAVE LIVE ...', 'artist' => 'MIDNIGHT WAVE'], ...]
 *   $selectedConcert  คอนเสิร์ตที่เลือก (array แบบเดียวกัน) หรือ null ถ้าองค์กรยังไม่มีคอนเสิร์ตที่เปิดจำหน่าย
 *   $zones            โซนของคอนเสิร์ตที่เลือก       [zone_id => 'ELF-1', ...]
 *   $zoneColors       สีของแต่ละโซน                  [zone_id => '#3B82F6', ...]
 *   $statusOptions    ตัวกรองสถานะ                   ['pending' => 'รอชำระเงิน', 'paid' => 'ชำระแล้ว', 'failed' => 'ล้มเหลว', 'expired' => 'หมดอายุ']
 *   $statusBadges     สีป้ายสถานะ (คลาส .bo-badge--*) ['pending' => 'warning', 'paid' => 'success', 'failed' => 'danger', 'expired' => 'muted']
 *   $filters          ค่าที่เลือกไว้                  ['q' => '', 'zone_id' => '', 'status' => '']
 *   $rows             LengthAwarePaginator (10 แถว/หน้า, ->withQueryString()) แต่ละแถว:
 *                     ['ticket_id' => 187|null, 'order_code' => 'ORD-C000024-000039', 'ticket_code' => 'TKT-C000024-000187'|null,
 *                      'buyer_name' => 'คุณกิตติศักดิ์ เรืองรุ่ง', 'seat_text' => 'BLUE : A03', 'booked_at' => '14 ส.ค. 2569 (11:15)',
 *                      'status' => 'paid', 'is_standing' => false, 'can_reissue' => true]
--}}
@extends('layouts.backoffice')

@section('title', 'รายการผู้ซื้อตั๋ว')
@section('body_class', 'page-organizer-buyers')

@php
  $concertId = $selectedConcert['id'] ?? null;
@endphp

@section('content')
  <div class="buyers-page"
       @if($concertId && Route::has('organizer.buyers.tickets.seat-map') && Route::has('organizer.buyers.tickets.reissue'))
         data-concert-id="{{ $concertId }}"
         data-seat-map-url="{{ route('organizer.buyers.tickets.seat-map', ['ticketId' => '__TICKET__']) }}"
         data-reissue-url="{{ route('organizer.buyers.tickets.reissue', ['ticketId' => '__TICKET__']) }}"
       @endif>
    <div class="buyers-heading">
      <h1 class="bo-title">รายการผู้ซื้อตั๋ว</h1>
      @include('organizer.buyers.partials.concert-picker')
    </div>

    @include('partials.backoffice.filter-bar', [
      'action' => route('organizer.buyers.index'),
      'search' => $filters['q'] ?? '',
      'placeholder' => 'ค้นหา Order ID, Ticket ID, ชื่อผู้จอง หรือเลขที่นั่ง',
      'hidden' => ['concert_id' => $concertId],
      'filters' => [
        ['name' => 'zone_id', 'value' => $filters['zone_id'] ?? '', 'allLabel' => 'โซนทั้งหมด (Zones)', 'options' => $zones, 'colors' => $zoneColors ?? []],
        ['name' => 'status', 'value' => $filters['status'] ?? '', 'allLabel' => 'สถานะทั้งหมด', 'options' => $statusOptions],
      ],
    ])

    <section class="bo-table-card" aria-label="รายการผู้ซื้อตั๋ว">
      <div class="bo-table-scroll">
        <table class="bo-table buyers-table">
          <thead>
            <tr>
              <th scope="col">ORDER ID</th>
              <th scope="col">TICKET ID</th>
              <th scope="col">ชื่อผู้ซื้อตั๋ว</th>
              <th scope="col">โซน &amp; หมายเลขที่นั่ง</th>
              <th scope="col">วันที่ / เวลา</th>
              <th scope="col">สถานะการชำระเงิน</th>
              <th scope="col">จัดการตั๋ว</th>
            </tr>
          </thead>
          <tbody>
            @forelse($rows as $row)
              <tr>
                <td><span class="buyers-order-id">{{ $row['order_code'] }}</span></td>
                <td>
                  @if($row['ticket_code'])
                    {{ $row['ticket_code'] }}
                  @else
                    <span class="buyers-no-ticket">ยังไม่ออกตั๋ว</span>
                  @endif
                </td>
                <td class="buyers-table__name">{{ $row['buyer_name'] }}</td>
                <td class="buyers-table__seat">{{ $row['seat_text'] }}</td>
                <td class="buyers-table__date">{{ $row['booked_at'] }}</td>
                <td>
                  <span class="bo-badge bo-badge--{{ $statusBadges[$row['status']] ?? 'muted' }}">
                    {{ $statusOptions[$row['status']] ?? $row['status'] }}
                  </span>
                </td>
                <td>
                  @if($row['can_reissue'])
                    <button class="buyers-reissue-btn" type="button" data-reissue-ticket="{{ $row['ticket_id'] }}">ออกตั๋วใหม่</button>
                  @else
                    <button class="buyers-reissue-btn" type="button" disabled
                            title="{{ $row['is_standing'] ? 'ตั๋วโซนยืนออกตั๋วใหม่ไม่ได้' : ($row['status'] === 'paid' ? 'ตั๋วนี้ออกตั๋วใหม่ไม่ได้' : 'ออกตั๋วใหม่ได้เฉพาะรายการที่ชำระแล้ว') }}">ออกตั๋วใหม่</button>
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td class="bo-table__empty" colspan="7">
                  @if(!$selectedConcert)
                    ยังไม่มีคอนเสิร์ตที่เปิดจำหน่าย
                  @elseif(($filters['q'] ?? '') !== '' || ($filters['zone_id'] ?? '') !== '' || ($filters['status'] ?? '') !== '')
                    ไม่พบรายการที่ตรงกับเงื่อนไข ลองเปลี่ยนคำค้นหาหรือตัวกรอง
                  @else
                    ยังไม่มีผู้ซื้อตั๋วในคอนเสิร์ตนี้
                  @endif
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>

      @include('partials.pagination', ['paginator' => $rows, 'unit' => 'รายการ'])
    </section>
  </div>

  @include('organizer.buyers.partials.reissue-modal')

  @include('partials.backoffice.confirm-dialog', [
    'id' => 'reissueConfirm', 'icon' => '?',
    'title' => 'ยืนยันการเปลี่ยนตั๋ว', 'message' => 'ข้อมูลของตั๋วจะถูกบันทึก',
    'confirmText' => 'ยืนยัน', 'cancelText' => 'ยกเลิก',
  ])
  @include('partials.backoffice.confirm-dialog', [
    'id' => 'reissueSuccess', 'icon' => '✓',
    'title' => 'เปลี่ยนตั๋วสำเร็จ', 'message' => 'ระบบได้ทำการบันทึกข้อมูลตั๋วเรียบร้อยแล้ว',
    'confirmText' => 'ตกลง',
  ])
@endsection
