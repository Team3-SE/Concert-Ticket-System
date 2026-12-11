{{--
 * seat-map.blade.php
 * ผังที่นั่งแสดงสถานะ: ป้าย STAGE, เลขคอลัมน์ด้านบน, ตัวอักษรแถวซ้าย-ขวา, ช่องสีตามสถานะ และแถบ legend
 * @Author 67160141 พรไพลิน ศรีภา
 * @Create Date 09/12/2569
 * @Update Date 09/12/2569 67160141 พรไพลิน ศรีภา
--}}
{{--
 * ช่องที่นั่งวาดด้วย js/backoffice/seat-map.js (ข้อมูลจาก $seatMap ตอนโหลดหน้า หรือจาก JSON ที่ fetch มาทีหลัง)
 * (คนละอย่างกับ seat-matrix ของหน้าสร้างคอนเสิร์ต ซึ่งใช้ตั้งผังตอนสร้างโซน)
 * @include('partials.backoffice.seat-map', [
 *     'id'         => 'reissueSeatMap',
 *     'seatMap'    => $seatMap,     // ไม่ส่ง = กล่องว่าง รอ JS เรียก renderSeatMap()
 *     'selectable' => true,         // true = คลิกช่องว่างเพื่อเลือก (ส่ง event "seat-map:select")
 *     'legend'     => 'reissue',    // 'sales' (ค่าเริ่มต้น) หรือ 'reissue' (เพิ่ม ที่นั่งปัจจุบัน / ที่นั่งที่เลือก)
 *     'stage'      => false,        // false = ไม่แสดงป้าย STAGE (ค่าเริ่มต้น true)
 * ])
 * รูปแบบ $seatMap (เหมือน JSON จาก SeatMapService::forZone):
 *   ['zone' => ['id' => 3, 'name' => 'ELF-2', 'color' => '#4d7ee0'], 'columns' => 20, 'currentSeatId' => 120,
 *    'rows' => [['label' => 'A', 'seats' => [['id' => 101, 'number' => 1, 'label' => 'A1', 'status' => 'AVAILABLE'], ...]], ...]]
 *   status = AVAILABLE | SOLD | LOCKED | DISABLED (ค่าจาก Seat::displayStatus())
--}}
@php
  $legend = $legend ?? 'sales';
  $selectable = $selectable ?? false;
  $stage = $stage ?? true;
@endphp
<div class="bo-seat-map" id="{{ $id }}" data-seat-map
     @if($selectable) data-seat-map-selectable @endif
     @unless($stage) data-seat-map-no-stage @endunless
     @isset($seatMap) data-seat-map-initial="{{ json_encode($seatMap, JSON_UNESCAPED_UNICODE) }}" @endisset>
  <div class="bo-seat-map__scroll">
    <div class="bo-seat-map__board" data-seat-map-board>
      <p class="bo-seat-map__empty">กำลังโหลดผังที่นั่ง…</p>
    </div>
  </div>

  <div class="bo-seat-map__legend">
    <span class="bo-seat-map__legend-item"><span class="bo-seat bo-seat--available" data-seat-map-legend-zone></span>ว่าง</span>
    <span class="bo-seat-map__legend-item"><span class="bo-seat bo-seat--sold"></span>ขายแล้ว</span>
    <span class="bo-seat-map__legend-item"><span class="bo-seat bo-seat--locked"></span>กำลังทำรายการ</span>
    <span class="bo-seat-map__legend-item">
      <span class="bo-seat bo-seat--disabled">
        <svg viewBox="0 0 24 24" class="bo-seat__icon" aria-hidden="true"><path fill="currentColor" d="M18.3 5.71a1 1 0 0 0-1.41 0L12 10.59 7.11 5.7A1 1 0 0 0 5.7 7.11L10.59 12 5.7 16.89a1 1 0 1 0 1.41 1.41L12 13.41l4.89 4.89a1 1 0 0 0 1.41-1.41L13.41 12l4.89-4.89a1 1 0 0 0 0-1.4z"/></svg>
      </span>ไม่เปิดให้บริการ
    </span>
    @if($legend === 'reissue')
      <span class="bo-seat-map__legend-item"><span class="bo-seat bo-seat--current"><span class="bo-seat__swap" aria-hidden="true">⇆</span></span>ที่นั่งปัจจุบัน</span>
      <span class="bo-seat-map__legend-item"><span class="bo-seat bo-seat--selected" data-seat-map-legend-zone></span>ที่นั่งที่เลือก</span>
    @endif
  </div>
</div>
