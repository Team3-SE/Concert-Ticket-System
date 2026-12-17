{{--
 * order-history.blade.php
 * หน้าประวัติการสั่งซื้อของผู้ใช้
 * @Author
 * @Create Date
 * @Update Date 11/12/2569 67160292 ธีรเมธ พลสาย
--}}
@extends('layouts.user-account')

@section('title', 'ประวัติการสั่งซื้อ - TEAM 3 Ticket')

@section('content')

  <div class="heading-text">ประวัติการสั่งซื้อ</div>

  <div class="table-card">

    @if($orders->isEmpty())
      @include('user.account.partials.empty-state', [
        'variant' => 'order',
        'title' => 'ยังไม่มีคำสั่งซื้อ',
        'text' => 'ทุกการจองที่ชำระเงินแล้วจะบันทึกไว้ที่นี่ พร้อมโซน ที่นั่ง และยอดรวม',
        'cta' => 'ดูคอนเสิร์ตทั้งหมด',
      ])

    @else
      {{-- จอกลาง: ตารางเลื่อนซ้ายขวาได้เมื่อแคบกว่าที่แต่ละช่องอยู่บรรทัดเดียวได้ | จอมือถือ: แต่ละคำสั่งซื้อแสดงเป็นการ์ด (ชื่อหัวข้อมาจาก data-label) --}}
      <div class="table-scroll">
      <table class="orders">
        <thead>
          <tr>
            <th>หมายเลขคำสั่งซื้อ</th>
            <th>คอนเสิร์ต / สถานที่</th>
            <th>วัน-เวลา แสดง</th>
            <th>โซน และ เลขที่นั่ง</th>
            <th>จำนวนตั๋ว</th>
            <th>วันที่ทำรายการ</th>
            <th>จำนวนเงินรวม</th>
          </tr>
        </thead>
        <tbody>
          @foreach($orders as $order)
          <tr>
            <td class="order-cell"><span class="order-id">{{ $order['order_code'] }}</span></td>
            <td class="concert-cell">
              <div class="concert-name" title="{{ $order['concert_name'] }}">{{ $order['concert_name'] }}</div>
              <div class="concert-venue" title="{{ $order['venue'] }}">{{ $order['venue'] }}</div>
            </td>
            <td class="info-cell" data-label="วัน-เวลา แสดง">{{ $order['event_datetime'] }}</td>
            <td class="info-cell" data-label="โซน และ เลขที่นั่ง">
              <div class="zone-list">
                @foreach($order['zones'] as $zone)
                  <div title="{{ $zone['name'] }} : {{ $zone['details'] }}">
                    {{ $zone['name'] }} : <strong>{{ $zone['details'] }}</strong>
                  </div>
                @endforeach
                @if($order['zones']->isEmpty())
                  –
                @endif
              </div>
            </td>
            <td class="info-cell" data-label="จำนวนตั๋ว"><span class="qty-badge">{{ $order['ticket_count'] }} ใบ</span></td>
            <td class="info-cell" data-label="วันที่ทำรายการ">{{ $order['order_date'] }}</td>
            <td class="amount">
              {{ $order['total_amount'] }} บาท
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
      </div>

      <div class="table-footer">
        @include('partials.pagination', ['paginator' => $orders, 'unit' => 'คำสั่งซื้อ'])
      </div>

    @endif

  </div>

@endsection
