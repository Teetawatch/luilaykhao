<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TransferService;
use App\Models\VanHire;
use App\Models\VanHirePackage;
use App\Services\VanHireService;
use App\Support\PickupZone;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * หลังบ้านเหมารถตู้รายวัน — ตั้งแพ็กเกจ ตอบคำขอ ตรวจสลิป จัดรถ คืนเงิน
 * (ตัวเลือกรถ/คนขับใช้ GET admin/transfers/options ร่วมกับรถรับส่ง)
 */
class AdminVanHireController extends Controller
{
    use ApiResponse;

    private const ACTIONS = ['accept', 'decline', 'approve-slip', 'reject-slip', 'assign', 'complete', 'cancel', 'refunded'];

    public function __construct(private VanHireService $hires) {}

    public function packages(): JsonResponse
    {
        $packages = VanHirePackage::withCount(['hires as open_count' => fn ($q) => $q->whereIn('status', VanHire::OPEN_STATUSES)])
            ->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (VanHirePackage $p) => [
                ...$p->only([
                    'id', 'title', 'description', 'area', 'base_lat', 'base_lng', 'service_zone', 'hours_per_day',
                    'min_days', 'max_days', 'min_days_ahead', 'cover_image', 'is_active', 'sort_order',
                ]),
                'vehicle_tiers' => $p->vehicleTiers(),
                'overtime_per_hour' => $p->overtime_per_hour !== null ? (float) $p->overtime_per_hour : null,
                'driver_overnight_fee' => $p->driver_overnight_fee !== null ? (float) $p->driver_overnight_fee : null,
                'includes' => $p->listOf('includes'),
                'excludes' => $p->listOf('excludes'),
                'from_price' => $p->fromPrice(),
                'from_price_max' => $p->fromPriceMax(),
                'vehicle_photos' => $p->vehiclePhotos(),
                'driver_ids' => $p->driverIds(),
                'open_count' => $p->open_count,
            ]);

