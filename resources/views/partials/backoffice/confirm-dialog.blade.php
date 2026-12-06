{{--
* confirm-dialog.blade.php
หน้าต่างยืนยันการทำรายการกลางสำหรับฟอร์มหลังบ้าน
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
<div class="bo-confirm" data-confirm-dialog hidden role="dialog" aria-modal="true" aria-labelledby="boConfirmTitle">
    <div class="bo-confirm__backdrop" data-confirm-cancel></div>
    <div class="bo-confirm__panel">
        <h3 id="boConfirmTitle" class="bo-confirm__title" data-confirm-title>ยืนยันการทำรายการ</h3>
        <p class="bo-confirm__message" data-confirm-message>คุณต้องการดำเนินการต่อใช่หรือไม่?</p>
        <div class="bo-confirm__actions">
            <button type="button" class="bo-btn bo-btn--secondary" data-confirm-cancel>ยกเลิก</button>
            <button type="button" class="bo-btn bo-btn--primary" data-confirm-ok>ยืนยัน</button>
        </div>
    </div>
</div>
