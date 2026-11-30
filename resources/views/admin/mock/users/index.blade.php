{{--
 * index.blade.php (Admin / mock users)
 * ฟอร์มทดสอบสร้างบัญชี Organizer/Admin และส่งคำเชิญตั้งรหัสผ่าน
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 27/10/2569
 * @Update Date 27/11/2569 67160279 กนกพล แซ่ตั๊น
--}}
@extends('layouts.backoffice')

@section('title', 'ทดสอบสร้างบัญชี')
@section('body_class', 'page-admin-mock-users')

@section('content')
  <div class="admin-users" data-admin-users>
    <h1 class="bo-title">ทดสอบสร้างบัญชี</h1>
    <section class="admin-organizer-invite bo-card" aria-labelledby="account-invite-heading">
      <div class="admin-organizer-invite__heading">
        <h2 id="account-invite-heading">สร้างบัญชี (ทดสอบ)</h2>
        <p>ระบบจะส่งลิงก์ตั้งชื่อผู้ใช้และรหัสผ่านที่ใช้ได้ครั้งเดียวและหมดอายุใน 60 นาที</p>
      </div>
      <form method="POST" action="{{ route('admin.mock.accounts.invitations.store') }}" class="admin-organizer-invite__form" data-account-invite-form>
        @csrf
        <div class="admin-organizer-invite__controls">
          <div class="admin-organizer-invite__field admin-organizer-invite__field--role">
            <label for="account-role">บทบาท</label>
            <select id="account-role" name="role" data-invitation-role required>
              <option value="ORGANIZER" @selected(old('role', 'ORGANIZER') === 'ORGANIZER')>Organizer</option>
              <option value="ADMIN" @selected(old('role') === 'ADMIN')>Admin</option>
            </select>
          </div>
          <div class="admin-organizer-invite__field">
            <label for="account-email">อีเมล</label>
            <input id="account-email" type="email" name="email" value="{{ old('email') }}"
                   placeholder="name@example.com" autocomplete="email" maxlength="255" required>
          </div>
          <div class="admin-organizer-invite__field admin-organizer-invite__field--organization" data-organization-fields>
            <label for="account-organization">องค์กร</label>
            <select id="account-organization" name="organization_id" data-invitation-organization>
              <option value="" disabled @selected(old('organization_id') === null)>เลือกองค์กร</option>
              @foreach($organizations as $organization)
                <option value="{{ $organization->org_id }}" @selected((string) old('organization_id') === (string) $organization->org_id)>
                  {{ $organization->name }}
                </option>
              @endforeach
              <option value="new" @selected(old('organization_id') === 'new')>+ เพิ่มองค์กรใหม่</option>
            </select>
            <div class="admin-organizer-invite__new-organization" data-new-organization-field hidden>
              <label for="new-organization-name">ชื่อองค์กรใหม่</label>
              <input id="new-organization-name" type="text" name="new_organization_name"
                     value="{{ old('new_organization_name') }}" maxlength="255" data-new-organization-name>
            </div>
          </div>
          <button type="submit">ส่งคำเชิญ</button>
        </div>
        @if($organizations->isEmpty())
          <p class="admin-organizer-invite__hint" data-organization-empty-hint>ยังไม่มีองค์กรในระบบ เลือก “เพิ่มองค์กรใหม่” เพื่อสร้างองค์กรพร้อมบัญชี Organizer</p>
        @endif
        <p class="admin-organizer-invite__feedback" data-account-invite-feedback role="status" aria-live="polite" hidden></p>
        @error('email')<p class="admin-organizer-invite__error" role="alert">{{ $message }}</p>@enderror
        @error('role')<p class="admin-organizer-invite__error" role="alert">{{ $message }}</p>@enderror
        @error('organization_id')<p class="admin-organizer-invite__error" role="alert">{{ $message }}</p>@enderror
        @error('new_organization_name')<p class="admin-organizer-invite__error" role="alert">{{ $message }}</p>@enderror
      </form>
    </section>
    <div class="bo-empty">
      <b>ส่วนจัดการรายชื่อผู้ใช้กำลังพัฒนา</b>
      <span>ฟอร์มด้านบนใช้ทดสอบสร้างบัญชีและส่งอีเมลเชิญตั้งรหัสผ่าน</span>
    </div>
  </div>
@endsection
