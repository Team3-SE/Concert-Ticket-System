{{--
* step-sale.blade.php
ส่วนตั้งค่าโหมดการเปิดจำหน่าย วันปิดขาย และจำนวนตั๋วสูงสุดต่อรายการ (ขั้นที่ 3)
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 10/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
@php
    $saleStart = $concert?->sale_start_datetime;
    $saleEnd = $concert?->sale_end_datetime;
    $defaultSaleMode = $concert?->status === 'UNPUBLISHED'
        ? 'unpublished'
        : ($saleStart?->isFuture() ? 'scheduled' : 'now');
    $saleMode = old('sale_mode', $defaultSaleMode);
    $maxTickets = (int) old('max_ticket_per_order', $concert->max_ticket_per_order ?? 4);
    $saleStartDate = old('sale_start_date', $saleStart?->format('Y-m-d') ?? '');
    $saleStartTime = old('sale_start_time', $saleStart?->format('H:i') ?? '');
    $saleEndDate = old('sale_end_date', $saleEnd?->format('Y-m-d') ?? '');
    $saleEndTime = old('sale_end_time', $saleEnd?->format('H:i') ?? '');
@endphp

<div class="bo-page-head">
    <div>
        <h1 class="bo-page-title">ตั้งค่าการจำหน่ายและข้อจำกัดการขาย</h1>
        <p class="bo-page-subtitle">กำหนดโหมดการเปิดจำหน่ายตั๋วและข้อจำกัดเชิงธุรกิจของคอนเสิร์ตนี้</p>
    </div>
</div>

<div class="cf-sale-layout" data-sale-mode-group>
    <div class="bo-card cf-sale-panel">
        <h2 class="bo-card__title">โหมดการเปิดจำหน่ายตั๋วเข้าระบบ</h2>

        <div class="cf-sale-modes--stack">
            <label class="cf-sale-card cf-sale-card--stack @if($saleMode === 'unpublished') is-selected @endif">
                <input
                    type="radio"
                    name="sale_mode"
                    value="unpublished"
                    data-sale-mode-radio
                    @checked($saleMode === 'unpublished')
                >
                <span class="cf-sale-card__content">
                    <strong>ยังไม่เผยแพร่ (Unpublished)</strong>
                    <small>ระบบจะยังไม่เปิดขายตั๋วบนหน้าเว็บไซต์ คุณสามารถกลับมาเลือกโหมดการจำหน่ายได้ภายหลังก่อนกดเผยแพร่จริง</small>
                </span>
            </label>

            <label class="cf-sale-card cf-sale-card--stack @if($saleMode === 'now') is-selected @endif">
                <input
                    type="radio"
                    name="sale_mode"
                    value="now"
                    data-sale-mode-radio
                    @checked($saleMode === 'now')
                >
                <span class="cf-sale-card__content">
                    <strong>เปิดจำหน่ายตั๋วทันที (Go Live Now)</strong>
                    <small>ระบบจะเปิดขายตั๋วบนหน้าเว็บไซต์ลูกค้าให้สั่งซื้อได้ทันทีหลังจากกดบันทึกหน้านี้</small>
                </span>
            </label>

            <label class="cf-sale-card cf-sale-card--stack @if($saleMode === 'scheduled') is-selected @endif">
                <input
                    type="radio"
                    name="sale_mode"
                    value="scheduled"
                    data-sale-mode-radio
                    @checked($saleMode === 'scheduled')
                >
                <span class="cf-sale-card__content">
                    <strong>ตั้งเวลาเปิดจำหน่ายล่วงหน้า (Scheduled Sale)</strong>
                    <small>ตั๋วจะยังไม่เปิดขายจนกว่าจะถึงกำหนดวันและเวลาที่ระบบล็อกอินไว้โดยอัตโนมัติ</small>

                    <div class="bo-grid bo-grid--2 cf-schedule-box" data-schedule-start-box @if($saleMode !== 'scheduled') hidden @endif>
                        <div class="bo-field">
                            <label for="sale_start_date" class="bo-label">วันที่เริ่มเปิดขาย</label>
                            @include('partials.backoffice.date-picker', [
                                'id' => 'sale_start_date',
                                'name' => 'sale_start_date',
                                'value' => $saleStartDate,
                                'placeholder' => 'ระบุวันที่เริ่มเปิดขาย',
                                'errorKey' => 'sale_start_date',
                                'inputAttributes' => ['data-sale-start-date' => ''],
                            ])
                            @error('sale_start_date')
                                <span class="bo-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="bo-field">
                            <label for="sale_start_time" class="bo-label">เวลาที่เริ่มเปิดขาย</label>
                            @include('partials.backoffice.time-picker', [
                                'id' => 'sale_start_time',
                                'name' => 'sale_start_time',
                                'value' => $saleStartTime,
                                'placeholder' => 'ระบุเวลาเริ่มเปิดขาย',
                                'errorKey' => 'sale_start_time',
                                'lang' => 'en-GB',
                                'inputAttributes' => ['data-sale-start-time' => ''],
                            ])
                            @error('sale_start_time')
                                <span class="bo-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </span>
            </label>
        </div>

        @error('sale_mode')
            <span class="bo-error">{{ $message }}</span>
        @enderror
    </div>

    <div class="bo-card cf-sale-panel">
        <h2 class="bo-card__title">ข้อจำกัดการขาย</h2>

        <div class="bo-field">
            <span class="bo-label">วัน-เวลา ปิดระบบจำหน่ายตั๋ว</span>
            <div class="bo-grid bo-grid--2">
                <div class="bo-field">
                    <label for="sale_end_date" class="bo-label" hidden>วันที่ปิดระบบจำหน่าย</label>
                    @include('partials.backoffice.date-picker', [
                        'id' => 'sale_end_date',
                        'name' => 'sale_end_date',
                        'value' => $saleEndDate,
                        'placeholder' => 'ระบุวันที่ปิดระบบจำหน่าย',
                        'errorKey' => 'sale_end_date',
                        'required' => true,
                        'inputAttributes' => ['data-sale-end-date' => ''],
                    ])
                    @error('sale_end_date')
                        <span class="bo-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="bo-field">
                    <label for="sale_end_time" class="bo-label" hidden>เวลาที่ปิดระบบจำหน่าย</label>
                    @include('partials.backoffice.time-picker', [
                        'id' => 'sale_end_time',
                        'name' => 'sale_end_time',
                        'value' => $saleEndTime,
                        'placeholder' => 'ระบุเวลาปิดระบบจำหน่าย',
                        'errorKey' => 'sale_end_time',
                        'required' => true,
                        'lang' => 'en-GB',
                        'inputAttributes' => ['data-sale-end-time' => ''],
                    ])
                    @error('sale_end_time')
                        <span class="bo-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>
            <small class="bo-help">ระบบจะปิดปุ่มกดซื้อตั๋วอัตโนมัติ (แนะนำให้ตั้งเวลาก่อนการแสดงจริง 24 ชั่วโมง เพื่อสรุปยอดคลังบัตร)</small>
        </div>

        <div class="bo-field cf-max-ticket-field">
            <label for="max_ticket_per_order" class="bo-label">จำกัดจำนวนตั๋วสูงสุดต่อ 1 การทำรายการ (Per Transaction)</label>
            <select
                id="max_ticket_per_order"
                name="max_ticket_per_order"
                class="bo-select cf-max-ticket-select @error('max_ticket_per_order') is-invalid @enderror"
                data-custom-select
                data-max-ticket
                required
            >
                @for ($ticketLimit = 1; $ticketLimit <= 4; $ticketLimit++)
                    <option value="{{ $ticketLimit }}" @selected($maxTickets === $ticketLimit)>{{ $ticketLimit }}</option>
                @endfor
            </select>
            <small class="bo-help">ระบุจำนวนตั๋วสูงสุดที่ 1 บัญชีผู้ใช้งานสามารถกดซื้อได้ในคราวเดียว</small>
            @error('max_ticket_per_order')
                <span class="bo-error">{{ $message }}</span>
            @enderror
        </div>

        <span class="bo-error" data-sale-error hidden></span>
    </div>
</div>
