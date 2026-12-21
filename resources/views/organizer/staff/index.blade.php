{{--
 * index.blade.php
 * หน้าจัดการเจ้าหน้าที่ของ Organizer พร้อมค้นหา กรองสถานะ และจัดการรายการ
 * @Author 67160438 ณัฐชา ยวญเจริญ
 * @Create Date 5/12/2569
 * @Update Date 11/12/2569 67160438 ณัฐชา ยวญเจริญ
 * @Updated : 13/12/2569 67160440 ณิชาภัทร ขุนทอง
--}}
@extends('layouts.backoffice')

@section('title', 'จัดการเจ้าหน้าที่')
@section('body_class', 'page-organizer-staff')

@section('content')
<style>
    .staff-scope .staff-page {
        display: flex;
        flex-direction: column;
        gap: 16px;
        width: 100%;
        min-width: 0;
    }

    .staff-scope .staff-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin: 0;
    }

    .staff-scope .staff-heading .bo-title {
        margin: 0;
    }

    .staff-scope .staff-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 38px;
        padding: 8px 18px;
        border: 1px solid transparent;
        border-radius: 8px;
        font: inherit;
        font-size: 16px;
        font-weight: 600;
        line-height: 1.25;
        cursor: pointer;
        white-space: nowrap;
        transition: background-color .15s ease, border-color .15s ease;
    }

    .staff-scope .staff-button--add {
        background: #2563eb;
        color: #ffffff;
    }

    .staff-scope .staff-button--add:hover {
        background: #1d4ed8;
    }

    .staff-scope .staff-button--primary {
        background: #17253b;
        color: #ffffff;
    }

    .staff-scope .staff-button--primary:hover {
        background: #243654;
    }

    .staff-scope .staff-button--manage {
        min-height: 34px;
        padding: 7px 14px;
        background: #17253b;
        color: #ffffff;
        border-radius: 7px;
    }

    .staff-scope .staff-button--manage:hover {
        background: #243654;
    }

    .staff-scope .staff-button--secondary {
        border-color: #e2e8f0;
        background: #f1f5f9;
        color: #64748b;
    }

    .staff-scope .staff-button--secondary:hover {
        background: #e2e8f0;
        color: #334155;
    }

    /* แถบค้นหาและตัวกรองสถานะ */
    .staff-scope .staff-filter {
        display: flex;
        align-items: center;
        gap: 12px;
        width: 100%;
        min-width: 0;
        margin: 0;
        padding: 12px 14px;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
    }

    .staff-scope .staff-search {
        position: relative;
        display: flex;
        flex: 1 1 auto;
        align-items: center;
        min-width: 0;
    }

    .staff-scope .staff-search svg {
        position: absolute;
        left: 12px;
        width: 16px !important;
        height: 16px !important;
        min-width: 16px;
        min-height: 16px;
        max-width: 16px;
        max-height: 16px;
        fill: none;
        stroke: #94a3b8;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
        pointer-events: none;
    }

    .staff-scope .staff-search input {
        box-sizing: border-box;
        width: 100%;
        min-width: 0;
        height: 38px;
        padding: 8px 12px 8px 36px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        color: #1e293b;
        font: inherit;
        font-size: 16px;
    }

    .staff-scope .staff-search input::placeholder {
        color: #94a3b8;
    }

    /* Dropdown เลือกสถานะ */
    .staff-scope .staff-status-filter {
        position: relative;
        flex: 0 0 auto;
    }

    .staff-scope .staff-status-toggle {
        display: inline-flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        min-width: 112px;
        height: 38px;
        padding: 0 12px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        color: #334155;
        font: inherit;
        font-size: 16px;
        font-weight: 500;
        cursor: pointer;
        white-space: nowrap;
    }

    .staff-scope .staff-status-toggle svg {
        width: 16px !important;
        height: 16px !important;
        min-width: 16px;
        min-height: 16px;
        max-width: 16px;
        max-height: 16px;
        flex-shrink: 0;
        fill: none;
        stroke: #64748b;
        stroke-width: 1.8;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .staff-scope .staff-status-menu {
        position: absolute;
        top: calc(100% + 10px);
        right: 0;
        z-index: 35;
        min-width: 184px;
        padding: 4px 0;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, .16);
    }

    .staff-scope .staff-status-menu::before {
        content: "";
        position: absolute;
        top: -7px;
        right: 18px;
        width: 12px;
        height: 12px;
        background: #ffffff;
        border-left: 1px solid #e2e8f0;
        border-top: 1px solid #e2e8f0;
        transform: rotate(45deg);
    }

    .staff-scope .staff-status-menu[hidden] {
        display: none;
    }

    .staff-scope .staff-status-menu button {
        display: flex;
        align-items: center;
        width: 100%;
        padding: 13px 18px;
        border: 0;
        border-bottom: 1px solid #f1f5f9;
        background: transparent;
        color: #162238;
        font: inherit;
        font-size: 16px;
        font-weight: 500;
        text-align: left;
        cursor: pointer;
    }

    .staff-scope .staff-status-menu button:last-child {
        border-bottom: 0;
    }

    .staff-scope .staff-status-menu button:hover {
        background: #f8fafc;
    }

    .staff-scope .staff-status-menu button.is-selected {
        font-weight: 600;
    }

    /* การ์ดตาราง */
    .staff-scope .staff-table-card {
        width: 100%;
        min-width: 0;
        overflow: visible;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
    }

    .staff-scope .staff-table-scroll {
        width: 100%;
        overflow-x: auto;
        overflow-y: visible;
    }

    .staff-scope .staff-table {
        width: 100%;
        min-width: 860px;
        border-collapse: collapse;
        table-layout: fixed;
    }

    .staff-scope .staff-col-name { width: 18%; }
    .staff-scope .staff-col-concert { width: 56%; }
    .staff-scope .staff-col-status { width: 13%; }
    .staff-scope .staff-col-action { width: 13%; }

    .staff-scope .staff-table thead th {
        height: 40px;
        padding: 10px 16px;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #475569;
        font-size: 16px;
        font-weight: 600;
        text-align: center;
        white-space: nowrap;
    }

    .staff-scope .staff-table thead th:first-child,
    .staff-scope .staff-table tbody td:first-child {
        padding-left: 18px;
        text-align: left;
    }

    .staff-scope .staff-table tbody td {
        height: 49px;
        padding: 8px 14px;
        border-bottom: 1px solid #edf2f7;
        color: #1e293b;
        font-size: 16px;
        vertical-align: middle;
    }

    .staff-scope .staff-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .staff-scope .staff-name-cell {
        overflow: hidden;
        font-weight: 600;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* ปุ่มกล่องสิทธิ์คอนเสิร์ต */
    .staff-scope .staff-concert-trigger {
        display: flex;
        align-items: center;
        gap: 6px;
        width: 100%;
        min-height: 34px;
        box-sizing: border-box;
        overflow: hidden;
        padding: 4px 8px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #f8fafc;
        white-space: nowrap;
        cursor: pointer;
        transition: border-color .15s ease, background-color .15s ease;
    }

    .staff-scope .staff-concert-trigger:hover {
        border-color: #cbd5e1;
        background: #f1f5f9;
    }

    .staff-scope .concert-tag {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        max-width: 210px;
        overflow: hidden;
        padding: 4px 8px;
        border-radius: 6px;
        background: #e2e8f0;
        color: #334155;
        font-size: 16px;
        font-weight: 500;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .staff-scope .concert-tag--extra {
        background: #cbd5e1;
        color: #334155;
        font-weight: 600;
    }

    .staff-scope .staff-no-concert {
        overflow: hidden;
        color: #94a3b8;
        font-size: 16px;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .staff-scope .staff-status-cell,
    .staff-scope .staff-action-cell {
        text-align: center;
        white-space: nowrap;
    }

    .staff-scope .status-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 26px;
        padding: 3px 12px;
        border-radius: 999px;
        font-size: 16px;
        font-weight: 600;
    }

    .staff-scope .status-active {
        background: #dcfce7;
        color: #15803d;
    }

    .staff-scope .status-banned {
        background: #fee2e2;
        color: #dc2626;
    }

    /* Popup Menu ต่อแถว */
    .staff-scope .staff-action-wrap {
        position: relative;
        display: inline-flex;
        justify-content: center;
    }

    .staff-scope .staff-row-menu {
        position: fixed;
        z-index: 40;
        min-width: 112px;
        padding: 4px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, .16);
        text-align: left;
    }

    .staff-scope .staff-row-menu[hidden] {
        display: none;
    }

    .staff-scope .staff-row-menu__item {
        display: flex;
        align-items: center;
        width: 100%;
        padding: 7px 10px;
        border: 0;
        border-radius: 7px;
        background: transparent;
        color: #1e293b;
        font: inherit;
        font-size: 16px;
        font-weight: 500;
        text-align: left;
        cursor: pointer;
    }

    .staff-scope .staff-row-menu__item:hover {
        background: #f1f5f9;
    }

    .staff-scope .staff-row-menu__item--danger {
        color: #dc2626;
    }

    .staff-scope .staff-row-menu__item--danger:hover {
        background: #fef2f2;
    }

    .staff-scope .staff-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 4px;
        padding: 40px 16px;
        color: #64748b;
        text-align: center;
    }

    .staff-scope .staff-empty strong {
        color: #1e293b;
        font-size: 16px;
    }

    .staff-scope .staff-empty span {
        font-size: 16px;
        color: #94a3b8;
    }

    /* ส่วนท้ายตาราง / Pagination */
    .staff-scope .staff-table-footer {
        padding: 0 18px;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
        border-bottom-left-radius: 12px;
        border-bottom-right-radius: 12px;
    }

    .staff-scope .staff-table-footer .pager-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        min-height: 58px;
        margin: 0;
        padding: 10px 0;
        border: 0;
        background: transparent;
    }

    .staff-scope .staff-table-footer .pager-summary,
    .staff-scope .staff-count {
        margin: 0;
        color: #64748b;
        font-size: 16px;
    }

    .staff-scope .staff-table-footer .pager-summary strong,
    .staff-scope .staff-table-footer .pager-summary__total {
        color: #1e293b;
        font-weight: 700;
    }

    /* Dialog */
    .staff-scope dialog.staff-dialog {
        position: fixed;
        inset: 50% auto auto 50%;
        width: min(440px, calc(100% - 32px));
        max-width: 440px;
        max-height: min(90vh, 760px);
        margin: 0;
        padding: 0;
        transform: translate(-50%, -50%);
        overflow: auto;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        background: #ffffff;
        color: #1e293b;
        box-shadow: 0 22px 60px rgba(15, 23, 42, .24);
    }

    .staff-scope dialog.staff-dialog:not([open]) {
        display: none;
    }

    .staff-scope dialog.staff-dialog[open] {
        display: block;
    }

    /* Dialog รีเซ็ตรหัสผ่านให้มีขนาดกะทัดรัดตามแบบ Figma */
    .staff-scope dialog.staff-reset-dialog {
        width: min(320px, calc(100% - 32px));
        max-width: 320px;
        border-radius: 12px;
    }

    .staff-scope .staff-reset-dialog .staff-dialog-heading {
        align-items: center;
        padding: 14px 18px 12px;
    }

    .staff-scope .staff-reset-dialog .staff-dialog-heading h2 {
        font-size: 16px;
    }

    .staff-scope .staff-reset-dialog .staff-dialog-form {
        gap: 12px;
        padding: 14px 18px 16px;
    }

    .staff-scope .staff-reset-dialog .staff-form-field input[type="password"] {
        height: 36px;
        font-size: 16px;
    }

    .staff-scope .staff-reset-dialog .staff-dialog-actions {
        gap: 8px;
    }

    .staff-scope .staff-reset-dialog .staff-dialog-actions .staff-button {
        min-height: 38px;
        padding: 8px 10px;
        font-size: 16px;
    }

    .staff-scope dialog.staff-dialog::backdrop {
        background: rgba(15, 23, 42, .5);
    }

    .staff-scope .staff-dialog-heading {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding: 20px 24px 16px;
        border-bottom: 1px solid #e2e8f0;
    }

    .staff-scope .staff-dialog-eyebrow {
        margin: 0 0 4px;
        color: #64748b;
        font-size: 16px;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
    }

    .staff-scope .staff-dialog-heading h2 {
        margin: 0;
        color: #0f172a;
        font-size: 16px;
        font-weight: 700;
    }

    .staff-scope .staff-dialog-heading p.staff-dialog-sub {
        margin: 4px 0 0;
        color: #64748b;
        font-size: 16px;
    }

    .staff-scope .staff-dialog-close {
        flex: 0 0 auto;
        width: 30px;
        height: 30px;
        border: 0;
        border-radius: 8px;
        background: transparent;
        color: #64748b;
        font-size: 22px;
        line-height: 1;
        cursor: pointer;
    }

    .staff-scope .staff-dialog-close:hover {
        background: #f1f5f9;
        color: #0f172a;
    }

    .staff-scope .staff-dialog-form {
        display: flex;
        flex-direction: column;
        gap: 14px;
        padding: 20px 24px 24px;
    }

    .staff-scope .staff-form-field label {
        display: block;
        margin: 0 0 6px;
        color: #1e293b;
        font-size: 16px;
        font-weight: 600;
        text-align: left; /* จัดชื่อ Label ให้ชิดขอบซ้ายตรงกับช่องกรอกข้อมูล */
    }

    .staff-scope .staff-input-wrap {
        position: relative;
        display: flex;
        align-items: center;
    }

    .staff-scope .staff-form-field input[type="password"],
    .staff-scope .staff-form-field input[type="text"],
    .staff-scope .staff-form-field input[type="search"] {
        box-sizing: border-box;
        width: 100%;
        height: 40px;
        padding: 8px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        color: #0f172a;
        font: inherit;
        font-size: 16px;
    }

    .staff-scope .staff-form-field input[type="password"] {
        padding-right: 40px;
    }

    .staff-scope .staff-form-field input::placeholder {
        color: #94a3b8;
    }

    .staff-scope .staff-password-toggle {
        position: absolute;
        right: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        padding: 0;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: #94a3b8;
        cursor: pointer;
    }

    .staff-scope .staff-password-toggle:hover {
        color: #334155;
    }

    .staff-scope .staff-password-toggle svg {
        width: 16px !important;
        height: 16px !important;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.8;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .staff-scope .staff-password-hints {
        margin: 6px 0 0;
        padding-left: 16px;
        color: #64748b;
        font-size: 16px;
        line-height: 1.5;
    }

    /* Popup เลือกคอนเสิร์ต */
    .staff-scope .concert-picker-search {
        position: relative;
        display: flex;
        align-items: center;
    }

    .staff-scope .concert-picker-search svg {
        position: absolute;
        left: 12px;
        width: 15px !important;
        height: 15px !important;
        fill: none;
        stroke: #94a3b8;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
        pointer-events: none;
    }

    /* ต้อง specificity สูงกว่า .staff-form-field input[type="search"] ไม่งั้น padding-left ถูกทับ ไอคอนจะซ้อนกับ placeholder */
    .staff-scope .staff-form-field .concert-picker-search input[type="search"] {
        box-sizing: border-box;
        width: 100%;
        height: 38px;
        padding: 8px 12px 8px 36px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font: inherit;
        font-size: 16px;
    }

    .staff-scope .concert-picker-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        font-size: 16px;
    }

    .staff-scope .concert-picker-actions {
        display: flex;
        gap: 12px;
    }

    .staff-scope .concert-picker-link {
        padding: 0;
        border: 0;
        background: transparent;
        color: #2563eb;
        font: inherit;
        font-size: 16px;
        font-weight: 600;
        cursor: pointer;
    }

    .staff-scope .concert-picker-link:hover {
        text-decoration: underline;
    }

    .staff-scope .concert-picker-list {
        display: flex;
        flex-direction: column;
        gap: 6px;
        max-height: 260px;
        overflow-y: auto;
        padding-right: 2px;
    }

    .staff-scope .concert-picker-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 9px 10px;
        border-radius: 8px;
        cursor: pointer;
        transition: background-color .12s ease;
    }

    .staff-scope .concert-picker-item:hover {
        background: #f8fafc;
    }

    .staff-scope .concert-picker-item[hidden] {
        display: none;
    }

    .staff-scope .concert-picker-left {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .staff-scope .concert-picker-left input[type="checkbox"] {
        width: 15px;
        height: 15px;
        accent-color: #2f5de0;
        cursor: pointer;
    }

    .staff-scope .concert-picker-name {
        overflow: hidden;
        color: #1e293b;
        font-size: 16px;
        font-weight: 500;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .staff-scope .concert-picker-date {
        flex-shrink: 0;
        color: #64748b;
        font-size: 16px;
        white-space: nowrap;
    }

    /* ปรับ popup เลือกคอนเสิร์ตให้ตรงกับแบบ Figma */
    .staff-scope dialog.concert-picker-dialog {
        width: min(360px, calc(100% - 32px));
        max-width: 360px;
        border-radius: 12px;
    }

    .staff-scope .concert-picker-dialog .staff-dialog-heading {
        align-items: center;
        padding: 14px 20px 12px;
    }

    .staff-scope .concert-picker-dialog .staff-dialog-form {
        gap: 12px;
        padding: 14px 20px 0;
    }

    .staff-scope .concert-picker-dialog .concert-picker-list {
        max-height: 240px;
    }

    .staff-scope .concert-picker-dialog .staff-dialog-actions {
        margin: 4px -20px 0;
        padding: 14px 20px 16px;
        border-top: 1px solid #e2e8f0;
        gap: 10px;
    }

    .staff-scope .concert-picker-dialog .staff-button--secondary {
        background: #e8edf5;
        border-color: #e8edf5;
        color: #475569;
    }

    .staff-scope .concert-picker-dialog .staff-button--primary {
        background: #1e3a7a;
    }

    .staff-scope .concert-picker-dialog .staff-button--primary:hover {
        background: #26478f;
    }

    /* ฟอนต์ทุกตัวใน popup เลือกคอนเสิร์ต = 16px */
    .staff-scope dialog.concert-picker-dialog,
    .staff-scope .concert-picker-dialog .staff-dialog-heading h2,
    .staff-scope .concert-picker-dialog .staff-form-field .concert-picker-search input[type="search"],
    .staff-scope .concert-picker-dialog .concert-picker-link,
    .staff-scope .concert-picker-dialog .concert-picker-name,
    .staff-scope .concert-picker-dialog .concert-picker-date,
    .staff-scope .concert-picker-dialog .staff-dialog-actions .staff-button {
        font-size: 16px;
    }

    .staff-scope .concert-picker-dialog .staff-form-field .concert-picker-search input[type="search"] {
        height: 42px;
    }

    .staff-scope .concert-picker-dialog .concert-picker-left input[type="checkbox"] {
        width: 16px;
        height: 16px;
    }

    .staff-scope .staff-dialog-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-top: 6px;
    }

    .staff-scope .staff-dialog-actions .staff-button {
        height: 40px;
    }

    .staff-scope .staff-form-errors {
        margin: 14px 24px 0;
        padding: 10px 12px;
        border: 1px solid #fecaca;
        border-radius: 8px;
        background: #fef2f2;
        color: #b91c1c;
        font-size: 16px;
    }

    .staff-scope .staff-form-errors p {
        margin: 2px 0;
    }

    @media (max-width: 700px) {
        .staff-scope .staff-filter {
            flex-direction: column;
            align-items: stretch;
        }

        .staff-scope .staff-status-filter,
        .staff-scope .staff-status-toggle {
            width: 100%;
        }

        .staff-scope .staff-table-footer .pager-bar {
            flex-direction: column;
            align-items: flex-start;
        }
    }

    /* ===== Filter bar + Dropdown สถานะ: ย้ายมาจาก concert-management.css (.cm-*) ===== */
    .staff-scope .staff-filter {
        gap: 8px;
        padding: 16px;
        border: 0;
        outline: 1px solid #e2e8f0;
        outline-offset: -1px;
    }

    .staff-scope .staff-search input {
        height: 44px;
        border-color: #dfe4ec;
        color: #20283a;
    }

    .staff-scope .staff-search input:focus {
        outline: 0;
        border-color: #315da8;
        box-shadow: 0 0 0 3px rgba(49, 93, 168, .1);
    }

    .staff-scope .staff-search input::placeholder {
        color: #8b93a1;
    }

    .staff-scope .staff-status-filter {
        z-index: 10;
    }

    .staff-scope .staff-status-toggle {
        gap: 12px;
        min-width: 190px;
        height: 44px;
        padding: 0 14px;
        border: 1px solid #dfe4ec;
        border-radius: 8px;
        background: #ffffff;
        color: #2d3547;
        font-weight: 500;
        box-shadow: none;
    }

    .staff-scope .staff-status-toggle:hover,
    .staff-scope .staff-status-toggle[aria-expanded="true"] {
        border-color: #315da8;
        box-shadow: none;
    }

    .staff-scope .staff-status-toggle:focus-visible,
    .staff-scope .staff-status-menu button:focus-visible {
        outline: 2px solid #3b5bdb;
        outline-offset: 2px;
    }

    .staff-scope .staff-status-toggle svg {
        width: 16px !important;
        height: 16px !important;
        stroke: currentColor;
        stroke-width: 1.7;
    }

    .staff-scope .staff-status-menu {
        top: calc(100% + 6px);
        right: 0;
        min-width: 100%;
        padding: 5px;
        border: 1px solid #e0e5ed;
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(22, 34, 74, .15);
    }

    .staff-scope .staff-status-menu::before {
        display: none;
    }

    .staff-scope .staff-status-menu button {
        display: block;
        width: 100%;
        padding: 9px 12px;
        border: 0;
        border-radius: 8px;
        background: transparent;
        color: #30384a;
        font-weight: 500;
        text-align: left;
        white-space: nowrap;
    }

    .staff-scope .staff-status-menu button + button {
        margin-top: 0;
    }

    .staff-scope .staff-status-menu button:hover,
    .staff-scope .staff-status-menu button.is-selected {
        background: #f0f4fb;
        color: #204b95;
        font-weight: 500;
    }

    @media (max-width: 600px) {
        .staff-scope .staff-status-menu {
            left: 0;
            right: auto;
        }
    }
</style>

@php
    $selectedStatus = request('status', '');
    $statusOptions = [
        '' => 'สถานะทั้งหมด',
        'active' => 'ปกติ',
        'banned' => 'ถูกระงับบัญชี',
    ];
    $currentStatusLabel = $statusOptions[$selectedStatus] ?? 'สถานะทั้งหมด';

    // รายการคอนเสิร์ตสำหรับ popup เลือกคอนเสิร์ต (รองรับทั้งตัวแปรจริงและ fallback preview ฝั่ง frontend)
    $availableConcerts = collect($concerts ?? [])
        ->map(function ($c) {
            $eventDate = data_get($c, 'event_datetime');

            return [
                'id' => data_get($c, 'c_id'),
                'name' => data_get($c, 'name') ?? 'คอนเสิร์ต',
                'date' => $eventDate
                    ? \Illuminate\Support\Carbon::parse($eventDate)->format('d/m/Y')
                    : '',
            ];
        })->values()->all();
@endphp

<div class="staff-scope" data-staff-page>
    <div class="staff-page">
        <div class="staff-heading">
            <h1 class="bo-title">จัดการเจ้าหน้าที่</h1>
            <button type="button" class="staff-button staff-button--add" data-staff-create-trigger>+ เพิ่ม Staff</button>
        </div>

        <form method="GET" action="{{ route('organizer.staff.index') }}" class="staff-filter" data-staff-filter-form>
            <label class="staff-search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path></svg>
                <input type="search" name="search" value="{{ request('search') }}" placeholder="ค้นหาชื่อ หรือคอนเสิร์ต" aria-label="ค้นหาชื่อหรือคอนเสิร์ต">
            </label>

            <input type="hidden" name="status" value="{{ $selectedStatus }}" data-status-input>
            <div class="staff-status-filter" data-dropdown>
                <button class="staff-status-toggle" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
                    <span data-status-label>{{ $currentStatusLabel }}</span>
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 7.5 5 5 5-5"></path></svg>
                </button>
                <div class="staff-status-menu" data-dropdown-menu hidden>
                    @foreach($statusOptions as $value => $label)
                        <button type="button" data-status-value="{{ $value }}" @class(['is-selected' => $selectedStatus === $value])>{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </form>

        <section class="staff-table-card" aria-label="รายการเจ้าหน้าที่">
            @if($staffs->isEmpty())
                <div class="staff-empty">
                    <strong>{{ request()->filled('search') || request()->filled('status') ? 'ไม่พบเจ้าหน้าที่ที่ตรงกับเงื่อนไข' : 'ยังไม่มีเจ้าหน้าที่' }}</strong>
                    <span>{{ request()->filled('search') || request()->filled('status') ? 'ลองเปลี่ยนคำค้นหาหรือตัวกรองสถานะ' : 'เริ่มต้นด้วยการเพิ่มบัญชีเจ้าหน้าที่ใหม่' }}</span>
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
                                @php
                                    $activeAssignments = $staff->concertAssignments->where('status', 1);
                                    $assignedConcertIds = $activeAssignments->pluck('sc_concert_id')->filter()->values()->all();

                                    $activeConcerts = $activeAssignments
                                        ->map(function ($assignment) {
                                            $concert = $assignment->concert;
                                            return $concert
                                                ? ($concert->getAttribute('c_name')
                                                    ?? $concert->getAttribute('concert_name')
                                                    ?? $concert->getAttribute('name')
                                                    ?? $concert->getAttribute('title')
                                                    ?? 'คอนเสิร์ต #' . $assignment->sc_concert_id)
                                                : 'คอนเสิร์ต #' . $assignment->sc_concert_id;
                                        })
                                        ->unique()
                                        ->values();

                                    $visibleConcerts = $activeConcerts->take(4);
                                    $extraCount = max(0, $activeConcerts->count() - 4);
                                    $isResetError = old('_staff_form_context') === 'reset-' . $staff->u_id;
                                @endphp
                                <tr>
                                    <td class="staff-name-cell"><strong>{{ $staff->displayName() }}</strong></td>
                                    <td>
                                        <button
                                            type="button"
                                            class="staff-concert-trigger"
                                            data-concert-picker-trigger
                                            data-staff-id="{{ $staff->u_id }}"
                                            data-staff-name="{{ $staff->displayName() }}"
                                            data-concert-ids='@json($assignedConcertIds)'
                                            title="คลิกเพื่อกำหนดสิทธิ์คอนเสิร์ต"
                                        >
                                            @forelse($visibleConcerts as $concertName)
                                                <span class="concert-tag">{{ $concertName }}</span>
                                            @empty
                                                <span class="staff-no-concert">ยังไม่ได้กำหนดสิทธิ์</span>
                                            @endforelse
                                            @if($extraCount > 0)
                                                <span class="concert-tag concert-tag--extra">+{{ $extraCount }}</span>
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
                                        <div class="staff-action-wrap">
                                            <button
                                                type="button"
                                                class="staff-button staff-button--manage"
                                                data-staff-menu-trigger
                                                data-menu-id="staff-row-menu-{{ $staff->u_id }}"
                                                aria-haspopup="menu"
                                                aria-expanded="false"
                                            >จัดการบัญชี</button>

                                            <div
                                                id="staff-row-menu-{{ $staff->u_id }}"
                                                class="staff-row-menu"
                                                role="menu"
                                                hidden
                                            >
                                                <button
                                                    type="button"
                                                    class="staff-row-menu__item"
                                                    role="menuitem"
                                                    data-staff-reset-trigger
                                                    data-staff-name="{{ $staff->displayName() }}"
                                                    data-staff-email="{{ $staff->email }}"
                                                    data-password-action="{{ route('organizer.staff.password', $staff->u_id) }}"
                                                    data-dialog-id="staff-reset-dialog-{{ $staff->u_id }}"
                                                >รีเซ็ตรหัสผ่าน</button>

                                                <form
                                                    method="POST"
                                                    action="{{ route('organizer.staff.status', $staff->u_id) }}"
                                                    onsubmit="return confirm('ยืนยันการ{{ $staff->isActive() ? 'ระงับบัญชี' : 'ปลดระงับบัญชี' }}?')"
                                                >
                                                    @csrf
                                                    @method('PATCH')
                                                    <button
                                                        type="submit"
                                                        class="staff-row-menu__item staff-row-menu__item--danger"
                                                        role="menuitem"
                                                    >{{ $staff->isActive() ? 'ระงับบัญชี' : 'ปลดระงับบัญชี' }}</button>
                                                </form>
                                            </div>
                                        </div>

                                        {{-- Popup ตั้งรหัสผ่านใหม่ --}}
                                        <dialog
                                            id="staff-reset-dialog-{{ $staff->u_id }}"
                                            class="staff-dialog staff-reset-dialog"
                                            data-open-on-load="{{ ($isResetError && $errors->any()) ? 'true' : 'false' }}"
                                            aria-labelledby="staff-reset-title-{{ $staff->u_id }}"
                                        >
                                            <div class="staff-dialog-heading">
                                                <div>
                                                    <h2 id="staff-reset-title-{{ $staff->u_id }}">ตั้งรหัสผ่านใหม่</h2>
                                                </div>
                                                <button type="button" class="staff-dialog-close" aria-label="ปิดหน้าต่าง" data-staff-dialog-close>&times;</button>
                                            </div>

                                            @if($isResetError && $errors->any())
                                                <div class="staff-form-errors" role="alert">
                                                    @foreach($errors->all() as $error)
                                                        <p>{{ $error }}</p>
                                                    @endforeach
                                                </div>
                                            @endif

                                            <form class="staff-dialog-form" method="POST" action="{{ route('organizer.staff.password', $staff->u_id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="_staff_form_context" value="reset-{{ $staff->u_id }}">

                                                <div class="staff-form-field">
                                                    <label for="staff-new-password-{{ $staff->u_id }}">รหัสผ่านใหม่</label>
                                                    <div class="staff-input-wrap">
                                                        <input id="staff-new-password-{{ $staff->u_id }}" type="password" name="password" placeholder="กรอกรหัสผ่านใหม่" required minlength="8" autocomplete="new-password">
                                                        <button type="button" class="staff-password-toggle" aria-label="แสดงหรือซ่อนรหัสผ่าน" data-password-toggle>
                                                            <svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                        </button>
                                                    </div>
                                                </div>

                                                <div class="staff-form-field">
                                                    <label for="staff-password-confirmation-{{ $staff->u_id }}">ยืนยันรหัสผ่านใหม่</label>
                                                    <div class="staff-input-wrap">
                                                        <input id="staff-password-confirmation-{{ $staff->u_id }}" type="password" name="password_confirmation" placeholder="กรอกรหัสผ่านใหม่อีกครั้ง" required minlength="8" autocomplete="new-password">
                                                        <button type="button" class="staff-password-toggle" aria-label="แสดงหรือซ่อนรหัสผ่าน" data-password-toggle>
                                                            <svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                        </button>
                                                    </div>
                                                </div>

                                                <div class="staff-dialog-actions">
                                                    <button type="button" class="staff-button staff-button--secondary" data-staff-dialog-close>ยกเลิก</button>
                                                    <button type="submit" class="staff-button staff-button--primary">ยืนยัน</button>
                                                </div>
                                            </form>
                                        </dialog>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="staff-table-footer">
                @if(View::exists('partials.pagination'))
                    @include('partials.pagination', ['paginator' => $staffs, 'unit' => 'รายการ', 'framed' => false, 'emphasizeTotal' => true])
                @else
                    <div class="pager-bar">
                        <p class="pager-summary">
                            แสดง {{ $staffs->firstItem() ?? 0 }} - {{ $staffs->lastItem() ?? 0 }} จากทั้งหมด <strong class="pager-summary__total">{{ $staffs->total() }}</strong> รายการ
                        </p>
                        <div>
                            {{ $staffs->links() }}
                        </div>
                    </div>
                @endif
            </div>
        </section>
    </div>

    {{-- Popup เลือกคอนเสิร์ต (UI ฝั่ง Frontend) --}}
    <dialog class="staff-dialog concert-picker-dialog" data-concert-picker-dialog aria-labelledby="concert-picker-title">
        <div class="staff-dialog-heading">
            <h2 id="concert-picker-title">เลือกคอนเสิร์ต</h2>
            <button type="button" class="staff-dialog-close" aria-label="ปิดหน้าต่าง" data-concert-picker-close>&times;</button>
        </div>

        <form class="staff-dialog-form" data-concert-picker-form method="POST" data-url-template="{{ route('organizer.staff.concerts.update', ['staffId' => '__STAFF_ID__']) }}">
            @csrf
            @method('PUT')
            <div class="staff-form-field">
                <div class="concert-picker-search">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path></svg>
                    <input type="search" placeholder="ค้นหาคอนเสิร์ต..." aria-label="ค้นหาคอนเสิร์ต" data-concert-picker-search>
                </div>
            </div>

            <div class="concert-picker-toolbar">
                <button type="button" class="concert-picker-link" data-concert-select-all>เลือกทั้งหมด</button>
                <button type="button" class="concert-picker-link" data-concert-clear-all>ล้างทั้งหมด</button>
            </div>

            <div class="concert-picker-list" data-concert-picker-list>
                @foreach($availableConcerts as $item)
                    <label class="concert-picker-item" data-concert-item data-concert-name="{{ mb_strtolower($item['name']) }}">
                        <span class="concert-picker-left">
                            <input type="checkbox" name="concert_ids[]" value="{{ $item['id'] }}" data-concert-checkbox>
                            <span class="concert-picker-name">{{ $item['name'] }}</span>
                        </span>
                        <span class="concert-picker-date">{{ $item['date'] }}</span>
                    </label>
                @endforeach
            </div>

            <div class="staff-dialog-actions">
                <button type="button" class="staff-button staff-button--secondary" data-concert-picker-close>ยกเลิก</button>
                <button type="submit" class="staff-button staff-button--primary">บันทึก</button>
            </div>
        </form>
    </dialog>

    {{-- Dialog เพิ่มบัญชี Staff --}}
    <dialog
        class="staff-dialog staff-create-dialog"
        data-staff-create-dialog
        data-open-on-load="{{ old('_staff_form_context') === 'create' ? 'true' : 'false' }}"
        aria-labelledby="staff-create-title"
    >
        <div class="staff-dialog-heading">
            <div>
                <p class="staff-dialog-eyebrow">STAFF ACCESS</p>
                <h2 id="staff-create-title">เพิ่มบัญชี Staff</h2>
            </div>
            <button type="button" class="staff-dialog-close" aria-label="ปิดหน้าต่าง" data-staff-create-close>&times;</button>
        </div>

        @if(old('_staff_form_context') === 'create' && $errors->any())
            <div class="staff-form-errors" role="alert">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form class="staff-dialog-form" method="POST" action="{{ route('organizer.staff.store') }}">
            @csrf
            <input type="hidden" name="_staff_form_context" value="create">

            <div class="staff-form-field">
                <label for="staff-username">ชื่อผู้ใช้</label>
                <div class="staff-input-wrap">
                    <input id="staff-username" type="text" name="username" value="{{ old('username') }}" placeholder="เช่น staff_praew" autocomplete="username" required>
                </div>
            </div>

            <div class="staff-form-field">
                <label for="staff-password">รหัสผ่าน</label>
                <div class="staff-input-wrap">
                    <input id="staff-password" type="password" name="password" placeholder="อย่างน้อย 8 ตัวอักษร" required minlength="8" autocomplete="new-password">
                    <button type="button" class="staff-password-toggle" aria-label="แสดงหรือซ่อนรหัสผ่าน" data-password-toggle>
                        <svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>
                </div>
                <ul class="staff-password-hints">
                    <li>รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร</li>
                    <li>รหัสผ่านต้องมีตัวอักษรภาษาอังกฤษพิมพ์เล็ก พิมพ์ใหญ่ และตัวเลข</li>
                </ul>
            </div>

            <div class="staff-form-field">
                <label for="staff-password-confirmation">ยืนยันรหัสผ่าน</label>
                <div class="staff-input-wrap">
                    <input id="staff-password-confirmation" type="password" name="password_confirmation" placeholder="กรอกรหัสผ่านอีกครั้ง" required minlength="8" autocomplete="new-password">
                    <button type="button" class="staff-password-toggle" aria-label="แสดงหรือซ่อนรหัสผ่าน" data-password-toggle>
                        <svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>
                </div>
            </div>

            <div class="staff-dialog-actions">
                <button type="button" class="staff-button staff-button--secondary" data-staff-create-close>ยกเลิก</button>
                <button type="submit" class="staff-button staff-button--primary">บันทึก</button>
            </div>
        </form>
    </dialog>
</div>

<script>
(() => {
    const scope = document.querySelector('[data-staff-page]');
    if (!scope) return;

    // 1. Dropdown กรองสถานะ
    const filterForm = scope.querySelector('[data-staff-filter-form]');
    const dropdown = scope.querySelector('[data-dropdown]');
    const toggleBtn = dropdown?.querySelector('[data-dropdown-toggle]');
    const menu = dropdown?.querySelector('[data-dropdown-menu]');
    const statusInput = filterForm?.querySelector('[data-status-input]');
    const statusLabel = toggleBtn?.querySelector('[data-status-label]');

    const closeStatusDropdown = () => {
        if (!menu || !toggleBtn) return;
        menu.hidden = true;
        toggleBtn.setAttribute('aria-expanded', 'false');
    };

    if (dropdown && toggleBtn && menu && statusInput && filterForm) {
        // ไม่ต้องเพิ่ม click listener ให้ปุ่ม toggle ซ้ำอีก
        // เพราะ resources/js/shared/dropdown.js จัดการเปิด/ปิดเมนูให้อยู่แล้ว

        menu.querySelectorAll('[data-status-value]').forEach((optionBtn) => {
            optionBtn.addEventListener('click', () => {
                const val = optionBtn.getAttribute('data-status-value') ?? '';
                statusInput.value = val;
                if (statusLabel) {
                    statusLabel.textContent = optionBtn.textContent.trim();
                }
                menu.querySelectorAll('[data-status-value]').forEach((btn) => {
                    btn.classList.toggle('is-selected', btn === optionBtn);
                });
                closeStatusDropdown();
                filterForm.requestSubmit();
            });
        });
    }

    // 2. Popup Menu ต่อแถว (จัดการบัญชี)
    const rowMenus = Array.from(scope.querySelectorAll('.staff-row-menu'));
    const rowTriggers = Array.from(scope.querySelectorAll('[data-staff-menu-trigger]'));

    const closeRowMenus = () => {
        rowMenus.forEach((m) => { m.hidden = true; });
        rowTriggers.forEach((t) => t.setAttribute('aria-expanded', 'false'));
    };

    rowTriggers.forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            event.stopPropagation();
            closeStatusDropdown();

            const menuId = trigger.getAttribute('data-menu-id');
            const targetMenu = menuId ? document.getElementById(menuId) : null;
            if (!targetMenu) return;

            const wasOpen = !targetMenu.hidden;
            closeRowMenus();
            if (wasOpen) return;

            const rect = trigger.getBoundingClientRect();
            targetMenu.hidden = false;
            targetMenu.style.top = `${Math.min(window.innerHeight - targetMenu.offsetHeight - 12, rect.bottom + 6)}px`;
            targetMenu.style.left = `${Math.max(12, rect.right - targetMenu.offsetWidth)}px`;
            trigger.setAttribute('aria-expanded', 'true');
        });
    });

    // 3. Dialog เพิ่ม Staff / ตั้งรหัสผ่านใหม่ / เลือกคอนเสิร์ต
    const openDialog = (dialog) => {
        if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
            dialog.showModal();
        }
    };

    const closeDialog = (dialog) => {
        if (dialog && typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        }
    };

    const createDialog = scope.querySelector('[data-staff-create-dialog]');
    const createTrigger = scope.querySelector('[data-staff-create-trigger]');
    if (createDialog && createTrigger) {
        createTrigger.addEventListener('click', () => {
            closeRowMenus();
            openDialog(createDialog);
        });
    }

    scope.querySelectorAll('[data-staff-reset-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            closeRowMenus();
            const dialogId = trigger.getAttribute('data-dialog-id');
            const dialog = dialogId ? document.getElementById(dialogId) : null;
            openDialog(dialog);
        });
    });

    // Popup เลือกคอนเสิร์ต
    const pickerDialog = scope.querySelector('[data-concert-picker-dialog]');
    const pickerForm = pickerDialog?.querySelector('[data-concert-picker-form]');
    const pickerSearchInput = pickerDialog?.querySelector('[data-concert-picker-search]');
    const pickerItems = Array.from(pickerDialog?.querySelectorAll('[data-concert-item]') ?? []);
    const pickerCheckboxes = Array.from(pickerDialog?.querySelectorAll('[data-concert-checkbox]') ?? []);

    const filterPickerList = () => {
        const q = (pickerSearchInput?.value ?? '').trim().toLowerCase();
        pickerItems.forEach((item) => {
            const name = item.getAttribute('data-concert-name') ?? '';
            item.hidden = q !== '' && !name.includes(q);
        });
    };

    scope.querySelectorAll('[data-concert-picker-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            closeRowMenus();
            if (!pickerDialog || !pickerForm) return;

            // กำหนด URL สำหรับบันทึกสิทธิ์คอนเสิร์ตของ Staff ที่เลือก
            const staffId = trigger.getAttribute('data-staff-id');
            const urlTemplate = pickerForm.getAttribute('data-url-template');

            if (!staffId || !urlTemplate) return;

            pickerForm.action = urlTemplate.replace(
                '__STAFF_ID__',
                encodeURIComponent(staffId)
            );

            // ดึงรายการคอนเสิร์ตที่ Staff ได้รับสิทธิ์อยู่แล้ว
            let selectedIds = [];
            try {
                selectedIds = JSON.parse(
                    trigger.getAttribute('data-concert-ids') || '[]'
                ).map(String);
            } catch (_) {
                selectedIds = [];
            }

            // ติ๊กคอนเสิร์ตที่ Staff ได้รับสิทธิ์อยู่แล้ว
            pickerCheckboxes.forEach((cb) => {
                cb.checked = selectedIds.includes(String(cb.value));
            });

            if (pickerSearchInput) {
                pickerSearchInput.value = '';
            }

            filterPickerList();
            openDialog(pickerDialog);
        });
    });

    pickerSearchInput?.addEventListener('input', filterPickerList);

    pickerDialog?.querySelector('[data-concert-select-all]')?.addEventListener('click', () => {
        pickerItems.forEach((item) => {
            if (!item.hidden) {
                const cb = item.querySelector('[data-concert-checkbox]');
                if (cb) cb.checked = true;
            }
        });
    });

    pickerDialog?.querySelector('[data-concert-clear-all]')?.addEventListener('click', () => {
        pickerItems.forEach((item) => {
            if (!item.hidden) {
                const cb = item.querySelector('[data-concert-checkbox]');
                if (cb) cb.checked = false;
            }
        });
    });

    pickerDialog?.querySelectorAll('[data-concert-picker-close]').forEach((btn) => {
        btn.addEventListener('click', () => closeDialog(pickerDialog));
    });

    scope.querySelectorAll('[data-staff-dialog-close], [data-staff-create-close]').forEach((button) => {
        button.addEventListener('click', () => closeDialog(button.closest('dialog')));
    });

    scope.querySelectorAll('dialog.staff-dialog').forEach((dialog) => {
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) closeDialog(dialog);
        });
        if (dialog.dataset.openOnLoad === 'true') {
            openDialog(dialog);
        }
    });

    // 4. ปุ่มแสดง/ซ่อนรหัสผ่าน
    scope.querySelectorAll('[data-password-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = btn.parentElement?.querySelector('input');
            if (!input) return;
            input.type = input.type === 'password' ? 'text' : 'password';
        });
    });

    document.addEventListener('click', (event) => {
        if (dropdown && !dropdown.contains(event.target)) {
            closeStatusDropdown();
        }
        if (!event.target.closest('.staff-row-menu') && !event.target.closest('[data-staff-menu-trigger]')) {
            closeRowMenus();
        }
    });

    window.addEventListener('scroll', closeRowMenus, { passive: true });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeStatusDropdown();
            closeRowMenus();
        }
    });
})();
</script>
@endsection
