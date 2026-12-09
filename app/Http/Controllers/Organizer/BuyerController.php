<?php

/**
 * BuyerController
 * หน้ารายการผู้ซื้อตั๋วของ Organizer: เลือกคอนเสิร์ต ค้นหา กรองโซน/สถานะ และแบ่งหน้า (ออกตั๋วใหม่ยังไม่ได้ทำ)
 * Author : 67160141 พรไพลิน ศรีภา
 * Created : 09/12/2569
 * Updated : 09/12/2569 67160141 พรไพลิน ศรีภา
 */

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Concert;
use App\Services\BuyerListService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BuyerController extends Controller
{
    /* ความยาวคำค้นหาสูงสุด (เท่ากับหน้าจัดการคอนเสิร์ต) */
    private const MAX_SEARCH_LENGTH = 120;

    public function __construct(private readonly BuyerListService $buyers)
    {
    }

    /**
     * index($request)
     * แสดงตารางผู้ซื้อของคอนเสิร์ตที่เลือก (?concert_id=) ถ้าไม่ส่งจะใช้คอนเสิร์ตแรกใน dropdown
     * คอนเสิร์ตขององค์กรอื่น หรือที่ยังไม่เปิดขาย ได้ 404
     *
     * @param Request $request concert_id, q, zone_id, status, page
     * @return View organizer.buyers.index
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'concert_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:' . self::MAX_SEARCH_LENGTH],
            'zone_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(BuyerListService::STATUS_LABELS))],
        ]);
        $filters = [
            'q' => trim((string) ($validated['q'] ?? '')),
            'zone_id' => (string) ($validated['zone_id'] ?? ''),
            'status' => (string) ($validated['status'] ?? ''),
        ];

        $organizationId = Auth::user()->u_organization_id;

        abort_if(! $organizationId, 403, 'บัญชีผู้จัดยังไม่ได้ผูกกับองค์กร');

        $concerts = $this->buyers->concertsForPicker((int) $organizationId);
        $concertId = (int) ($validated['concert_id'] ?? ($concerts[0]['id'] ?? 0));
        $selectedConcert = collect($concerts)->firstWhere('id', $concertId);

        if ($concertId && ! $selectedConcert) {
            abort(404);
        }

        $concert = $selectedConcert
            ? Concert::query()->where('c_organization_id', $organizationId)->findOrFail($concertId)
            : null;

        return view('organizer.buyers.index', [
            'concerts' => $concerts,
            'selectedConcert' => $selectedConcert,
            'zones' => $concert ? $this->buyers->zones($concert) : [],
            'statusOptions' => BuyerListService::STATUS_LABELS,
            'statusBadges' => BuyerListService::STATUS_BADGES,
            'filters' => $filters,
            'rows' => $concert
                ? $this->buyers->paginate($concert, $filters)
                : new LengthAwarePaginator([], 0, BuyerListService::PER_PAGE),
        ]);
    }
}
