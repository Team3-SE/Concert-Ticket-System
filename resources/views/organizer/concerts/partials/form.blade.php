{{--
 * form.blade.php
 * ส่วนแบบฟอร์มสร้างคอนเสิร์ต 3 ขั้นตอนฝั่ง Organizer
 * @Author 67160308 สิรวิชญ์ สุภาผล
 * @Create Date 07/12/2569
 * @Update Date 20/12/2569 67160292 ธีรเมธ พลสาย
--}}
@php
    $mode = $mode ?? 'create';
    abort_unless($mode === 'create', 404, 'แบบฟอร์มนี้รองรับการสร้างคอนเสิร์ตเท่านั้น');
    $concert = $concert ?? null;
    $steps = $steps ?? [
        ['step' => 1, 'label' => 'สร้างคอนเสิร์ตใหม่'],
        ['step' => 2, 'label' => 'ตั้งค่าที่นั่งและราคาตั๋ว'],
        ['step' => 3, 'label' => 'ตั้งค่าการจำหน่ายและข้อจำกัดการขาย'],
    ];
    $initialStep = $initialStep ?? min(3, max(1, (int) old('_active_step', 1)));
    $initialZones = $initialZones ?? old('zones_json', '[]');
@endphp

<div class="bo-page" data-concert-form data-mode="{{ $mode }}" data-initial-step="{{ $initialStep }}">
    @include('partials.backoffice.stepper', [
        'steps' => $steps,
        'currentStep' => $initialStep,
    ])

    <div class="bo-page-header">
        <h1 class="bo-title" data-concert-form-title>
            สร้างคอนเสิร์ตใหม่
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
        action="{{ route('organizer.concerts.store') }}"
        enctype="multipart/form-data"
        novalidate
    >
        @csrf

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
                    data-confirm-target="concertFormConfirm"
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

    @include('partials.backoffice.confirm-dialog', [
        'id' => 'concertFormConfirm',
        'title' => 'ยืนยันการบันทึกข้อมูล',
        'message' => 'ข้อมูลของคอนเสิร์ตนี้จะถูกบันทึก',
        'confirmText' => 'ยืนยัน',
        'cancelText' => 'ยกเลิก',
    ])
</div>
