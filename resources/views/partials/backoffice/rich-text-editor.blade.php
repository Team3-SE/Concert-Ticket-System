{{--
* rich-text-editor.blade.php
คอมโพเนนต์แก้ไขข้อความจัดรูปแบบพร้อมแถบเครื่องมือและ hidden input สำหรับส่งฟอร์ม
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
@php
    $name = $name ?? 'description';
    $id = $id ?? 'rich_text_' . $name;
    $value = $value ?? '';
    $minFontSize = (int) ($minFontSize ?? 12);
    $maxFontSize = (int) ($maxFontSize ?? 32);
@endphp
<div class="bo-rte" data-rich-text data-min-size="{{ $minFontSize }}" data-max-size="{{ $maxFontSize }}">
    <div class="bo-rte__toolbar" role="toolbar" aria-label="เครื่องมือจัดรูปแบบข้อความ">
        <div class="bo-rte__size-picker" data-rte-size-picker>
            <button
                type="button"
                class="bo-select bo-rte__font-size"
                data-rte-size-trigger
                aria-haspopup="listbox"
                aria-expanded="false"
            >
                <span data-rte-size-label>ขนาดตัวอักษร</span>
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5" /></svg>
            </button>
            <div class="bo-rte__size-menu" data-rte-size-menu role="listbox" aria-label="ขนาดตัวอักษร" hidden>
            @for ($fontSize = $minFontSize; $fontSize <= $maxFontSize; $fontSize += 2)
                <button type="button" class="bo-rte__size-option" data-rte-size-option="{{ $fontSize }}" role="option" aria-selected="false">{{ $fontSize }} px</button>
            @endfor
            </div>
        </div>

        <button type="button" class="bo-rte__btn" data-rte-cmd="bold" title="ตัวหนา"><strong>B</strong></button>
        <button type="button" class="bo-rte__btn" data-rte-cmd="italic" title="ตัวเอียง"><em>I</em></button>
        <button type="button" class="bo-rte__btn" data-rte-cmd="underline" title="ขีดเส้นใต้"><u>U</u></button>
        <button type="button" class="bo-rte__btn" data-rte-cmd="strikeThrough" title="ขีดทับ"><s>S</s></button>

        <span class="bo-rte__divider"></span>

        <button type="button" class="bo-rte__btn" data-rte-cmd="justifyLeft" title="จัดชิดซ้าย">⇤</button>
        <button type="button" class="bo-rte__btn" data-rte-cmd="justifyCenter" title="จัดกึ่งกลาง">↔</button>
        <button type="button" class="bo-rte__btn" data-rte-cmd="justifyRight" title="จัดชิดขวา">⇥</button>

        <span class="bo-rte__divider"></span>

        <button type="button" class="bo-rte__btn" data-rte-cmd="insertUnorderedList" title="รายการแบบจุด">&bull; รายการ</button>
        <button type="button" class="bo-rte__btn" data-rte-cmd="insertOrderedList" title="รายการแบบตัวเลข">1. รายการ</button>
        <button type="button" class="bo-rte__btn" data-rte-clear title="ล้างรูปแบบ">ล้างรูปแบบ</button>
    </div>

    <div
        id="{{ $id }}"
        class="bo-rte__editor"
        contenteditable="true"
        data-rte-editor
        data-initial-html="{{ $value }}"
    ></div>

    <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-rte-input>
</div>
