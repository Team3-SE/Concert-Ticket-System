{{--
* seat-matrix.blade.php
พื้นที่แสดงผังที่นั่ง STAGE แถว และที่นั่งให้คลิกสลับสถานะว่าง/ไม่เปิดให้บริการ
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
<div class="bo-seat-matrix" data-seat-matrix>
    <div class="bo-seat-matrix__stage">STAGE</div>

    <p class="bo-seat-matrix__hint">
        คลิกที่บล็อกที่นั่ง เพื่อเปลี่ยนสถานะเป็น <strong>"ไม่เปิดให้บริการ (Unavailable)"</strong> (เช่น มุมอับหรือติดเสา)
    </p>

    <div class="bo-seat-matrix__scroll">
        <div class="bo-seat-matrix__grid" data-seat-grid>
            <p class="bo-help">กดปุ่ม "สร้างผัง" เพื่อแสดงผังที่นั่งและคลิกปิดที่นั่งที่ไม่เปิดให้บริการ</p>
        </div>
    </div>

    <div class="bo-seat-matrix__legend">
        <span class="bo-legend-item">
            <i class="bo-seat-dot is-available"></i> ว่าง
        </span>
        <span class="bo-legend-item">
            <i class="bo-seat-dot is-unavailable"></i> ไม่เปิดให้บริการ
        </span>
    </div>
</div>
