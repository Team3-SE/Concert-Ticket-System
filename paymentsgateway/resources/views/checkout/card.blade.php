<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ชำระเงิน - paymock</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --ink:#14213d; --muted:#5b667a; --line:#d5dbe6; --paper:#eef1f6; --card:#fff; --accent:#1f4fd8; --accent-d:#173ba8; --err:#b3261e; --ok:#1b7f5c; --warn-bg:#fff4d6; --warn-ink:#6b4e00; }
        @media (prefers-color-scheme: dark) { :root { --ink:#e8ecf5; --muted:#9aa5ba; --line:#33405a; --paper:#0e1526; --card:#16203a; --accent:#6b8cff; --accent-d:#8aa3ff; --err:#ff8a80; --ok:#5fd0a3; --warn-bg:#3a3012; --warn-ink:#f3d98a; } }
        * { box-sizing:border-box; }
        html, body { margin:0; }
        body { font-family:"IBM Plex Sans Thai",system-ui,sans-serif; background:var(--paper); color:var(--ink); font-size:16px; line-height:1.55; min-height:100vh; display:flex; flex-direction:column; align-items:center; padding:0 max(16px,env(safe-area-inset-right)) 32px max(16px,env(safe-area-inset-left)); }
        .wrap { width:100%; max-width:480px; margin:28px auto 0; }
        .layout { display:block; } .side { margin-bottom:16px; }
        /* แท็บเล็ตแนวตั้ง: ขยายความกว้างฟอร์มให้อ่านและกดง่ายขึ้น */
        @media (min-width:640px) { .wrap { max-width:600px; margin-top:40px; } .card { padding:28px; } }
        /* แท็บเล็ตแนวนอน / คอมพิวเตอร์: แบ่ง 2 คอลัมน์ ซ้ายสรุปรายการ (ค้างอยู่ขณะเลื่อน) ขวาฟอร์มชำระเงิน */
        @media (min-width:900px) { .wrap { max-width:980px; } .layout { display:grid; grid-template-columns:minmax(280px,2fr) 3fr; gap:24px; align-items:start; } .side { position:sticky; top:24px; margin-bottom:0; } .summary { margin-bottom:0; } .card { padding:32px; } }
        @media (min-width:1400px) { body { font-size:17px; } .wrap { max-width:1060px; margin-top:56px; } }
        /* จอเล็กมาก (เช่น 320px) */
        @media (max-width:380px) { .card { padding:18px; } .summary .amount { font-size:30px; } .logo { font-size:18px; } .secure { font-size:12px; } .row { gap:8px; } }
        /* จอเตี้ย (มือถือแนวนอน) */
        @media (max-height:520px) and (orientation:landscape) { .wrap { margin-top:12px; } }
        header { display:flex; align-items:center; justify-content:space-between; margin-bottom:20px; }
        .logo { display:flex; align-items:center; gap:10px; font-weight:700; font-size:20px; letter-spacing:-.01em; }
        .logo svg { width:30px; height:30px; }
        .secure { display:flex; align-items:center; gap:6px; font-size:13px; color:var(--muted); }
        .secure svg { width:15px; height:15px; color:var(--ok); }
        .card { background:var(--card); border:1px solid var(--line); border-radius:8px; padding:24px; }
        .summary { margin-bottom:16px; }
        .summary .merchant { color:var(--muted); font-size:14px; }
        .summary .amount { font-size:clamp(30px,5vw,40px); font-weight:700; letter-spacing:-.02em; margin:2px 0 10px; }
        .summary dl { margin:0; border-top:1px solid var(--line); padding-top:10px; display:grid; grid-template-columns:auto 1fr; gap:4px 16px; font-size:14px; }
        .summary dt { color:var(--muted); } .summary dd { margin:0; text-align:right; overflow-wrap:anywhere; }
        h2 { font-size:17px; margin:0 0 16px; font-weight:600; }
        .field { margin-bottom:16px; }
        label { display:block; font-size:14px; font-weight:500; margin-bottom:6px; }
        .input { position:relative; }
        input { width:100%; height:46px; padding:0 14px; font:inherit; color:var(--ink); background:var(--card); border:1px solid var(--line); border-radius:6px; transition:border-color .15s,box-shadow .15s; }
        input::placeholder { color:var(--muted); opacity:.7; } input:hover { border-color:var(--muted); }
        input:focus-visible { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 25%,transparent); }
        .field.invalid input { border-color:var(--err); } .msg { display:none; color:var(--err); font-size:13px; margin-top:5px; } .field.invalid .msg { display:block; }
        .brand { position:absolute; right:12px; top:50%; transform:translateY(-50%); font-size:12px; font-weight:700; color:var(--accent); pointer-events:none; }
        .row { display:grid; grid-template-columns:1fr 1fr; gap:12px; } .hint { font-size:13px; color:var(--muted); margin-top:5px; }
        button.pay { width:100%; height:50px; border:0; border-radius:6px; background:var(--accent); color:#fff; font:inherit; font-weight:600; font-size:16px; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:10px; transition:background .15s; }
        @media (prefers-color-scheme:dark) { button.pay { color:#0e1526; } }
        button.pay:hover { background:var(--accent-d); } button.pay:focus-visible { outline:3px solid color-mix(in srgb,var(--accent) 40%,transparent); outline-offset:2px; } button.pay:disabled { opacity:.7; cursor:not-allowed; }
        .spin { width:18px; height:18px; border:2px solid currentColor; border-right-color:transparent; border-radius:50%; animation:spin .7s linear infinite; display:none; } .loading .spin { display:block; } @keyframes spin { to { transform:rotate(360deg); } }
        .cancel { display:block; text-align:center; margin-top:14px; font-size:14px; color:var(--muted); } .cancel:hover { color:var(--ink); }
        .accepted { display:flex; gap:6px; justify-content:center; margin-top:20px; } .chip { border:1px solid var(--line); border-radius:4px; padding:2px 8px; font-size:12px; font-weight:600; color:var(--muted); }
        .notice { margin-bottom:16px; padding:10px 12px; border-radius:6px; font-size:13px; } .notice.error { background:#fdeceb; color:var(--err); border:1px solid color-mix(in srgb,var(--err) 30%,transparent); } .notice.info { background:var(--warn-bg); color:var(--warn-ink); border:1px solid color-mix(in srgb,var(--warn-ink) 25%,transparent); }
        footer { margin-top:18px; text-align:center; font-size:13px; color:var(--muted); } footer a { color:var(--muted); margin:0 8px; }
        @media (prefers-reduced-motion:reduce) { .spin { animation-duration:2s; } }
    </style>
</head>
<body>
<main class="wrap">
    <header>
        <div class="logo">
            <svg viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="7" fill="#1f4fd8"/><path d="M9 23V9h7.2c3 0 4.8 1.7 4.8 4.2S19.2 17.4 16.2 17.4H12.8V23H9zm3.8-8.7h3.1c1.2 0 1.9-.6 1.9-1.6s-.7-1.6-1.9-1.6h-3.1v3.2z" fill="#fff"/></svg>
            paymock
        </div>
        <div class="secure"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>เข้ารหัส SSL/TLS</div>
    </header>

    <div class="layout">
    <aside class="side">
    <section class="card summary" aria-label="สรุปรายการ">
        <div class="merchant">PayMock Secure Checkout</div>
        <div class="amount">฿{{ number_format($payment->amount, 2) }}</div>
        <dl>
            <dt>เลขที่คำสั่งซื้อ</dt><dd>{{ $payment->order_ref }}</dd>
            <dt>รายการ</dt><dd>ชำระเงินผ่านบัตรเครดิต/เดบิต</dd>
        </dl>
    </section>
    </aside>
    <div class="main">

    @php
        $failureMessages = [
            'card_declined'      => 'บัตรถูกปฏิเสธ กรุณาลองบัตรอื่น',
            'insufficient_funds' => 'วงเงินในบัตรไม่เพียงพอ',
            'expired_card'       => 'บัตรหมดอายุ',
            'incorrect_cvc'      => 'รหัส CVC ไม่ถูกต้อง',
            'processing_error'   => 'ระบบชำระเงินขัดข้องชั่วคราว กรุณาลองใหม่อีกครั้ง',
            'fraud_suspected'    => 'ระบบตรวจพบความเสี่ยงในการทำรายการ กรุณาติดต่อผู้ให้บริการ',
            'cancelled'          => 'รายการถูกยกเลิก',
        ];
        $paymentFailed = $payment->status === 'FAILED';
    @endphp
    @if($paymentFailed)
        <div class="notice error" role="alert">
            <strong>ชำระเงินไม่สำเร็จ:</strong>
            {{ $failureMessages[$payment->failure_code] ?? 'ไม่สามารถดำเนินการชำระเงินได้ กรุณาลองใหม่อีกครั้ง' }}
        </div>
    @endif
    @if(session('error'))<div class="notice error" role="alert">{{ session('error') }}</div>@endif
    @if(session('info'))<div class="notice info" role="status">{{ session('info') }}</div>@endif

    <section class="card">
        <h2>ชำระด้วยบัตรเครดิต/เดบิต</h2>
        <form id="payment-form" action="{{ route('payments.process', $payment->public_id) }}" method="POST" novalidate>
            @csrf
            <div class="field" id="g-num">
                <label for="num">หมายเลขบัตร</label>
                <div class="input"><input id="num" name="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="1234 5678 9012 3456" maxlength="23" value="{{ old('card_number', request('card')) }}" required><span class="brand" id="brand"></span></div>
                <div class="msg">หมายเลขบัตรไม่ถูกต้อง กรุณาตรวจสอบอีกครั้ง</div>
                @error('card_number')<div class="msg" style="display:block">{{ $message }}</div>@enderror
            </div>
            <div class="row">
                <div class="field" id="g-exp"><label for="exp">วันหมดอายุ</label><input id="exp" name="expiry" inputmode="numeric" autocomplete="cc-exp" placeholder="MM/YY" maxlength="5" value="{{ old('expiry', '12/28') }}" required><div class="msg">บัตรหมดอายุหรือรูปแบบไม่ถูกต้อง</div></div>
                <div class="field" id="g-cvv"><label for="cvv">CVV/CVC</label><input id="cvv" name="cvc" type="password" inputmode="numeric" autocomplete="cc-csc" placeholder="•••" maxlength="4" required><div class="msg">กรอกรหัส 3-4 หลัก</div></div>
            </div>
            <div class="hint" style="margin:-8px 0 16px">CVV คือเลข 3 หลักด้านหลังบัตร (Amex เป็นเลข 4 หลักด้านหน้า)</div>
            <div class="field" id="g-name"><label for="name">ชื่อบนบัตร</label><input id="name" name="cardholder" autocomplete="cc-name" placeholder="SOMCHAI JAIDEE" style="text-transform:uppercase" value="{{ old('cardholder', 'JOHN DOE') }}" required><div class="msg">กรอกชื่อภาษาอังกฤษตามที่ปรากฏบนบัตร</div></div>
            <button class="pay" id="btn" type="submit"><span class="spin"></span><span id="btn-t">ชำระเงิน ฿{{ number_format($payment->amount, 2) }}</span></button>
            @if($payment->return_url)<a class="cancel" href="{{ $payment->return_url }}">ยกเลิกและกลับไปที่ร้านค้า</a>@endif
        </form>
        <div class="accepted" aria-label="บัตรที่รองรับ"><span class="chip">VISA</span><span class="chip">Mastercard</span><span class="chip">JCB</span><span class="chip">Amex</span></div>
        <p class="hint" style="text-align:center; margin:14px 0 0">ระบบจำลอง PayMock: ผลการทดสอบขึ้นอยู่กับเลขบัตรที่กำหนดในระบบ</p>
    </section>

    </div>
    </div>

    <footer><a href="#">เงื่อนไขการใช้บริการ</a><a href="#">นโยบายความเป็นส่วนตัว</a><a href="#">ติดต่อเรา</a><div style="margin-top:8px">paymock เป็นระบบจำลองเพื่อการทดสอบ ไม่มีการตัดเงินจริง</div></footer>
</main>
<script>
(() => {
    const $ = id => document.getElementById(id), num = $('num'), exp = $('exp'), cvv = $('cvv'), name = $('name');
    const brandOf = digits => /^4/.test(digits) ? 'VISA' : /^(5[1-5]|2[2-7])/.test(digits) ? 'Mastercard' : /^3[47]/.test(digits) ? 'Amex' : /^35/.test(digits) ? 'JCB' : '';
    const luhn = digits => { let sum = 0, alternate = false; for (let i = digits.length - 1; i >= 0; i--) { let value = +digits[i]; if (alternate && (value *= 2) > 9) value -= 9; sum += value; alternate = !alternate; } return digits.length >= 13 && sum % 10 === 0; };
    const flag = (group, invalid) => (group.classList.toggle('invalid', invalid), !invalid);
    const checkNum = () => flag($('g-num'), !luhn(num.value.replace(/\D/g, '')));
    const checkExp = () => flag($('g-exp'), !/^\d{2}\/\d{2}$/.test(exp.value));
    const checkCvv = () => flag($('g-cvv'), cvv.value.length < 3 || cvv.value.length > +cvv.maxLength);
    const checkName = () => flag($('g-name'), !/^[A-Za-z][A-Za-z .'-]{1,}$/.test(name.value.trim()));
    const formatCard = () => { const digits = num.value.replace(/\D/g, '').slice(0, 19), brand = brandOf(digits), parts = brand === 'Amex' ? [digits.slice(0, 4), digits.slice(4, 10), digits.slice(10, 15)] : digits.match(/.{1,4}/g) || []; num.value = parts.filter(Boolean).join(' '); $('brand').textContent = brand; cvv.maxLength = brand === 'Amex' ? 4 : 3; };
    num.addEventListener('input', () => { formatCard(); if ($('g-num').classList.contains('invalid')) checkNum(); });
    exp.addEventListener('input', () => { const digits = exp.value.replace(/\D/g, '').slice(0, 4); exp.value = digits.length > 2 ? digits.slice(0, 2) + '/' + digits.slice(2) : digits; });
    cvv.addEventListener('input', () => { cvv.value = cvv.value.replace(/\D/g, ''); });
    [ [num, checkNum], [exp, checkExp], [cvv, checkCvv], [name, checkName] ].forEach(([input, check]) => input.addEventListener('blur', check));
    formatCard();
    $('payment-form').addEventListener('submit', event => { const button = $('btn'); const valid = [checkNum(), checkExp(), checkCvv(), checkName()].every(Boolean); if (!valid) { event.preventDefault(); document.querySelector('.field.invalid input')?.focus(); return; } button.disabled = true; button.classList.add('loading'); $('btn-t').textContent = @json($paymentFailed) ? 'กำลังชำระด้วยบัตรใหม่…' : 'กำลังดำเนินการ…'; });
})();
</script>
</body>
</html>
