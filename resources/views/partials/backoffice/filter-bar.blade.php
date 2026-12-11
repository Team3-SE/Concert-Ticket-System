{{--
 * filter-bar.blade.php
 * แถบค้นหา + ตัวกรอง dropdown ในกรอบขาว (form method=GET) ใช้ร่วมกันทุกหน้าหลังบ้านที่มีตาราง
 * @Author 67160141 พรไพลิน ศรีภา
 * @Create Date 09/12/2569
 * @Update Date 10/12/2569 67160141 พรไพลิน ศรีภา
--}}
{{--
 * @include('partials.backoffice.filter-bar', [
 *     'action'      => route('organizer.buyers.index'),
 *     'search'      => $filters['q'],                       // ค่าที่พิมพ์ไว้ (ค้างไว้หลังค้นหา)
 *     'searchName'  => 'q',                                 // ไม่ส่ง = 'q'
 *     'placeholder' => 'ค้นหา Order ID, Ticket ID, ...',
 *     'maxlength'   => 120,                                 // ไม่ส่ง = 120
 *     'hidden'      => ['concert_id' => $concertId],         // ค่าที่ต้องส่งไปด้วยทุกครั้ง (ไม่แสดง)
 *     'filters'     => [                                    // dropdown เรียงจากซ้ายไปขวา
 *         ['name' => 'zone_id', 'value' => $filters['zone_id'], 'allLabel' => 'โซนทั้งหมด (Zones)', 'options' => [3 => 'ELF-1', ...],
 *          'colors' => [3 => '#1f3fa0', ...]],              // ไม่ส่งก็ได้: กล่องสีหน้าตัวเลือก
 *     ],
 * ])
 * - ตัวเลือกแรกของทุก dropdown คือ allLabel (ค่าว่าง = ไม่กรอง)
 * - กดเลือกแล้ว submit ทันที (js/backoffice/select.js), ช่องค้นหากด Enter เพื่อค้นหา
--}}
@php
  $searchName = $searchName ?? 'q';
  $search = (string) ($search ?? '');
  $placeholder = $placeholder ?? 'ค้นหา';
  $maxlength = $maxlength ?? 120;
  $hidden = $hidden ?? [];
  $filters = $filters ?? [];
@endphp

<form class="bo-filter-bar" method="GET" action="{{ $action }}" role="search">
  @foreach($hidden as $hiddenName => $hiddenValue)
    @if($hiddenValue !== null && $hiddenValue !== '')
      <input type="hidden" name="{{ $hiddenName }}" value="{{ $hiddenValue }}">
    @endif
  @endforeach

  <label class="bo-filter-bar__search">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path></svg>
    <input type="search" name="{{ $searchName }}" value="{{ $search }}" placeholder="{{ $placeholder }}"
           aria-label="{{ $placeholder }}" maxlength="{{ $maxlength }}" autocomplete="off" spellcheck="false">
  </label>

  @foreach($filters as $filter)
    @php
      $filterValue = (string) ($filter['value'] ?? '');
      $filterOptions = $filter['options'] ?? [];
      $filterColors = $filter['colors'] ?? [];
      $filterLabel = $filterOptions[$filterValue] ?? $filter['allLabel'];
    @endphp
    <div class="bo-select" data-dropdown data-select data-select-submit>
      <input type="hidden" name="{{ $filter['name'] }}" value="{{ $filterValue }}" data-select-input>
      <button class="bo-select__toggle" type="button" data-dropdown-toggle aria-haspopup="listbox" aria-expanded="false">
        <span class="bo-select__value">
          @isset($filterColors[$filterValue])
            <span class="bo-select__swatch" style="background: {{ $filterColors[$filterValue] }}" aria-hidden="true"></span>
          @endisset
          <span class="bo-select__label" data-select-label>{{ $filterLabel }}</span>
        </span>
        <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5"></path></svg>
      </button>
      <div class="bo-select__menu" role="listbox" data-dropdown-menu hidden>
        <button type="button" role="option" data-select-value=""
                @class(['bo-select__option', 'is-selected' => $filterValue === ''])>{{ $filter['allLabel'] }}</button>
        @foreach($filterOptions as $optionValue => $optionLabel)
          <button type="button" role="option" data-select-value="{{ $optionValue }}"
                  @class(['bo-select__option', 'bo-select__option--swatch' => isset($filterColors[$optionValue]), 'is-selected' => $filterValue === (string) $optionValue])>
            @isset($filterColors[$optionValue])
              <span class="bo-select__swatch" style="background: {{ $filterColors[$optionValue] }}" aria-hidden="true"></span>
            @endisset
            {{ $optionLabel }}
          </button>
        @endforeach
      </div>
    </div>
  @endforeach
</form>
