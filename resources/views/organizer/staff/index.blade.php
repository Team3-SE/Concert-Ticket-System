{{--
 * index.blade.php
 * หน้าจัดการเจ้าหน้าที่ของ Organizer พร้อมค้นหา กรองสถานะ และจัดการรายการ
 * @Author 67160438 ณัฐชา ยวญเจริญ
 * @Create Date 5/12/2569
 * @Update Date 21/12/2569 67160292 ธีรเมธ พลสาย
--}}
{{--
 * ข้อมูลจาก StaffController::index : $staffs (paginator), $filters (search, status), $statusOptions, $isFiltering, $concertOptions
 * CSS: resources/css/organizer/staff.css  JS: resources/js/organizer/staff.js
 * popup แยกไฟล์: organizer/staff/create-dialog, reset-password-dialog, concert-picker-dialog
--}}
@extends('layouts.backoffice')

@section('title', 'จัดการเจ้าหน้าที่')
@section('body_class', 'page-organizer-staff')

@section('content')
<div class="staff-scope" data-staff-page>
    <div class="staff-page">
        <div class="staff-heading">
            <h1 class="bo-title">จัดการเจ้าหน้าที่</h1>
            <button type="button" class="staff-button staff-button--add" data-modal-open="staffCreateDialog">+ เพิ่ม Staff</button>
        </div>

        {{-- error จากการบันทึกสิทธิ์คอนเสิร์ต (error bag staffConcerts ของ AssignStaffConcertsRequest) --}}
        @if($errors->staffConcerts->any())
            <div class="bo-alert bo-alert--err" role="alert">
                @foreach($errors->staffConcerts->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @include('partials.backoffice.filter-bar', [
            'action' => route('organizer.staff.index'),
            'search' => $filters['search'],
            'searchName' => 'search',
            'placeholder' => 'ค้นหาชื่อ หรือคอนเสิร์ต',
            'filters' => [
                ['name' => 'status', 'value' => $filters['status'], 'allLabel' => 'สถานะทั้งหมด', 'options' => $statusOptions],
            ],
        ])

        <section class="staff-table-card" aria-label="รายการเจ้าหน้าที่">
            @if($staffs->isEmpty())
                <div class="staff-empty">
                    <strong>{{ $isFiltering ? 'ไม่พบเจ้าหน้าที่ที่ตรงกับเงื่อนไข' : 'ยังไม่มีเจ้าหน้าที่' }}</strong>
                    <span>{{ $isFiltering ? 'ลองเปลี่ยนคำค้นหาหรือตัวกรองสถานะ' : 'เริ่มต้นด้วยการเพิ่มบัญชีเจ้าหน้าที่ใหม่' }}</span>
                </div>
            @else
                <div class="staff-table-scroll">
                    <table class="staff-table">
                        <colgroup>
                            <col class="staff-col-name">
                            <col class="staff-col-concert">
                            <col class="staff-col-status">
                            <col class="staff-col-action">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">ชื่อเจ้าหน้าที่</th>
                                <th scope="col">สิทธิ์เข้าถึงคอนเสิร์ต</th>
                                <th scope="col">สถานะ</th>
                                <th scope="col">การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($staffs as $staff)
                                <tr>
                                    <td class="staff-name-cell"><strong>{{ $staff->displayName() }}</strong></td>
                                    <td>
                                        {{-- กดเพื่อเปิด popup เลือกคอนเสิร์ต (staff.js ติ๊กคอนเสิร์ตจาก data-concert-ids) --}}
                                        <button
                                            type="button"
                                            class="staff-concert-trigger"
                                            data-concert-picker-trigger
                                            data-staff-id="{{ $staff->u_id }}"
                                            data-concert-ids='@json($staff->activeConcertIds())'
                                            title="คลิกเพื่อกำหนดสิทธิ์คอนเสิร์ต"
                                        >
                                            @forelse($staff->activeConcertNames()->take(\App\Models\Staff::VISIBLE_CONCERT_TAGS) as $concertName)
                                                <span class="concert-tag">{{ $concertName }}</span>
                                            @empty
                                                <span class="staff-no-concert">ยังไม่ได้กำหนดสิทธิ์</span>
                                            @endforelse
                                            @if($staff->activeConcertNames()->count() > \App\Models\Staff::VISIBLE_CONCERT_TAGS)
                                                <span class="concert-tag concert-tag--extra">+{{ $staff->activeConcertNames()->count() - \App\Models\Staff::VISIBLE_CONCERT_TAGS }}</span>
                                            @endif
                                        </button>
                                    </td>
                                    <td class="staff-status-cell">
                                        @if($staff->isActive())
                                            <span class="status-badge status-active">ปกติ</span>
                                        @else
                                            <span class="status-badge status-banned">ถูกระงับ</span>
                                        @endif
                                    </td>
                                    <td class="staff-action-cell">
                                        {{-- เมนูจัดการบัญชี: เปิด/ปิดด้วย shared/dropdown.js, staff.js จัดตำแหน่งเมนู --}}
                                        <div class="staff-action-wrap" data-dropdown data-staff-row-menu>
                                            <button
                                                type="button"
                                                class="staff-button staff-button--manage"
                                                data-dropdown-toggle
                                                aria-haspopup="menu"
                                                aria-expanded="false"
                                            >จัดการบัญชี</button>

                                            <div class="staff-row-menu" role="menu" data-dropdown-menu hidden>
                                                <button
                                                    type="button"
                                                    class="staff-row-menu__item"
                                                    role="menuitem"
                                                    data-modal-open="staff-reset-dialog-{{ $staff->u_id }}"
                                                >รีเซ็ตรหัสผ่าน</button>

                                                <form method="POST" action="{{ route('organizer.staff.status', $staff->u_id) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    {{-- ถามยืนยันด้วย popup staffStatusConfirm (backoffice/confirm-dialog.js) --}}
                                                    <button
                                                        type="submit"
                                                        class="staff-row-menu__item staff-row-menu__item--danger"
                                                        role="menuitem"
                                                        data-confirm="true"
                                                        data-confirm-target="staffStatusConfirm"
                                                        data-confirm-title="{{ $staff->isActive() ? 'ยืนยันการระงับบัญชี' : 'ยืนยันการปลดระงับบัญชี' }}"
                                                        data-confirm-message="{{ $staff->isActive() ? 'บัญชี ' . $staff->displayName() . ' จะเข้าสู่ระบบไม่ได้จนกว่าจะปลดระงับ' : 'บัญชี ' . $staff->displayName() . ' จะกลับมาใช้งานได้ตามปกติ' }}"
                                                        data-confirm-label="{{ $staff->isActive() ? 'ระงับบัญชี' : 'ปลดระงับบัญชี' }}"
                                                    >{{ $staff->isActive() ? 'ระงับบัญชี' : 'ปลดระงับบัญชี' }}</button>
                                                </form>
                                            </div>
                                        </div>

                                        @include('organizer.staff.reset-password-dialog', [
                                            'staff' => $staff,
                                            'hasErrors' => old('_staff_form_context') === 'reset-' . $staff->u_id && $errors->any(),
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="staff-table-footer">
                @include('partials.pagination', ['paginator' => $staffs, 'unit' => 'รายการ', 'framed' => false, 'emphasizeTotal' => true])
            </div>
        </section>
    </div>

    @include('organizer.staff.concert-picker-dialog')
    @include('organizer.staff.create-dialog')
    @include('partials.backoffice.confirm-dialog', [
        'id' => 'staffStatusConfirm',
        'icon' => '!',
        'title' => 'ยืนยันการระงับบัญชี',
        'confirmText' => 'ยืนยัน',
        'cancelText' => 'ยกเลิก',
    ])
</div>
@endsection
