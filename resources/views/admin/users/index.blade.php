{{--
 * index.blade.php (Admin / users)
 * จัดการผู้ใช้: รายชื่อผู้ใช้ทุก role ค้นหา กรองบทบาท และระงับ/ปลดระงับบัญชี – หน้าแรกของ Admin หลัง login (ตาม Figma Manage users 6231:6524)
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 27/10/2569
 * @Update Date 09/12/2569 67160124 จิราณุ วรรณารักษ์
--}}
@extends('layouts.backoffice')

@section('title', 'จัดการผู้ใช้')
@section('body_class', 'page-admin-users')

@section('content')
@php
    /* สีป้ายบทบาทตาม Figma ใช้คลาสจาก css/backoffice/badge.css */
    $roleBadgeVariants = [
        \App\Models\AppUser::ROLE_CUSTOMER => 'info',
        \App\Models\AppUser::ROLE_ORGANIZER => 'warning',
        \App\Models\AppUser::ROLE_ADMIN => 'purple',
        \App\Models\AppUser::ROLE_STAFF => 'success',
    ];
@endphp

<div class="user-management">
    <h1 class="bo-title">จัดการผู้ใช้</h1>

    @include('partials.backoffice.filter-bar', [
        'action' => route('admin.users.index'),
        'search' => $filters['q'],
        'placeholder' => 'ค้นหาชื่อ อีเมล หรือองค์กร',
        'filters' => [
            [
                'name' => 'role',
                'value' => $filters['role'],
                'allLabel' => $roleOptions[''] ?? 'ทุกบทบาท',
                'options' => \Illuminate\Support\Arr::except($roleOptions, ''),
            ],
        ],
    ])

    {{-- --- Start: ตารางผู้ใช้ --- --}}
    <div class="bo-table-card">
        <div class="bo-table-scroll">
            <table class="bo-table">
                <thead>
                    <tr>
                        <th scope="col" class="bo-table__cell--center">ชื่อ-นามสกุล</th>
                        <th scope="col" class="bo-table__cell--center">อีเมล / เบอร์โทรศัพท์</th>
                        <th scope="col" class="bo-table__cell--center">บทบาท</th>
                        <th scope="col" class="bo-table__cell--center">องค์กร</th>
                        <th scope="col" class="bo-table__cell--center">สถานะบัญชี</th>
                        <th scope="col" class="bo-table__cell--center">การจัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td class="user-management__name">{{ $user->displayName() }}</td>
                            <td>{{ $user->contactLabel() }}</td>
                            <td class="bo-table__cell--center">
                                <span class="bo-badge bo-badge--{{ $roleBadgeVariants[strtoupper((string) $user->role)] ?? 'muted' }}">
                                    {{ $user->roleLabel() }}
                                </span>
                            </td>
                            {{-- TODO: เช็กชื่อคอลัมน์ชื่อองค์กรกับ backend (ตอนนี้ใช้ name) --}}
                            <td>{{ $user->organization?->name }}</td>
                            <td class="bo-table__cell--center">
                                @if ($user->isBanned())
                                    <span class="bo-badge bo-badge--danger">ถูกระงับ</span>
                                @else
                                    <span class="bo-badge bo-badge--success">ปกติ</span>
                                @endif
                            </td>
                            <td class="bo-table__cell--center">
                                @if ($user->isAdmin())
                                    <button type="button" class="bo-btn bo-btn--sm bo-btn--disabled" disabled>จัดการบัญชี</button>
                                @else
                                    <button
                                        type="button"
                                        class="bo-btn bo-btn--sm bo-btn--primary"
                                        data-account-status-open
                                        data-update-url="{{ route('admin.users.status.update', $user->getKey()) }}"
                                        data-user-name="{{ $user->displayName() }}"
                                        data-user-contact="{{ $user->contactLabel() }}"
                                        data-current-status="{{ $user->isBanned() ? 'banned' : 'active' }}"
                                    >จัดการบัญชี</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="bo-table__empty">ไม่พบข้อมูล</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pagination', ['paginator' => $users, 'unit' => 'รายการ'])
    </div>
    {{-- --- End: ตารางผู้ใช้ --- --}}
</div>

@include('partials.backoffice.account-status-modal')
@endsection
