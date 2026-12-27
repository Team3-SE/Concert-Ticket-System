{{--
* step-seating.blade.php
ส่วนตั้งค่ารูปผังอ้างอิง รายการโซน ฟอร์มโซน โซนนั่ง โซนยืน และผังที่นั่ง (ขั้นที่ 2)
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 16/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
<div class="bo-card">
    <h2 class="bo-card__title">อัปโหลดรูปภาพผังอ้างอิงสำหรับผู้จองตั๋ว <span class="bo-required">*</span></h2>
    @include('partials.backoffice.image-dropzone', [
        'name' => 'seat_map',
        'id' => 'concert_seat_map',
        'accept' => '.jpg,.jpeg,.png,image/jpeg,image/png',
        'maxSizeMb' => config('concert.seat_map.max_size_mb', 5),
        'minWidth' => config('concert.seat_map.min_width', 400),
        'minHeight' => config('concert.seat_map.min_height', 400),
        'ratioLabel' => config('concert.seat_map.ratio_label', '1:1'),
        'currentUrl' => $concert?->seat_map_image_path ? \Illuminate\Support\Facades\Storage::url($concert->seat_map_image_path) : null,
        'required' => ($mode ?? 'create') === 'create',
    ])
    @error('seat_map')
        <span class="bo-error">{{ $message }}</span>
    @enderror
    @error('zones')
        <span class="bo-error">{{ $message }}</span>
    @enderror
</div>

<div class="bo-card">
    <div class="bo-card__header-row">
        <h2 class="bo-card__title">โซน</h2>
        <span class="bo-badge" data-zone-count>0 โซน</span>
    </div>

    <div class="cf-zone-list" data-zone-list>
        <p class="bo-help cf-zone-empty" data-zone-empty>ยังไม่มีโซนในระบบ กรุณาเพิ่มโซนอย่างน้อย 1 โซน</p>
    </div>
    <span class="bo-error" data-zones-error hidden>กรุณาเพิ่มโซนอย่างน้อย 1 โซนก่อนไปขั้นตอนถัดไป</span>
</div>

<div class="bo-card" data-zone-form-card>
    <div class="bo-card__header-row">
        <h2 class="bo-card__title" data-zone-form-title>กำหนดราคาและสร้างโซนความต้องการ</h2>
        <button type="button" class="bo-btn bo-btn--ghost" data-btn-reset-zone hidden>
            ยกเลิกการแก้ไข
        </button>
    </div>

    <div class="bo-grid bo-grid--4 cf-zone-meta-grid">
        <div class="bo-field">
            <label for="zone_name" class="bo-label">ชื่อโซน</label>
            <input
                type="text"
                id="zone_name"
                class="bo-input"
                placeholder="เช่น Zone A, VIP-Left"
                data-zone-name
            >
        </div>

        <div class="bo-field">
            <label for="zone_type" class="bo-label">ประเภทโซน</label>
            <select id="zone_type" class="bo-select" data-zone-type data-custom-select>
                <option value="SEATED">โซนนั่ง (Seating - ระบุผังที่นั่ง)</option>
                <option value="STANDING">โซนยืน (Standing - ไม่ระบุผังที่นั่ง)</option>
            </select>
        </div>

        <div class="bo-field">
            <label for="zone_price" class="bo-label">ราคาตั๋ว (บาท)</label>
            <input
                type="number"
                id="zone_price"
                min="0"
                step="1"
                class="bo-input cf-price-input"
                placeholder="เช่น 4500"
                data-zone-price
            >
        </div>

        <div class="bo-field">
            <label for="zone_color" class="bo-label">สีประจำโซน</label>
            <div class="cf-color-picker">
                <input
                    type="color"
                    id="zone_color"
                    class="cf-color-input"
                    value="{{ config('concert.default_zone_color', '#1D4ED8') }}"
                    data-zone-color
                >
                <span class="cf-color-hex" data-zone-color-hex>
                    คลิกเลือกสี
                </span>
            </div>
        </div>
    </div>
</div>

<div class="bo-card" data-grid-generator-card>
    <h2 class="bo-card__title">สร้างตารางผังที่นั่งจำลอง (Grid Seat Generator)</h2>

    <div class="cf-seated-builder" data-seated-builder>
        <div class="cf-builder-toolbar">
            <div class="bo-field">
                <label for="row_pattern" class="bo-label">เลือกรูปแบบแถว</label>
                <select id="row_pattern" class="bo-select" data-row-pattern data-custom-select>
                    <option value="ALPHA_SEQUENCE:1">(A - Z) A, B, C...</option>
                    <option value="ALPHA_SEQUENCE:2">(AA - ZZ) AA, AB, AC...</option>
                    <option value="ALPHA_SEQUENCE:3">(AAA - ZZZ) AAA, AAB, AAC...</option>
                    <option
                        value="PREFIX_AUTO_ALPHA"
                        data-custom-select-values="PREFIX_AUTO_ALPHA,CUSTOM_FULL"
                        data-custom-select-action="custom-rows"
                    >กำหนดเอง</option>
                    <option value="CUSTOM_FULL" data-custom-dropdown-hidden>กำหนดเอง</option>
                </select>
            </div>

            <div class="bo-field" data-row-start-field>
                <label for="row_start" class="bo-label">เลือกแถวเริ่มต้น</label>
                <input type="text" id="row_start" class="bo-input" value="A" data-row-start>
            </div>

            <div class="bo-field">
                <label for="seat_number_start" class="bo-label">เลือกที่นั่งเริ่มต้น</label>
                <input type="number" id="seat_number_start" class="bo-input" min="1" value="1" data-seat-number-start>
            </div>

            <div class="bo-field" data-total-rows-field>
                <label for="total_rows" class="bo-label">จำนวนแถว</label>
                <input type="number" id="total_rows" class="bo-input" min="1"
                    max="{{ config('concert.max_total_rows', 26) }}" value="10" data-total-rows>
            </div>

            <div class="bo-field">
                <label for="seats_per_row" class="bo-label">ที่นั่งต่อแถว</label>
                <input type="number" id="seats_per_row" class="bo-input" min="1"
                    max="{{ config('concert.max_seats_per_row', 40) }}" value="28" data-seats-per-row>
            </div>

            <div class="bo-field cf-builder-action">
                <button type="button" class="bo-btn bo-btn--primary" data-btn-generate-matrix>
                    สร้างผัง
                </button>
            </div>
        </div>

        @include('partials.backoffice.seat-matrix')
    </div>

    <div class="cf-standing-builder" data-standing-builder hidden>
        <div class="bo-grid bo-grid--1">
            <div class="bo-field">
                <label for="standing_capacity" class="bo-label">
                    จำนวนความจุสูงสุด (คน) <span class="bo-required">*</span>
                </label>
                <input
                    type="number"
                    id="standing_capacity"
                    min="1"
                    max="{{ config('concert.max_standing_capacity', 15000) }}"
                    step="1"
                    class="bo-input"
                    placeholder="ระบุจำนวนคน"
                    data-standing-capacity
                >
            </div>
        </div>

        <div class="cf-standing-box">
            <div class="cf-standing-info">
                <strong>STANDING / GENERAL ADMISSION (GA)</strong>
                <p class="bo-help">
                    โซนยืนระบบจะจัดการโควตาตามจำนวนความจุสูงสุดที่กำหนด และออกลำดับหมายเลขคิวตามลำดับการทำรายการจอง
                </p>
            </div>
            <div class="cf-standing-preview">
                <div class="cf-standing-stage">STAGE</div>
                <div class="cf-standing-floor">
                    <span data-standing-capacity-preview>พื้นที่รองรับผู้ชม (ระบุความจุสูงสุดด้านบน)</span>
                </div>
            </div>
        </div>
    </div>

    <span class="bo-error" data-zone-form-error hidden></span>

    <div class="cf-zone-submit-row cf-zone-submit-row--center">
        <button type="button" class="bo-btn bo-btn--primary cf-btn-add-zone" data-btn-save-zone>
            + ยืนยันเพิ่มโซนลงระบบ
        </button>
    </div>
</div>
<div class="bo-modal" data-custom-row-modal hidden>
    <div class="bo-modal__backdrop" data-close-custom-row></div>
    <div class="bo-modal__panel" role="dialog" aria-modal="true" aria-labelledby="customRowModalTitle">
        <div class="bo-modal__header">
            <h3 id="customRowModalTitle" class="bo-card__title">กำหนดชื่อที่นั่ง</h3>
        </div>

        <div class="bo-modal__body">
            <div class="cf-custom-mode-switch">
                <div class="cf-custom-mode-option">
                    <label class="cf-sale-card">
                        <input type="radio" name="custom_row_mode" value="PREFIX_AUTO_ALPHA" data-custom-mode>
                        <span class="cf-sale-card__content">
                            <strong>กำหนดตัวหน้าเอง</strong>
                            <small>ระบบจะสร้างชื่อแถวต่อท้ายด้วย A, B, C... ตัวอย่าง: AA, AB, AC</small>
                        </span>
                    </label>

                    <div class="bo-field" data-custom-prefix-box>
                        <label for="custom_row_prefix" class="bo-label">กรอกคำนำหน้า</label>
                        <input type="text" id="custom_row_prefix" class="bo-input" placeholder="เช่น A" data-custom-prefix>
                        <input type="number" id="custom_row_count" class="bo-input" min="1"
                            max="{{ config('concert.max_total_rows', 26) }}" value="3"
                            data-custom-count hidden>
                    </div>
                </div>

                <div class="cf-custom-mode-option">
                    <label class="cf-sale-card">
                        <input type="radio" name="custom_row_mode" value="CUSTOM_FULL" data-custom-mode>
                        <span class="cf-sale-card__content">
                            <strong>กำหนดเองทั้งหมด</strong>
                            <small>กรอก 1 บรรทัดต่อ 1 แถว เช่น VIP, VVIP, Platinum</small>
                        </span>
                    </label>

                    <div class="bo-field" data-custom-lines-box>
                        <label for="custom_row_lines" class="bo-label">กรอก 1 บรรทัดต่อ 1 แถว</label>
                        <textarea id="custom_row_lines" class="bo-textarea" rows="4" placeholder="กรอกชื่อแถวที่คุณต้องการ" data-custom-lines></textarea>
                    </div>
                </div>
                <span class="bo-error" data-custom-rows-error hidden></span>
            </div>
        </div>

        <div class="bo-modal__footer">
            <button type="button" class="bo-btn bo-btn--ghost" data-close-custom-row>ยกเลิก</button>
            <button type="button" class="bo-btn bo-btn--primary" data-apply-custom-rows>บันทึก</button>
        </div>
    </div>
</div>
