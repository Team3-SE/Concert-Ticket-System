{{--
* concert-form.blade.php
เปลือกหน้าฟอร์มสร้างและแก้ไขคอนเสิร์ต 3 ขั้นตอนฝั่ง Front-End
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 07/12/2569 67160308 สิรวิชญ์ สุภาผล
--}}
@extends('layouts.backoffice')

@section('body_class', 'page-organizer-concert-form')

@section('content')
@php
    $mode = $mode ?? 'create';
    $concert = $concert ?? null;
    $steps = [
        ['step' => 1, 'label' => 'สร้างคอนเสิร์ตใหม่'],
        ['step' => 2, 'label' => 'ตั้งค่าผังที่นั่งและราคาตั๋ว'],
        ['step' => 3, 'label' => 'ตั้งค่าการจำหน่ายและข้อจำกัดการขาย'],
    ];
    $initialStep = min(3, max(1, (int) old('_active_step', 1)));
    $initialZones = old('zones_json');
    if ($initialZones === null && $concert) {
        $initialZones = $concert->zones->map(function ($zone) {
            $matrixRows = $zone->zone_type === 'SEATED'
                ? $zone->seats->groupBy('row')->map(function ($seats, $rowLabel) {
                    return [
                        'row' => (string) $rowLabel,
                        'seats' => $seats->map(function ($seat) use ($rowLabel) {
                            return [
                                'key' => $rowLabel . '-' . $seat->number,
                                'row' => (string) $rowLabel,
                                'number' => (int) $seat->number,
                                'status' => $seat->seat_status,
                            ];
                        })->values(),
                    ];
                })->values()
                : [];

            return [
                'name' => $zone->name,
                'zone_type' => $zone->zone_type,
                'price' => (float) $zone->price,
                'color' => $zone->color,
                'capacity' => (int) $zone->capacity,
                'total_rows' => $zone->total_rows,
                'seats_per_row' => $zone->seats_per_row,
                'seat_number_start' => $zone->seat_number_start,
                'row_alphabet_start' => $zone->row_alphabet_start,
                'pattern_type' => $zone->pattern_type,
                'prefix' => $zone->prefix,
                'custom_items' => $zone->custom_items ?? [],
                'matrix_rows' => $matrixRows,
                'unavailable_seats' => collect($matrixRows)->flatMap(function ($row) {
                    return collect($row['seats'])->where('status', 'UNAVAILABLE')->pluck('key');
                })->values(),
            ];
        })->values()->toJson();
    }
    $initialZones = $initialZones ?? '[]';
@endphp

    @include('organizer.concerts.partials.form', [
        'mode' => $mode,
        'concert' => $concert,
        'steps' => $steps,
        'initialStep' => $initialStep,
        'initialZones' => $initialZones,
    ])
@endsection
