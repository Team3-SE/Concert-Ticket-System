{{--
* seat-matrix.blade.php
พื้นที่แสดงผังที่นั่ง STAGE แถว และที่นั่งให้คลิกสลับสถานะว่าง/ไม่เปิดให้บริการ
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 16/12/2569 67160298 พิชัย ทองพงษ์พันธ์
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
            <i class="bo-seat-dot is-unavailable" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="bo-seat-dot__icon">
                    <path fill="currentColor" d="M18.3 5.71a1 1 0 0 0-1.41 0L12 10.59 7.11 5.7A1 1 0 0 0 5.7 7.11L10.59 12 5.7 16.89a1 1 0 1 0 1.41 1.41L12 13.41l4.89 4.89a1 1 0 0 0 1.41-1.41L13.41 12l4.89-4.89a1 1 0 0 0 0-1.4z"/>
                </svg>
            </i> ไม่เปิดให้บริการ
        </span>
    </div>
</div>