        return $this->success($packages);
    }

    public function storePackage(Request $request): JsonResponse
    {
        $package = VanHirePackage::create($this->validatePackage($request));

        return $this->success(['id' => $package->id], 'เพิ่มแพ็กเกจเหมารถแล้ว', 201);
    }

    public function updatePackage(Request $request, VanHirePackage $package): JsonResponse
    {
        $package->update($this->validatePackage($request));

        return $this->success(['id' => $package->id], 'บันทึกแพ็กเกจแล้ว');
    }

    public function destroyPackage(VanHirePackage $package): JsonResponse
    {
        if ($package->hires()->exists()) {
            $package->update(['is_active' => false]);

            return $this->success(['id' => $package->id, 'is_active' => false], 'แพ็กเกจนี้มีคำขอแล้ว จึงปิดการขายแทนการลบ');
        }

        $package->delete();

        return $this->success(['id' => $package->id, 'deleted' => true], 'ลบแพ็กเกจแล้ว');
    }

    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'attention');
        $q = trim((string) $request->query('q', ''));
        $today = now('Asia/Bangkok')->toDateString();

        $hires = VanHire::with(['package', 'user'])
            ->when($status === 'attention', fn ($query) => $query->where(function ($w) use ($today) {
                $w->whereIn('status', [VanHire::STATUS_REQUESTED, VanHire::STATUS_PAYMENT_REVIEW])
                    ->orWhere(fn ($x) => $x->where('status', VanHire::STATUS_CONFIRMED)->whereNull('assigned_at')->where('end_date', '>=', $today))
                    ->orWhere('refund_status', VanHire::REFUND_PENDING);
            }))
            ->when($status === 'unassigned', fn ($query) => $query->where('status', VanHire::STATUS_CONFIRMED)->whereNull('assigned_at')->where('end_date', '>=', $today))
            ->when($status === 'upcoming', fn ($query) => $query->whereIn('status', [VanHire::STATUS_CONFIRMED])->where('end_date', '>=', $today))
            ->when($status === 'closed', fn ($query) => $query->whereIn('status', [VanHire::STATUS_DECLINED, VanHire::STATUS_EXPIRED, VanHire::STATUS_CANCELLED]))
            ->when(in_array($status, [
                VanHire::STATUS_REQUESTED, VanHire::STATUS_AWAITING_PAYMENT, VanHire::STATUS_PAYMENT_REVIEW,
                VanHire::STATUS_CONFIRMED, VanHire::STATUS_COMPLETED,
            ], true), fn ($query) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($q) {
                $w->where('ref', 'like', "%{$q}%")
                    ->orWhere('contact_name', 'like', "%{$q}%")
                    ->orWhere('contact_phone', 'like', "%{$q}%")
                    ->orWhere('vehicle_plate', 'like', "%{$q}%");
            }))
            ->orderBy('start_date')->orderBy('id')
            ->limit(200)->get()
            ->map(fn (VanHire $h) => $this->hires->presentAdmin($h));

        return $this->success(['items' => $hires, 'summary' => $this->hires->summary()]);
    }

    public function summary(): JsonResponse
    {
        return $this->success($this->hires->summary());
    }

    public function show(VanHire $vanHire): JsonResponse
    {
        return $this->success($this->hires->presentAdmin($vanHire));
    }

    public function update(Request $request, VanHire $vanHire): JsonResponse
    {
        $data = $request->validate([
            'cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $vanHire->update($data);

        return $this->success($this->hires->presentAdmin($vanHire->refresh()), 'บันทึกแล้ว');
    }

    /** DELETE admin/van-hires/{id} — ลบคำขอที่จบแล้วทิ้งจริง (แอดมินเท่านั้น) */
    public function destroy(VanHire $vanHire): JsonResponse
    {
        try {
            $this->hires->delete($vanHire);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(['id' => $vanHire->id, 'deleted' => true], 'ลบคำขอ '.$vanHire->ref.' แล้ว');
    }

    public function action(Request $request, VanHire $vanHire, string $action): JsonResponse
    {
        abort_unless(in_array($action, self::ACTIONS, true), 404);

        try {
            [$hire, $message] = match ($action) {
                'accept' => [$this->hires->accept(
                    $vanHire,
                    $request->filled('total_amount') ? (float) $request->validate(['total_amount' => ['numeric', 'min:1', 'max:10000000']])['total_amount'] : null,
                    $request->validate(['quote_note' => ['nullable', 'string', 'max:1000']])['quote_note'] ?? null,
                ), 'ยืนยันรถว่างและแจ้งราคาลูกค้าแล้ว'],
                'decline' => [$this->hires->decline($vanHire, $this->reason($request)), 'แจ้งลูกค้าว่ารถไม่ว่างแล้ว'],
                'approve-slip' => [$this->hires->confirmPayment($vanHire, $request->user()), 'ยืนยันการชำระเงินแล้ว'],
                'reject-slip' => [$this->hires->rejectSlip($vanHire, $this->reason($request)), 'แจ้งลูกค้าให้แนบสลิปใหม่แล้ว'],
                'assign' => [$this->hires->assign($vanHire, $request->validate([
                    'vehicle_id' => ['nullable', 'integer'],
                    'driver_id' => ['nullable', 'integer'],
                    'provider_name' => ['nullable', 'string', 'max:160'],
                    'provider_license_no' => ['nullable', 'string', 'max:80'],
                    'vehicle_plate' => ['nullable', 'string', 'max:40'],
                    'vehicle_desc' => ['nullable', 'string', 'max:120'],
                    'driver_name' => ['nullable', 'string', 'max:120'],
                    'driver_phone' => ['nullable', 'string', 'max:30'],
                    'vehicle_photo' => ['nullable', 'string', 'max:500'],
                    'driver_photo' => ['nullable', 'string', 'max:500'],
                ])), 'จัดรถและแจ้งลูกค้าแล้ว'],
                'complete' => [$this->hires->complete($vanHire), 'ปิดงานแล้ว'],
                'cancel' => [$this->hires->cancelByStaff(
                    $vanHire,
                    $this->reason($request),
                    $request->filled('refund_amount') ? (float) $request->validate(['refund_amount' => ['numeric', 'min:0', 'max:10000000']])['refund_amount'] : null,
                ), 'ยกเลิกและแจ้งลูกค้าแล้ว'],
                'refunded' => [$this->hires->markRefunded(
                    $vanHire,
                    $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null,
                ), 'บันทึกการคืนเงินแล้ว'],
            };
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->hires->presentAdmin($hire), $message);
    }

    private function reason(Request $request): string
    {
        return trim($request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'กรอกเหตุผลให้ลูกค้าเห็นด้วย'],
        )['reason']);
    }

    /** @return array<string, mixed> */
    private function validatePackage(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'area' => ['nullable', 'string', 'max:120'],
            'base_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'base_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'service_zone' => ['nullable', 'array'],
            'hours_per_day' => ['required', 'integer', 'min:1', 'max:24'],
            'vehicle_tiers' => ['required', 'array', 'min:1', 'max:10'],
            'vehicle_tiers.*.key' => ['nullable', 'string', 'max:40'],
            'vehicle_tiers.*.label' => ['required', 'string', 'max:120'],
            'vehicle_tiers.*.max_passengers' => ['required', 'integer', 'min:1', 'max:60'],
            'vehicle_tiers.*.max_luggage' => ['nullable', 'integer', 'min:0', 'max:60'],
            'vehicle_tiers.*.price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'vehicle_tiers.*.price_max' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'overtime_per_hour' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'driver_overnight_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'includes' => ['nullable', 'array', 'max:20'],
            'includes.*' => ['nullable', 'string', 'max:200'],
            'excludes' => ['nullable', 'array', 'max:20'],
            'excludes.*' => ['nullable', 'string', 'max:200'],
            'min_days' => ['required', 'integer', 'min:1', 'max:30'],
            'max_days' => ['required', 'integer', 'min:1', 'max:30', 'gte:min_days'],
            'min_days_ahead' => ['required', 'integer', 'min:0', 'max:60'],
            'cover_image' => ['nullable', 'string', 'max:500'],
            'vehicle_photos' => ['nullable', 'array', 'max:'.VanHirePackage::MAX_VEHICLE_PHOTOS],
            'vehicle_photos.*' => ['nullable', 'string', 'max:500'],
            'driver_ids' => ['nullable', 'array', 'max:'.VanHirePackage::MAX_DRIVERS],
            'driver_ids.*' => ['integer', 'exists:drivers,id'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'vehicle_tiers.required' => 'ใส่ราคารถอย่างน้อย 1 ขนาด',
            'max_days.gte' => 'จำนวนวันสูงสุดต้องไม่น้อยกว่าจำนวนวันต่ำสุด',
        ]);

        $tiers = TransferService::normalizeVehicleTiers($data['vehicle_tiers'], withRange: true);
        if ($tiers === []) {
            abort(response()->json(['success' => false, 'message' => __('ใส่ราคารถอย่างน้อย 1 ขนาด')], 422));
        }

        $lines = fn (?array $rows) => array_values(array_filter(array_map(fn ($l) => trim((string) $l), $rows ?? []), fn ($l) => $l !== ''));

        $fields = [
            'title' => trim($data['title']),
            'description' => $data['description'] ?? null,
            'area' => $data['area'] ?? null,
            'base_lat' => $data['base_lat'] ?? null,
            'base_lng' => $data['base_lng'] ?? null,
            'service_zone' => PickupZone::normalize($data['service_zone'] ?? null),
            'hours_per_day' => (int) $data['hours_per_day'],
            'vehicle_tiers' => $tiers,
            'overtime_per_hour' => $data['overtime_per_hour'] ?? null,
            'includes' => $lines($data['includes'] ?? null),
            'excludes' => $lines($data['excludes'] ?? null),
            'min_days' => (int) $data['min_days'],
            'max_days' => (int) $data['max_days'],
            'min_days_ahead' => (int) $data['min_days_ahead'],
            'cover_image' => $data['cover_image'] ?? null,
            'vehicle_photos' => $lines($data['vehicle_photos'] ?? null),
            'driver_ids' => array_values(array_unique(array_map('intval', $data['driver_ids'] ?? []))),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];

        // ค่าค้างคืนคนขับ — ส่งมา (ว่าง = ไม่คิด) ถึงจะแก้ ไม่ส่งเลย = แพ็กเกจใหม่ได้ 500 ตามค่าตั้งต้น / แพ็กเกจเดิมคงค่าเดิม
        if ($request->exists('driver_overnight_fee')) {
            $fields['driver_overnight_fee'] = $data['driver_overnight_fee'] ?? null;
        }

        return $fields;
    }
}
