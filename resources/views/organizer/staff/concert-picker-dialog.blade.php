{{--
 * concert-picker-dialog.blade.php
 * popup เลือกคอนเสิร์ตที่ Staff ตรวจตั๋วได้ ใช้ร่วมกันทุกแถว ส่งไป organizer.staff.concerts.update
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 21/12/2569
--}}
{{--
 * ใช้ $concertOptions จาก StaffController::index (รายการ ['id', 'name', 'date'] ของคอนเสิร์ตในองค์กร)
 * staff.js: ตอนเปิดใส่ action ของ Staff ที่เลือก (แทน __STAFF_ID__) และติ๊กคอนเสิร์ตที่มีสิทธิ์อยู่แล้ว, ค้นหา, เลือก/ล้างทั้งหมด
--}}
<dialog id="staffConcertPickerDialog" class="staff-dialog concert-picker-dialog" data-concert-picker-dialog aria-labelledby="concert-picker-title">
    <div class="staff-dialog-heading">
        <h2 id="concert-picker-title">เลือกคอนเสิร์ต</h2>
        <button type="button" class="staff-dialog-close" aria-label="ปิดหน้าต่าง" data-modal-close>&times;</button>
    </div>

    <form class="staff-dialog-form" data-concert-picker-form method="POST" data-url-template="{{ route('organizer.staff.concerts.update', ['staffId' => '__STAFF_ID__']) }}">
        @csrf
        @method('PUT')
        <div class="staff-form-field">
            <div class="concert-picker-search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path></svg>
                <input type="search" placeholder="ค้นหาคอนเสิร์ต..." aria-label="ค้นหาคอนเสิร์ต" data-concert-picker-search>
            </div>
        </div>

        <div class="concert-picker-toolbar">
            <button type="button" class="concert-picker-link" data-concert-select-all>เลือกทั้งหมด</button>
            <button type="button" class="concert-picker-link" data-concert-clear-all>ล้างทั้งหมด</button>
        </div>

        <div class="concert-picker-list" data-concert-picker-list>
            @foreach($concertOptions as $concert)
                <label class="concert-picker-item" data-concert-item data-concert-name="{{ mb_strtolower($concert['name']) }}">
                    <span class="concert-picker-left">
                        <input type="checkbox" name="concert_ids[]" value="{{ $concert['id'] }}" data-concert-checkbox>
                        <span class="concert-picker-name">{{ $concert['name'] }}</span>
                    </span>
                    <span class="concert-picker-date">{{ $concert['date'] }}</span>
                </label>
            @endforeach
        </div>

        <div class="staff-dialog-actions">
            <button type="button" class="staff-button staff-button--secondary" data-modal-close>ยกเลิก</button>
            <button type="submit" class="staff-button staff-button--primary">บันทึก</button>
        </div>
    </form>
</dialog>
