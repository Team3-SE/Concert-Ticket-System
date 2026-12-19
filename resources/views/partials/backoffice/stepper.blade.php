{{--
* stepper.blade.php
แถบแสดงขั้นตอนการทำงาน 1-2-3 สำหรับฟอร์มหลังบ้าน
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
@php
    $steps = $steps ?? [];
    $currentStep = (int) ($currentStep ?? 1);
@endphp
<nav class="bo-stepper" aria-label="ขั้นตอนการทำงาน" data-stepper data-current-step="{{ $currentStep }}">
    <ol class="bo-stepper__list">
        @foreach ($steps as $stepIndex => $stepItem)
            @php
                $stepNumber = (int) ($stepItem['step'] ?? ($stepIndex + 1));
                $stepLabel = $stepItem['label'] ?? "ขั้นตอนที่ {$stepNumber}";
                $stateClass = $stepNumber < $currentStep
                    ? 'is-completed'
                    : ($stepNumber === $currentStep ? 'is-active' : '');
            @endphp
            <li class="bo-stepper__item {{ $stateClass }}" data-stepper-item data-step="{{ $stepNumber }}">
                <button type="button" class="bo-stepper__trigger" data-stepper-jump="{{ $stepNumber }}">
                    <span class="bo-stepper__circle">{{ $stepNumber }}</span>
                    <span class="bo-stepper__label">{{ $stepLabel }}</span>
                </button>
            </li>
        @endforeach
    </ol>
</nav>


