{{--
* concert-form.blade.php
เปลือกหน้าฟอร์มสร้างและแก้ไขคอนเสิร์ต 3 ขั้นตอนฝั่ง Front-End
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
@extends('layouts.backoffice')

@section('body_class', 'page-organizer-concert-form')

@section('content')
@php
    $mode = $mode ?? 'create';
    $concert = $concert ?? null;
    $steps = [
        ['step' => 1, 'label' => 'สร้างคอนเสิร์ตใหม่'],
        ['step' => 2, 'label' => 'ตั้งค่าผังที่นั่งและราคาตั๋ว'],
        ['step' => 3, 'label' => 'ตั้งค่าการจำหน่ายและข้อจำกัดการขาย'],
    ];
    $initialStep = min(3, max(1, (int) old('_active_step', 1)));
    $initialZones = old('zones_json');
    if ($initialZones === null && $concert) {
        $initialZones = $concert->zones->map(function ($zone) {
            $matrixRows = $zone->zone_type === 'SEATED'
                ? $zone->seats->groupBy('row')->map(function ($seats, $rowLabel) {
                    return [
                        'row' => (string) $rowLabel,
                        'seats' => $seats->map(function ($seat) use ($rowLabel) {
                            return [
                                'key' => $rowLabel . '-' . $seat->number,
                                'row' => (string) $rowLabel,
                                'number' => (int) $seat->number,
                                'status' => $seat->seat_status,
                            ];
                        })->values(),
                    ];
                })->values()
                : [];

            return [
                'name' => $zone->name,
                'zone_type' => $zone->zone_type,
                'price' => (float) $zone->price,
                'color' => $zone->color,
                'capacity' => (int) $zone->capacity,
                'total_rows' => $zone->total_rows,
                'seats_per_row' => $zone->seats_per_row,
                'seat_number_start' => $zone->seat_number_start,
                'row_alphabet_start' => $zone->row_alphabet_start,
                'pattern_type' => $zone->pattern_type,
                'prefix' => $zone->prefix,
                'custom_items' => $zone->custom_items ?? [],
                'matrix_rows' => $matrixRows,
                'unavailable_seats' => collect($matrixRows)->flatMap(function ($row) {
                    return collect($row['seats'])->where('status', 'UNAVAILABLE')->pluck('key');
                })->values(),
            ];
        })->values()->toJson();
    }
    $initialZones = $initialZones ?? '[]';
@endphp

<div class="bo-page" data-concert-form data-mode="{{ $mode }}" data-initial-step="{{ $initialStep }}">
    @include('partials.backoffice.stepper', [
        'steps' => $steps,
        'currentStep' => $initialStep,
    ])

    <div class="bo-page-header">
        <h1 class="bo-title">
            {{ $mode === 'edit' ? 'แก้ไขคอนเสิร์ต' : 'สร้างคอนเสิร์ตใหม่' }}
        </h1>
    </div>

    @if (session('success'))
        <div class="bo-alert bo-alert--ok" role="alert">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="bo-alert bo-alert--error" role="alert">
            <strong>กรุณาตรวจสอบข้อมูลที่กรอก</strong>
            <ul>
                @foreach ($errors->all() as $errorMessage)
                    <li>{{ $errorMessage }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form
        id="concertForm"
        method="POST"
        action="{{ $mode === 'edit' && isset($concert->id) ? route('organizer.concerts.update', $concert->id) : (Route::has('organizer.concerts.store') ? route('organizer.concerts.store') : '#') }}"
        enctype="multipart/form-data"
        novalidate
    >
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <input type="hidden" name="_active_step" value="{{ $initialStep }}" data-active-step-input>
        <input type="hidden" name="zones_json" value="{{ $initialZones }}" data-zones-json>

        {{-- Start: Step 1 Panel --}}
        <section class="bo-step-panel" data-step-panel="1" @if($initialStep !== 1) hidden @endif>
            @include('organizer.concerts.partials.step-info', ['concert' => $concert, 'mode' => $mode])
        </section>
        {{-- --- End: Step 1 Panel --- --}}

        {{-- Start: Step 2 Panel --}}
        <section class="bo-step-panel" data-step-panel="2" @if($initialStep !== 2) hidden @endif>
            @include('organizer.concerts.partials.step-seating', ['concert' => $concert, 'mode' => $mode])
        </section>
        {{-- --- End: Step 2 Panel --- --}}

        {{-- Start: Step 3 Panel --}}
        <section class="bo-step-panel" data-step-panel="3" @if($initialStep !== 3) hidden @endif>
            @include('organizer.concerts.partials.step-sale', ['concert' => $concert])
        </section>
        {{-- --- End: Step 3 Panel --- --}}

        <div class="bo-form-actions" data-step-actions>
            <a
                href="{{ Route::has('organizer.concerts.index') ? route('organizer.concerts.index') : '#' }}"
                class="bo-btn bo-btn--secondary"
                data-btn-back-list
            >
                ย้อนกลับ
            </a>

            <button
                type="button"
                class="bo-btn bo-btn--secondary"
                data-btn-prev
                hidden
            >
                ย้อนกลับ
            </button>

            <div class="bo-form-actions__right">
                <button
                    type="button"
                    class="bo-btn bo-btn--primary"
                    data-btn-next
                >
                    ถัดไป
                </button>

                <button
                    type="submit"
                    class="bo-btn bo-btn--primary"
                    data-btn-submit
                    data-confirm="true"
                    data-confirm-title="ยืนยันการบันทึกข้อมูล"
                    data-confirm-message="ข้อมูลของคอนเสิร์ตนี้จะถูกบันทึก"
                    data-confirm-label="ยืนยัน"
                    hidden
                >
                    บันทึก
                </button>
            </div>
        </div>
    </form>

    @include('partials.backoffice.confirm-dialog')
</div>
@endsection
