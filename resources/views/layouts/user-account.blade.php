{{--
 * user-account.blade.php
 * โครงหน้าแบบมี sidebar ซ้าย (หน้า account) ต่อยอดจาก layouts/user
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 24/10/2569
 * @Update Date 25/12/2569 67160292 ธีรเมธ พลสาย
--}}
@extends('layouts.user')

@section('body_class', 'page-account')

@section('shell')
<div class="shell">

  @include('user.partials.sidebar')

  {{-- Main --}}
  <div class="main">
    @include('user.partials.navbar', ['showLogo' => false])

    <main class="content">
      {{-- ข้อความแจ้งผล (สำเร็จ/ผิดพลาด) จาก session: status / success / error --}}
      @include('partials.flash-alert')

      @yield('content')
    </main>
  </div>

</div>
@endsection
