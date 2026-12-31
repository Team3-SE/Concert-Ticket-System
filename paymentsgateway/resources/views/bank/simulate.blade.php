@php
    $isDone = session('status') === 'success' || $payment->status === 'COMPLETED';
    $isCancelled = ! $isDone && $payment->status === 'FAILED';
    $isExpired = ! $isDone && ! $isCancelled && ($payment->status === 'EXPIRED' || $payment->expires_at?->isPast());
    $stamp = now()->format('d/m/') . (now()->year + 543) . ' ' . now()->format('H:i');
@endphp
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>K-Mock Bank — ยืนยันการโอนเงิน PromptPay</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #eaf0ed;
            --slip: #ffffff;
            --ink: #16231d;
            --muted: #5d6b64;
            --line: #cfd9d4;
            --green: #0b7a46;
            --green-dark: #086137;
            --green-soft: #e1f2e9;
            --amber: #8a5a00;
            --amber-soft: #fbefd3;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; }
        body {
            font-family: 'Sarabun', system-ui, sans-serif;
            font-size: 17px;
            line-height: 1.5;
            color: var(--ink);
            background: var(--bg);
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            -webkit-text-size-adjust: 100%;
        }
        .bar {
            background: var(--green);
            color: #fff;
            padding: 12px max(20px, env(safe-area-inset-right)) 12px max(20px, env(safe-area-inset-left));
        }
        .bar-in { max-width: 960px; margin: 0 auto; display: flex; align-items: center; gap: 12px; }
        .mark { width: 30px; height: 30px; flex: none; }
        .bank { font-weight: 700; font-size: 18px; letter-spacing: .01em; white-space: nowrap; }
        .bar-note { margin-left: auto; font-size: 14px; opacity: .85; text-align: right; }

        main { flex: 1; width: 100%; padding: 28px 16px 40px; display: flex; justify-content: center; align-items: flex-start; }
        .slip {
            width: 100%;
            max-width: 460px;
            background: var(--slip);
            border-radius: 6px;
            padding: 28px 28px 24px;
            box-shadow: 0 1px 2px rgba(22,35,29,.10), 0 18px 36px -22px rgba(22,35,29,.45);
        }
        .slip-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .slip-title { margin: 0; font-size: 19px; font-weight: 700; }
        .status { font-size: 14px; font-weight: 600; padding: 3px 12px; border-radius: 999px; background: var(--amber-soft); color: var(--amber); white-space: nowrap; }
        .status.ok { background: var(--green-soft); color: var(--green-dark); }
        .status.off { background: #e8ebea; color: var(--muted); }

        .amount-wrap { margin: 26px 0 4px; }
        .amount-label { font-size: 15px; color: var(--muted); }
        .amount { display: flex; align-items: baseline; gap: 8px; font-variant-numeric: tabular-nums; }
        .amount b { font-size: clamp(2.5rem, 11vw, 3.4rem); font-weight: 700; line-height: 1.1; letter-spacing: -.01em; word-break: break-all; }
        .amount span { font-size: 18px; color: var(--muted); }

        .tear { position: relative; margin: 22px -28px; border-top: 2px dashed var(--line); }
        .tear::before, .tear::after { content: ''; position: absolute; top: -12px; width: 22px; height: 22px; border-radius: 50%; background: var(--bg); }
        .tear::before { left: -11px; } .tear::after { right: -11px; }

        dl { margin: 0; }
        .row { display: flex; align-items: baseline; gap: 10px; padding: 7px 0; }
        .row dt { color: var(--muted); font-size: 16px; flex: none; }
        .row .lead { flex: 1; min-width: 12px; border-bottom: 1px dotted var(--line); transform: translateY(-4px); }
        .row dd { margin: 0; font-weight: 600; text-align: right; min-width: 0; overflow-wrap: anywhere; }
        .code { font-variant-numeric: tabular-nums; letter-spacing: .02em; }

        .confirm {
            margin-top: 8px; width: 100%; min-height: 54px; border: 0; border-radius: 4px;
            background: var(--green); color: #fff; font: inherit; font-weight: 700; font-size: 18px;
            cursor: pointer; transition: background .15s, transform .08s;
        }
        .confirm:hover { background: var(--green-dark); }
        .confirm:active { transform: translateY(1px); }
        .confirm:disabled { opacity: .65; cursor: progress; }
        .confirm:focus-visible { outline: 3px solid #7cc9a0; outline-offset: 3px; }
        .fine { margin: 14px 0 0; font-size: 14px; color: var(--muted); text-align: center; }

        .result { text-align: center; padding: 8px 0 4px; }
        .result svg { width: 64px; height: 64px; }
        .result h2 { margin: 12px 0 4px; font-size: 22px; }
        .result p { margin: 0; color: var(--muted); }
        .tick { stroke-dasharray: 40; stroke-dashoffset: 40; animation: draw .5s .15s ease-out forwards; }
        @keyframes draw { to { stroke-dashoffset: 0; } }

        footer { padding: 4px 16px max(20px, env(safe-area-inset-bottom)); text-align: center; font-size: 13px; color: var(--muted); }

        @media (min-width: 900px) {
            body { font-size: 18px; }
            main { padding-top: 56px; }
            .slip { max-width: 500px; padding: 34px 36px 28px; }
            .tear { margin-left: -36px; margin-right: -36px; }
        }
        /* มือถือ: ให้ชื่อรายการอยู่บน ค่าอยู่ล่าง อ่านเลขที่คำสั่งซื้อและชื่อผู้รับได้ไม่ขาดกลางคำ */
        @media (max-width: 520px) {
            .bar-note { display: none; }
            .row { flex-direction: column; gap: 0; padding: 8px 0; }
            .row .lead { display: none; }
            .row dd { text-align: left; }
        }
        @media (max-width: 380px) {
            .slip { padding: 22px 18px 20px; }
            .tear { margin-left: -18px; margin-right: -18px; }
            .bar-note { display: none; }
        }
        @media (max-height: 520px) and (orientation: landscape) { main { padding-top: 14px; } }
        @media (prefers-reduced-motion: reduce) { .tick { animation: none; stroke-dashoffset: 0; } .confirm { transition: none; } }
    </style>
</head>
<body>
    <header class="bar">
        <div class="bar-in">
            <svg class="mark" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="6" fill="#fff"/><path d="M10 8v16M10 16l8-8M10 16l8 8" fill="none" stroke="#0b7a46" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <span class="bank">K-Mock Bank</span>
            <span class="bar-note">ระบบจำลองสำหรับทดสอบ ไม่มีการโอนเงินจริง</span>
        </div>
    </header>

    <main>
        <article class="slip" aria-label="รายการโอนเงิน">
            <div class="slip-head">
                <h1 class="slip-title">โอนเงินผ่าน PromptPay</h1>
                @if($isDone)
                    <span class="status ok">โอนสำเร็จ</span>
                @elseif($isExpired)
                    <span class="status off">หมดอายุ</span>
                @elseif($isCancelled)
                    <span class="status off">ยกเลิกแล้ว</span>
                @else
                    <span class="status">รอยืนยัน</span>
                @endif
            </div>

            <div class="amount-wrap">
                <div class="amount-label">จำนวนเงิน</div>
                <div class="amount"><b>{{ number_format($payment->amount, 2) }}</b><span>บาท</span></div>
            </div>

            <div class="tear" role="presentation"></div>

            <dl>
                <div class="row"><dt>ผู้รับเงิน</dt><span class="lead"></span><dd>บริษัท จำหน่ายตั๋วคอนเสิร์ต จำกัด</dd></div>
                <div class="row"><dt>เลขที่คำสั่งซื้อ</dt><span class="lead"></span><dd class="code">{{ $payment->order_ref }}</dd></div>
                <div class="row"><dt>ช่องทาง</dt><span class="lead"></span><dd>PromptPay QR</dd></div>
                <div class="row"><dt>ค่าธรรมเนียม</dt><span class="lead"></span><dd>0.00 บาท</dd></div>
                <div class="row"><dt>{{ $isDone ? 'โอนเมื่อ' : 'วันที่ทำรายการ' }}</dt><span class="lead"></span><dd class="code">{{ $stamp }}</dd></div>
            </dl>

            <div class="tear" role="presentation"></div>

            @if($isDone)
                <div class="result" role="status">
                    <svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="29" fill="#e1f2e9" stroke="#0b7a46" stroke-width="3"/><path class="tick" d="M19 33l9 9 17-19" fill="none" stroke="#0b7a46" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <h2>โอนเงินสำเร็จ</h2>
                    <p>ระบบคอนเสิร์ตได้รับยอดแล้ว และกำลังออกตั๋วให้ ปิดหน้านี้ได้เลย</p>
                </div>
            @elseif($isExpired)
                <div class="result" role="status">
                    <h2>QR Code หมดอายุ</h2>
                    <p>รายการนี้เกินเวลาที่กำหนด กลับไปที่เว็บคอนเสิร์ตแล้วจองใหม่อีกครั้ง</p>
                </div>
            @elseif($isCancelled)
                <div class="result" role="status">
                    <h2>รายการนี้ถูกยกเลิกแล้ว</h2>
                    <p>QR Code นี้ใช้จ่ายเงินไม่ได้ กลับไปที่เว็บคอนเสิร์ตแล้วทำรายการใหม่อีกครั้ง</p>
                </div>
            @else
                <form id="confirm-form" action="{{ route('bank.simulate.pay', $payment->public_id) }}" method="POST">
                    @csrf
                    <button class="confirm" id="confirm-btn" type="submit">ยืนยันการโอน {{ number_format($payment->amount, 2) }} บาท</button>
                </form>
                <p class="fine">ตรวจชื่อผู้รับและยอดเงินให้ถูกต้องก่อนกดยืนยัน</p>
            @endif
        </article>
    </main>

    <footer>K-Mock Bank เป็นระบบจำลอง ใช้ทดสอบเท่านั้น</footer>

    <script>
        // กันกดยืนยันซ้ำ: ปิดปุ่มหลังส่งฟอร์ม
        document.getElementById('confirm-form')?.addEventListener('submit', function () {
            var button = document.getElementById('confirm-btn');
            button.disabled = true;
            button.textContent = 'กำลังโอนเงิน…';
        });
    </script>
</body>
</html>
