{{--
 * password-setup-complete.blade.php
 * แจ้งผลการตั้งรหัสผ่านบัญชี
 * @Author 67160279 กนกพล แซ่ตั๊น
 * @Create Date 27/11/2569
 * @Update Date 27/11/2569 67160279 กนกพล แซ่ตั๊น
--}}
@extends('layouts.password-setup')

@section('title', 'ผลการตั้งรหัสผ่าน')

@section('content')
  <main class="password-setup">
    <section class="password-setup__card password-setup__card--result" aria-live="polite">
      @if($completed)
        <div class="password-setup__result-icon" aria-hidden="true">✓</div>
        <h1>ตั้งรหัสผ่านสำเร็จ</h1>
        <p class="password-setup__subtitle">เข้าสู่ระบบด้วยชื่อผู้ใช้และรหัสผ่านที่ตั้งไว้ได้เลย</p>
        <a class="password-setup__submit" href="{{ url('/') }}">กลับไปเข้าสู่ระบบ</a>
      @else
        <h1>ลิงก์ใช้ไม่ได้</h1>
        <p class="password-setup__subtitle">
          {{ session('setup_error') ?? ($expired ? 'ลิงก์หมดอายุหรือถูกใช้ไปแล้ว กรุณาติดต่อผู้ดูแลระบบเพื่อขอลิงก์ใหม่' : 'ไม่พบขั้นตอนตั้งรหัสผ่านที่เสร็จสมบูรณ์') }}
        </p>
        <a class="password-setup__submit" href="{{ url('/') }}">กลับหน้าแรก</a>
      @endif
    </section>
  </main>
@endsection
