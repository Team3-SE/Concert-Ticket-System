{{--
 * anomaly-report.blade.php
 * หน้ารายการความผิดปกติของ Admin พร้อมตัวกรอง ตาราง และ Drawer รายละเอียด
 * Author : 67160434 จิตฏิยากร โสภา
 * Created : 03/12/2569
 * Updated : 03/12/2569 67160434 จิตฏิยากร โสภา
--}}
@extends('layouts.backoffice')

@section('title', 'รายการความผิดปกติ')
@section('body_class', 'page-admin-anomaly-report')

@section('content')
  @php
    $statusLabels = [
      'unresolved' => 'ยังไม่ได้แก้ไข',
      'investigating' => 'กำลังตรวจสอบ',
      'resolved' => 'แก้ไขแล้ว',
    ];
    $statusClasses = [
      'unresolved' => 'anomaly-status--unresolved',
      'investigating' => 'anomaly-status--investigating',
      'resolved' => 'anomaly-status--resolved',
    ];
    $selectedIssueType = $filters['issue_type'] ?? '';
    $selectedStatus = $filters['status'] ?? '';
    $pageNumbers = collect([1, 2, 3, $reports->currentPage() - 1, $reports->currentPage(), $reports->currentPage() + 1, $reports->lastPage()])
      ->filter(fn ($page) => $page >= 1 && $page <= $reports->lastPage())
      ->unique()
      ->sort()
      ->values();
  @endphp

  <div
    class="anomaly-report"
    data-anomaly-report
    data-detail-url="{{ route('admin.incidents.show', ['report' => '__ID__']) }}"
    data-acknowledge-url="{{ route('admin.incidents.acknowledge', ['report' => '__ID__']) }}"
    data-resolve-url="{{ route('admin.incidents.resolve', ['report' => '__ID__']) }}"
    data-suspend-url="{{ route('admin.incidents.suspend-user', ['report' => '__ID__']) }}"
  >
    <h1 class="anomaly-report__title">รายการความผิดปกติ</h1>

    <form class="anomaly-report__filters" method="GET" action="{{ route('admin.incidents.index') }}" data-filter-form>
      <label class="anomaly-report__search">
        <span class="anomaly-report__search-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 4.5 4.5"></path></svg>
        </span>
        <span class="sr-only">ค้นหา Error ID หรือ Booking ID</span>
        <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="ค้นหา Error ID, Booking ID" autocomplete="off">
      </label>

      <div class="anomaly-filter anomaly-filter--issue-type" data-dropdown>
        <input type="hidden" name="issue_type" value="{{ $selectedIssueType }}" data-filter-value="issue_type">
        <button class="anomaly-filter__toggle" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
          <span data-filter-label>{{ $selectedIssueType ?: 'ประเภทปัญหาทั้งหมด' }}</span>
          <svg class="anomaly-filter__chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
        </button>
        <div class="anomaly-filter__menu" data-dropdown-menu hidden>
          <button type="button" data-filter-option data-value="">ประเภทปัญหาทั้งหมด</button>
          @foreach($issueTypes as $issueType)
            <button type="button" data-filter-option data-value="{{ $issueType }}">{{ $issueType }}</button>
          @endforeach
        </div>
      </div>

      <div class="anomaly-filter anomaly-filter--status" data-dropdown>
        <input type="hidden" name="status" value="{{ $selectedStatus }}" data-filter-value="status">
        <button class="anomaly-filter__toggle" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
          <span data-filter-label>{{ $statusLabels[$selectedStatus] ?? 'สถานะทั้งหมด' }}</span>
          <svg class="anomaly-filter__chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
        </button>
        <div class="anomaly-filter__menu" data-dropdown-menu hidden>
          <button type="button" data-filter-option data-value="">สถานะทั้งหมด</button>
          @foreach($statusLabels as $value => $label)
            <button type="button" data-filter-option data-value="{{ $value }}">{{ $label }}</button>
          @endforeach
        </div>
      </div>
    </form>

    <section class="anomaly-report__table-card" aria-label="รายการรายงานความผิดปกติ">
      <div class="anomaly-report__table-scroll">
        <table class="anomaly-report__table">
          <thead>
            <tr>
              <th scope="col">Error ID / Booking ID</th>
              <th scope="col">ประเภทปัญหา</th>
              <th scope="col">วัน/เวลาที่เกิด</th>
              <th scope="col">สถานะ</th>
              <th scope="col">ผู้รับผิดชอบ</th>
              <th scope="col">การจัดการ</th>
            </tr>
          </thead>
          <tbody>
            @forelse($reports as $report)
              @php
                $status = $report->displayStatus();
              @endphp
              <tr data-report-row="{{ $report->sa_id }}">
                <td class="anomaly-report__identity">
                  <strong>{{ $report->anomaly_code }}</strong>
                  <span>Booking: {{ $report->booking?->booking_code ?? '—' }}</span>
                </td>
                <td>{{ $report->issueTypeLabel() }}</td>
                <td class="anomaly-report__date">{{ $report->formattedDetectedAt() }}</td>
                <td data-status-cell>
                  <span class="anomaly-status {{ $statusClasses[$status] ?? '' }}" data-status="{{ $status }}">
                    {{ $report->statusLabel() }}
                  </span>
                </td>
                <td class="anomaly-report__assignee" data-assigned-admin>{{ $report->managedBy?->email ?? '—' }}</td>
                <td>
                  <button class="anomaly-report__details-button" type="button" data-report-id="{{ $report->sa_id }}">รายละเอียด</button>
                </td>
              </tr>
            @empty
              <tr>
                <td class="anomaly-report__empty" colspan="6">ไม่พบรายการความผิดปกติ</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>

      <footer class="anomaly-report__pagination">
        <p>แสดง {{ $reports->firstItem() ?? 0 }} - {{ $reports->lastItem() ?? 0 }} จากทั้งหมด <strong>{{ $reports->total() }}</strong> รายการ</p>
        <nav class="anomaly-pages" aria-label="แบ่งหน้ารายการ">
          @if($reports->onFirstPage())
            <span class="anomaly-pages__button is-disabled" aria-disabled="true">« ก่อนหน้า</span>
          @else
            <a class="anomaly-pages__button" href="{{ $reports->previousPageUrl() }}">« ก่อนหน้า</a>
          @endif

          @foreach($pageNumbers as $page)
            @if(!$loop->first && $page > $pageNumbers[$loop->index - 1] + 1)
              <span class="anomaly-pages__ellipsis" aria-hidden="true">…</span>
            @endif
            <a
              class="anomaly-pages__number {{ $page === $reports->currentPage() ? 'is-current' : '' }}"
              href="{{ $reports->url($page) }}"
              @if($page === $reports->currentPage()) aria-current="page" @endif
            >{{ $page }}</a>
          @endforeach

          @if($reports->hasMorePages())
            <a class="anomaly-pages__button" href="{{ $reports->nextPageUrl() }}">ถัดไป »</a>
          @else
            <span class="anomaly-pages__button is-disabled" aria-disabled="true">ถัดไป »</span>
          @endif
        </nav>
      </footer>
    </section>

    <div class="anomaly-drawer-backdrop" data-drawer-backdrop hidden></div>
    <aside class="anomaly-drawer" data-drawer aria-labelledby="anomalyDrawerTitle" aria-modal="true" role="dialog" hidden>
      <header class="anomaly-drawer__header">
        <div>
          <h2 id="anomalyDrawerTitle" data-drawer-title>รายละเอียด Error</h2>
          <p data-drawer-booking></p>
        </div>
        <button class="anomaly-drawer__close" type="button" data-drawer-close aria-label="ปิดรายละเอียด">×</button>
      </header>
      <div class="anomaly-drawer__body">
        <p class="anomaly-drawer__loading" data-drawer-loading hidden>กำลังโหลดรายละเอียด...</p>
        <section data-drawer-content hidden>
          <h3>ข้อมูลทั่วไป</h3>
          <dl class="anomaly-drawer__details" data-drawer-details></dl>
          <p class="anomaly-drawer__message-label">ข้อความแจ้งเตือน:</p>
          <div class="anomaly-drawer__message" data-drawer-message></div>
          <div data-drawer-actions></div>
        </section>
        <p class="anomaly-drawer__feedback" data-drawer-feedback role="status" hidden></p>
      </div>
    </aside>

    <div class="anomaly-modal-backdrop" data-modal-backdrop hidden>
      <section class="anomaly-modal anomaly-modal--acknowledge" data-confirm-modal="acknowledge" aria-labelledby="acknowledgeModalTitle" aria-modal="true" role="dialog" hidden>
        <div class="anomaly-modal__question-icon" aria-hidden="true">?</div>
        <h2 id="acknowledgeModalTitle">ยืนยันการรับทราบปัญหา</h2>
        <p data-acknowledge-description></p>
        <form data-confirm-form="acknowledge">
          @csrf
          <p class="anomaly-modal__error" data-modal-error role="alert" hidden></p>
          <div class="anomaly-modal__buttons">
            <button type="button" class="anomaly-modal__button anomaly-modal__button--cancel" data-modal-cancel>ยกเลิก</button>
            <button type="submit" class="anomaly-modal__button anomaly-modal__button--confirm">ยืนยัน</button>
          </div>
        </form>
      </section>

      <section class="anomaly-modal anomaly-modal--resolve" data-confirm-modal="resolve" aria-labelledby="resolveModalTitle" aria-modal="true" role="dialog" hidden>
        <div class="anomaly-modal__resolve-heading">
          <span class="anomaly-modal__check-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4.5 4.5L19 7"></path><circle cx="12" cy="12" r="9"></circle></svg>
          </span>
          <h2 id="resolveModalTitle">แก้ไขปัญหา</h2>
        </div>
        <p class="anomaly-modal__description" data-resolve-description></p>
        <form data-confirm-form="resolve" enctype="multipart/form-data">
          @csrf
          <label class="anomaly-modal__field-label" for="resolutionNote">เหตุผล / สรุปการแก้ไข (บันทึกในระบบ)</label>
          <textarea id="resolutionNote" name="resolution_note" maxlength="5000" placeholder="ระบุวิธีการแก้ไข หรือสรุปสาเหตุ..." required></textarea>
          <label class="anomaly-modal__field-label anomaly-modal__attachment-label" for="anomalyEvidence">แนบไฟล์หลักฐาน (ถ้ามี)</label>
          <div class="anomaly-modal__file-picker">
            <label class="anomaly-modal__file-button" for="anomalyEvidence">
              📎 เลือกไฟล์แนบ
              <input id="anomalyEvidence" type="file" name="evidence" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" data-evidence-input>
            </label>
            <span>รองรับรูปภาพ / PDF</span>
          </div>
          <div class="anomaly-modal__file-selection" data-file-selection hidden>
            <span class="anomaly-modal__file-name"><span aria-hidden="true">📎</span><span data-file-name></span></span>
            <span class="anomaly-modal__file-size" data-file-size></span>
            <button type="button" class="anomaly-modal__file-remove" data-file-remove aria-label="นำไฟล์ที่เลือกออก">×</button>
          </div>
          <p class="anomaly-modal__error" data-modal-error role="alert" hidden></p>
          <div class="anomaly-modal__buttons">
            <button type="button" class="anomaly-modal__button anomaly-modal__button--cancel" data-modal-cancel>ยกเลิก</button>
            <button type="submit" class="anomaly-modal__button anomaly-modal__button--confirm">บันทึก</button>
          </div>
        </form>
      </section>

      <section class="anomaly-modal anomaly-modal--suspend" data-confirm-modal="suspend-user" aria-labelledby="suspendModalTitle" aria-modal="true" role="dialog" hidden>
        <header class="anomaly-modal__suspend-header">
          <h2 id="suspendModalTitle">ระงับบัญชีผู้ใช้ใช้งาน</h2>
        </header>
        <div class="anomaly-modal__suspend-body">
          <p class="anomaly-modal__description" data-suspend-description></p>
          <form data-confirm-form="suspend-user">
            @csrf
            <label class="anomaly-modal__field-label" for="suspensionReason">ระบุเหตุผลการระงับบัญชี</label>
            <textarea id="suspensionReason" name="reason" maxlength="2000" placeholder="เช่น ตรวจสอบแล้วพบว่าใช้ บอท/สคริปต์" required></textarea>
            <p class="anomaly-modal__error" data-modal-error role="alert" hidden></p>
            <div class="anomaly-modal__buttons">
              <button type="button" class="anomaly-modal__button anomaly-modal__button--cancel" data-modal-cancel>ยกเลิก</button>
              <button type="submit" class="anomaly-modal__button anomaly-modal__button--confirm">ยืนยัน</button>
            </div>
          </form>
        </div>
      </section>
    </div>
  </div>
@endsection
