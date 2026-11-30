<?php

/**
 * UserController (Admin)
 * แสดงหน้าจัดการผู้ใช้และหน้า mock แยกสำหรับทดสอบการเชิญบัญชี
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * index()
     * แสดงหน้าจัดการผู้ใช้ใน flow ปกติ
     * param : -
     * return : View admin.users.index
     */
    public function index(): View
    {
        return view('admin.users.index');
    }

    /**
     * mock()
     * แสดงหน้าทดสอบเชิญบัญชีและรายชื่อองค์กร โดยไม่รวมกับหน้าจัดการผู้ใช้
     * param : -
     * return : View admin.mock.users.index พร้อมรายชื่อองค์กร
     */
    public function mock(): View
    {
        return view('admin.mock.users.index', [
            'organizations' => Organization::query()
                ->orderBy('name')
                ->get(['org_id', 'name']),
        ]);
    }
}
