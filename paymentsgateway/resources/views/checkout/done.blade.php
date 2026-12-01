<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $payment->status === 'COMPLETED' ? 'ชำระเงินสำเร็จ' : 'สถานะการชำระเงิน' }} - paymock</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{--ink:#14213d;--muted:#5b667a;--line:#d5dbe6;--paper:#eef1f6;--card:#fff;--accent:#1f4fd8;--accent-d:#173ba8;--ok:#1b7f5c;--ok-bg:#e3f4ec;--bad:#b3261e;--bad-bg:#fdeceb;--warn:#815d00;--warn-bg:#fff4d6}
        @media(prefers-color-scheme:dark){:root{--ink:#e8ecf5;--muted:#9aa5ba;--line:#33405a;--paper:#0e1526;--card:#16203a;--accent:#6b8cff;--accent-d:#8aa3ff;--ok:#5fd0a3;--ok-bg:#16332b;--bad:#ff8a80;--bad-bg:#421f25;--warn:#f3d98a;--warn-bg:#3a3012}}
        *{box-sizing:border-box}html,body{margin:0}body{font-family:"IBM Plex Sans Thai",system-ui,sans-serif;background:var(--paper);color:var(--ink);font-size:16px;line-height:1.55;min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:28px 16px 32px}.wrap{width:100%;max-width:440px}header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}.logo{display:flex;align-items:center;gap:10px;font-weight:700;font-size:20px}.logo svg{width:30px;height:30px}.secure{display:flex;align-items:center;gap:6px;font-size:13px;color:var(--muted)}.secure svg{width:15px;height:15px;color:var(--ok)}.card{background:var(--card);border:1px solid var(--line);border-radius:8px;overflow:hidden}.top{padding:32px 24px 24px;text-align:center;border-bottom:1px dashed var(--line)}.tick{width:64px;height:64px;border-radius:50%;background:var(--ok-bg);display:grid;place-items:center;margin:0 auto 16px}.tick span{width:44px;height:44px;border-radius:50%;background:var(--ok);color:#fff;display:grid;place-items:center}.tick svg{width:24px;height:24px}.tick path{stroke-dasharray:30;stroke-dashoffset:30;animation:draw .5s .25s ease forwards}@keyframes draw{to{stroke-dashoffset:0}}.failed .tick{background:var(--bad-bg)}.failed .tick span{background:var(--bad)}.expired .tick{background:var(--warn-bg)}.expired .tick span{background:var(--warn)}h1{font-size:22px;margin:0 0 4px;font-weight:700}.sub{color:var(--muted);margin:0 0 14px;font-size:15px}.amount{font-size:38px;font-weight:700;letter-spacing:-.02em}.body{padding:20px 24px 24px}dl{margin:0 0 20px;display:grid;grid-template-columns:auto 1fr;gap:10px 16px;font-size:15px}dt{color:var(--muted)}dd{margin:0;text-align:right;overflow-wrap:anywhere}.mono{font-variant-numeric:tabular-nums;font-weight:500}.status{display:inline-block;background:var(--ok-bg);color:var(--ok);font-size:13px;font-weight:600;padding:1px 10px;border-radius:99px}.failed .status{background:var(--bad-bg);color:var(--bad)}.expired .status{background:var(--warn-bg);color:var(--warn)}.btn{width:100%;height:50px;border-radius:6px;font:inherit;font-weight:600;font-size:16px;cursor:pointer;display:flex;align-items:center;justify-content:center;text-decoration:none}.primary{background:var(--accent);color:#fff;border:0}.primary:hover{background:var(--accent-d)}.ghost{background:transparent;color:var(--ink);border:1px solid var(--line);margin-top:10px;height:46px;font-weight:500}.redirect{margin-top:14px;text-align:center;font-size:14px;color:var(--muted)}.redirect b{color:var(--ink);font-variant-numeric:tabular-nums}.redirect button{background:none;border:0;color:var(--accent);font:inherit;cursor:pointer;padding:0;text-decoration:underline}.bar{height:3px;background:var(--line);border-radius:2px;margin-top:10px;overflow:hidden}.bar i{display:block;height:100%;width:100%;background:var(--accent);transform-origin:left;transition:transform 1s linear}footer{margin-top:18px;text-align:center;font-size:13px;color:var(--muted)}footer a{color:var(--muted);margin:0 8px}@media(prefers-reduced-motion:reduce){.tick path{animation:none;stroke-dashoffset:0}.bar i{transition:none}}@media print{body{background:#fff;color:#000;padding:0}.secure,.btn,.redirect,footer{display:none}.card{border:0}}
    </style>
</head>
@php
    $completed = $payment->status === 'COMPLETED';
    $expired = $payment->status === 'EXPIRED';
    $stateClass = $completed ? '' : ($expired ? 'expired' : 'failed');
    $heading = $completed ? 'ชำระเงินสำเร็จ' : ($expired ? 'รายการหมดอายุ' : 'การชำระเงินไม่สำเร็จ');
    $subtitle = $completed ? 'ขอบคุณ เราได้รับการชำระเงินของคุณแล้ว' : ($expired ? 'รายการนี้หมดเวลาชำระเงินแล้ว' : 'ไม่สามารถดำเนินการชำระเงินได้');
@endphp
<body>
<main class="wrap">
    <header><div class="logo"><svg viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="7" fill="#1f4fd8"/><path d="M9 23V9h7.2c3 0 4.8 1.7 4.8 4.2S19.2 17.4 16.2 17.4H12.8V23H9zm3.8-8.7h3.1c1.2 0 1.9-.6 1.9-1.6s-.7-1.6-1.9-1.6h-3.1v3.2z" fill="#fff"/></svg>paymock</div><div class="secure"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>เข้ารหัส SSL/TLS</div></header>
    <section class="card {{ $stateClass }}" role="status" aria-live="polite">
        <div class="top"><div class="tick"><span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $completed ? 'M5 12.5l4.5 4.5L19 7.5' : 'M7 7l10 10M17 7 7 17' }}"/></svg></span></div><h1>{{ $heading }}</h1><p class="sub">{{ $subtitle }}</p><div class="amount">฿{{ number_format($payment->amount, 2) }}</div></div>
        <div class="body"><dl><dt>สถานะ</dt><dd><span class="status">{{ $completed ? 'สำเร็จ' : ($expired ? 'หมดอายุ' : 'ไม่สำเร็จ') }}</span></dd><dt>เลขที่ธุรกรรม</dt><dd class="mono">{{ $payment->public_id }}</dd>@if($payment->paid_at)<dt>วันและเวลา</dt><dd>{{ $payment->paid_at->locale('th')->translatedFormat('j M Y, H:i') }}</dd>@endif<dt>เลขที่คำสั่งซื้อ</dt><dd class="mono">{{ $payment->merchantOrderCode() ?: '—' }}</dd></dl>
        @if($payment->return_url)<a class="btn primary" id="back" href="{{ $payment->return_url }}">กลับไปที่ร้านค้า</a>@endif<button class="btn ghost" type="button" onclick="window.print()">พิมพ์หรือบันทึกใบเสร็จ</button>
        @if($completed && $payment->return_url)<div class="redirect" id="redirect" data-seconds="3">ระบบจะพากลับไปที่ร้านค้าใน <b id="sec">3</b> วินาที <button type="button" id="stop">ยกเลิก</button><div class="bar" aria-hidden="true"><i id="fill"></i></div></div>@endif</div>
    </section>
    <footer><a href="#">ช่วยเหลือ</a><a href="#">นโยบายความเป็นส่วนตัว</a><a href="#">ติดต่อเรา</a></footer>
</main>
<script>
document.addEventListener('DOMContentLoaded',function(){
if(window.parent&&window.parent!==window)window.parent.postMessage({type:'paymock:payment_result',status:@json($payment->status),payment_id:@json($payment->payment_id),id:@json($payment->public_id),amount:{{(float)$payment->amount}}},'*');
@if($completed && $payment->return_url)
const target=@json($payment->return_url),box=document.getElementById('redirect'),secondsNode=document.getElementById('sec'),fill=document.getElementById('fill');let seconds=Number(box?.dataset.seconds||3),total=seconds;const timer=window.setInterval(function(){seconds-=1;secondsNode.textContent=Math.max(seconds,0);fill.style.transform='scaleX('+Math.max(seconds,0)/total+')';if(seconds<=0){window.clearInterval(timer);window.top.location.assign(target)}},1000);document.getElementById('stop')?.addEventListener('click',function(){window.clearInterval(timer);box.style.display='none'});
@endif
});
</script>
</body>
</html>
