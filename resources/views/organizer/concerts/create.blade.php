{{--
 * create.blade.php
 * หน้าแสดงแบบฟอร์มสร้างคอนเสิร์ตใหม่ 3 ขั้นตอนฝั่ง Organizer
 * @Author 67160308 สิรวิชญ์ สุภาผล
 * @Create Date 07/12/2569
 * @Update Date 07/12/2569 67160308 สิรวิชญ์ สุภาผล
--}}
@extends('layouts.backoffice')

@section('title', 'สร้างคอนเสิร์ตใหม่')
@section('body_class', 'page-organizer-concert-form')

@section('content')
    @include('organizer.concerts.partials.form', [
        'mode' => $mode ?? 'create',
        'concert' => $concert ?? null,
        'steps' => $steps ?? null,
        'initialStep' => $initialStep ?? null,
        'initialZones' => $initialZones ?? null,
    ])
@endsection
