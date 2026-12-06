/**
 * stepper.js
 * ควบคุมการสลับขั้นตอนฟอร์ม การตรวจสอบก่อนข้ามขั้น และการเปิดขั้นที่มีข้อผิดพลาดแรก
 * Author: 67160298 พิชัย ทองพงษ์พันธ์
 * Created: 04/12/2569
 * Updated: 04/12/2569 67160298 พิชัย ทองพงษ์พันธ์
 */
export function initStepper(rootElement, options = {}) {
    if (!rootElement) {
        return null;
    }

    const stepperElement = rootElement.querySelector('[data-stepper]');
    const stepPanels = Array.from(rootElement.querySelectorAll('[data-step-panel]'));
    const activeStepInput = rootElement.querySelector('[data-active-step-input]');
    const prevButton = rootElement.querySelector('[data-btn-prev]');
    const nextButton = rootElement.querySelector('[data-btn-next]');
    const submitButton = rootElement.querySelector('[data-btn-submit]');
    const backListButton = rootElement.querySelector('[data-btn-back-list]');

    const totalSteps = stepPanels.length;
    let currentStep = Number(rootElement.dataset.initialStep || stepperElement?.dataset.currentStep || 1);

    function updateStepperUi() {
        stepPanels.forEach((panelElement) => {
            const panelStep = Number(panelElement.dataset.stepPanel);
            panelElement.hidden = panelStep !== currentStep;
        });

        if (stepperElement) {
            stepperElement.dataset.currentStep = String(currentStep);
            stepperElement.querySelectorAll('[data-stepper-item]').forEach((itemElement) => {
                const itemStep = Number(itemElement.dataset.step);
                itemElement.classList.toggle('is-active', itemStep === currentStep);
                itemElement.classList.toggle('is-completed', itemStep < currentStep);
            });
        }

        if (activeStepInput) {
            activeStepInput.value = String(currentStep);
        }

        if (backListButton) {
            backListButton.hidden = currentStep !== 1;
        }
        if (prevButton) {
            prevButton.hidden = currentStep === 1;
        }
        if (nextButton) {
            nextButton.hidden = currentStep >= totalSteps;
        }
        if (submitButton) {
            submitButton.hidden = currentStep !== totalSteps;
        }
    }

    async function goToStep(targetStep, skipValidation = false) {
        const nextStep = Math.max(1, Math.min(totalSteps, Number(targetStep) || 1));
        if (nextStep === currentStep) {
            updateStepperUi();
            return true;
        }

        if (!skipValidation && nextStep > currentStep && typeof options.validateStep === 'function') {
            for (let stepNumber = currentStep; stepNumber < nextStep; stepNumber += 1) {
                const isStepValid = await options.validateStep(stepNumber);
                if (!isStepValid) {
                    return false;
                }
            }
        }

        currentStep = nextStep;
        updateStepperUi();
        if (typeof options.onStepChange === 'function') {
            options.onStepChange(currentStep);
        }
        return true;
    }

    nextButton?.addEventListener('click', () => {
        goToStep(currentStep + 1, false);
    });

    prevButton?.addEventListener('click', () => {
        goToStep(currentStep - 1, true);
    });

    stepperElement?.querySelectorAll('[data-stepper-jump]').forEach((jumpButton) => {
        jumpButton.addEventListener('click', () => {
            const targetStep = Number(jumpButton.dataset.stepperJump);
            goToStep(targetStep, targetStep < currentStep);
        });
    });

    const firstInvalidPanel = stepPanels.find(
        (panelElement) => panelElement.querySelector('.is-invalid, .bo-error:not([hidden])')
    );
    if (firstInvalidPanel) {
        currentStep = Number(firstInvalidPanel.dataset.stepPanel) || currentStep;
    }

    updateStepperUi();

    return {
        goToStep,
        getCurrentStep: () => currentStep,
    };
}
