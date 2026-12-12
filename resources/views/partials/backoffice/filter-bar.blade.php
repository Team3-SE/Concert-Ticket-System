{{--
* filter-bar.blade.php
* แถบตัวกรองกลางของหลังบ้าน: ช่องค้นหา + dropdown (ฟอร์ม GET) ใช้ได้ทุกหน้าที่มีตาราง
* @Author 67160124 จิราณุ วรรณารักษ์
* @Create Date 09/12/2569
* @Update Date 09/12/2569 67160124 จิราณุ วรรณารักษ์
--}}
{{--
    ตัวแปรที่รับ:
    - $action       URL ของฟอร์ม เช่น route('admin.users.index')
    - $searchName   ชื่อ query ของช่องค้นหา (ค่าเริ่มต้น 'q')
    - $searchValue  ค่าค้นหาปัจจุบัน
    - $placeholder  ข้อความในช่องค้นหา
    - $selects      [['name' => 'role', 'value' => 'USER', 'options' => ['' => 'ทุกบทบาท', 'USER' => 'Customer']]]
--}}
@php
    $searchName = $searchName ?? 'q';
    $selects = $selects ?? [];
@endphp

<form method="GET" action="{{ $action }}" class="bo-filter-bar" role="search">
    <label class="bo-filter-bar__search">
        <svg class="bo-filter-bar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2" />
            <path d="M20 20l-3.5-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
        </svg>
        <span class="visually-hidden">ค้นหา</span>
        <input
            type="search"
            name="{{ $searchName }}"
            value="{{ $searchValue ?? '' }}"
            placeholder="{{ $placeholder ?? 'ค้นหา' }}"
            class="bo-filter-bar__input"
        >
    </label>

    @foreach ($selects as $select)
        @php
            $selectedValue = (string) ($select['value'] ?? '');
            $selectedLabel = $select['options'][$selectedValue] ?? reset($select['options']);
        @endphp

        {{-- dropdown กลาง: dropdown.js เปิด/ปิด ส่วน select.js ใส่ค่าแล้ว submit --}}
        <div class="bo-select" data-dropdown data-bo-select>
            <input type="hidden" name="{{ $select['name'] }}" value="{{ $selectedValue }}" data-bo-select-input>

            <button type="button" class="bo-select__toggle" data-dropdown-toggle aria-haspopup="listbox">
                <span data-bo-select-label>{{ $selectedLabel }}</span>
                <svg class="bo-select__chevron" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                </svg>
            </button>

            <ul class="bo-select__menu" data-dropdown-menu role="listbox" hidden>
                @foreach ($select['options'] as $optionValue => $optionLabel)
                    <li role="presentation">
                        <button
                            type="button"
                            role="option"
                            class="bo-select__option {{ (string) $optionValue === $selectedValue ? 'is-selected' : '' }}"
                            aria-selected="{{ (string) $optionValue === $selectedValue ? 'true' : 'false' }}"
                            data-bo-select-option
                            data-value="{{ $optionValue }}"
                        >{{ $optionLabel }}</button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</form>
