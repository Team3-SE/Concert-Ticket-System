{{--
 * password-setup.blade.php
 * ตั้งชื่อผู้ใช้และรหัสผ่านครั้งแรกของบัญชี
 * @Author 67160279 กนกพล แซ่ตั๊น
 * @Create Date 27/11/2569
 * @Update Date 27/11/2569 67160279 กนกพล แซ่ตั๊น
--}}
@extends('layouts.password-setup')

@section('title', 'ตั้งรหัสผ่านบัญชี '.$roleLabel)

@section('content')
  <main class="password-setup">
    <section class="password-setup__card" aria-labelledby="password-setup-title">
      @if($isValid)
        <h1 id="password-setup-title">บัญชี {{ $roleLabel }}</h1>
        <p class="password-setup__subtitle">ตั้งรหัสผ่านเพื่อเข้าใช้งานบัญชี</p>

        <form class="password-setup__form" method="POST" action="{{ route('account.password-setup.store', ['token' => request()->route('token')]) }}">
          @csrf
          <div class="password-setup__field">
            <label for="username">ชื่อผู้ใช้</label>
            <input id="username" type="text" name="username" value="{{ old('username') }}"
                   placeholder="กรอกชื่อผู้ใช้ของคุณ" autocomplete="username" minlength="3" maxlength="45" required autofocus>
            @error('username')<p class="password-setup__error" role="alert">{{ $message }}</p>@enderror
          </div>

          <div class="password-setup__field">
            <label for="password">รหัสผ่าน</label>
            <div class="pw-wrap">
              <input id="password" type="password" name="password" placeholder="กรอกรหัสผ่านของคุณ"
                     autocomplete="new-password" minlength="8" maxlength="32" required>
              <button type="button" class="pw-toggle" data-toggle-password aria-label="แสดง/ซ่อนรหัสผ่าน">
                <svg class="eye-open" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg class="eye-closed" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6.5 10-6.5c1.6 0 3 .4 4.2 1M22 12s-3.5 6.5-10 6.5c-1.6 0-3-.4-4.2-1M9.9 9.9a3 3 0 0 0 4.2 4.2M3 3l18 18"/></svg>
              </button>
            </div>
            @error('password')<p class="password-setup__error" role="alert">{{ $message }}</p>@enderror
          </div>

          <div class="password-setup__field">
            <label for="password_confirmation">ยืนยันรหัสผ่าน</label>
            <div class="pw-wrap">
              <input id="password_confirmation" type="password" name="password_confirmation"
                     placeholder="ยืนยันรหัสผ่านของคุณ" autocomplete="new-password" maxlength="32" required>
              <button type="button" class="pw-toggle" data-toggle-password aria-label="แสดง/ซ่อนรหัสผ่าน">
                <svg class="eye-open" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg class="eye-closed" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6.5 10-6.5c1.6 0 3 .4 4.2 1M22 12s-3.5 6.5-10 6.5c-1.6 0-3-.4-4.2-1M9.9 9.9a3 3 0 0 0 4.2 4.2M3 3l18 18"/></svg>
              </button>
            </div>
            @error('password_confirmation')<p class="password-setup__error" role="alert">{{ $message }}</p>@enderror
          </div>

          <p class="password-setup__hint">รหัสผ่านต้องมี 8–32 ตัวอักษร ประกอบด้วยตัวพิมพ์เล็ก ตัวพิมพ์ใหญ่ และตัวเลข</p>
          <button class="password-setup__submit" type="submit">ตั้งรหัสผ่าน</button>
        </form>
      @else
        <div class="password-setup__invalid" role="alert">
          <h1 id="password-setup-title">ลิงก์ใช้ไม่ได้</h1>
          <p>{{ $message }}</p>
          <a class="password-setup__submit" href="{{ url('/') }}">กลับหน้าแรก</a>
        </div>
      @endif
    </section>
  </main>
@endsection
