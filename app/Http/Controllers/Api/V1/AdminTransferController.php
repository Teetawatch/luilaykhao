<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\TransferBooking;
use App\Models\TransferService;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Services\TransferBookingService;
use App\Support\PickupZone;
use App\Support\TransportCompliance;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หลังบ้านรถรับส่ง — ตั้งบริการ (โรงแรม/สถานที่ และสนามบิน) แล้วจัดรถให้งานที่ลูกค้าจ่ายแล้ว
 */
class AdminTransferController extends Controller
{
    use ApiResponse;

    public function __construct(private TransferBookingService $transfers) {}

    public function services(): JsonResponse
    {
        $services = TransferService::with('trips:id,title')
            ->withCount(['bookings as open_bookings_count' => fn ($q) => $q->whereIn('status', TransferBooking::OPEN_STATUSES)])
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (TransferService $s) => $this->presentService($s));

        return $this->success($services);
    }

    public function storeService(Request $request): JsonResponse
    {
        $data = $this->validateService($request);
        $service = TransferService::create($data['fields']);
        $service->trips()->sync($data['trip_ids']);

        return $this->success($this->presentService($service->load('trips:id,title')), 'เพิ่มบริการรถรับส่งแล้ว', 201);
    }

    public function updateService(Request $request, TransferService $service): JsonResponse
    {
        $data = $this->validateService($request);
        $service->update($data['fields']);
        $service->trips()->sync($data['trip_ids']);

        return $this->success($this->presentService($service->fresh('trips:id,title')), 'บันทึกบริการรถรับส่งแล้ว');
    }

    /** มีงานแล้วลบไม่ได้ (ประวัติการเงิน) — ปิดการขายแทน */
    public function destroyService(TransferService $service): JsonResponse
    {
        if ($service->bookings()->exists()) {
            $service->update(['is_active' => false]);

            return $this->success(['id' => $service->id, 'is_active' => false], 'บริการนี้มีงานแล้ว จึงปิดการขายแทนการลบ');
        }

        $service->trips()->detach();
        $service->delete();

        return $this->success(['id' => $service->id, 'deleted' => true], 'ลบบริการรถรับส่งแล้ว');
    }

    /** ตัวเลือกในฟอร์ม: ทริป รถ คนขับ — รถ/คนขับที่ใบอนุญาตไม่ครบติดเหตุผลมาด้วย */
    public function options(Request $request): JsonResponse
    {
        $day = $request->query('date') ?: now('Asia/Bangkok')->toDateString();

        return $this->success([
            'trips' => Trip::query()->orderBy('title')->get(['id', 'title'])
                ->map(fn (Trip $t) => ['id' => $t->id, 'title' => $t->title])->all(),
            'vehicles' => Vehicle::with('driver')->orderBy('name')->get()
                ->map(fn (Vehicle $v) => [
                    'id' => $v->id,
                    'name' => $v->name,
                    'license_plate' => $v->license_plate,
                    'type' => $v->type,
                    'capacity' => $v->capacity,
                    'driver_id' => $v->driver_id,
                    'problem' => TransportCompliance::vehicleProblem($v, $day),
                ])->all(),
            'drivers' => Driver::orderBy('name')->get()
                ->map(fn (Driver $d) => [
                    'id' => $d->id,
                    'name' => $d->name,
                    'phone' => $d->phone,
                    'photo' => $d->photo,
                    'is_active' => (bool) $d->is_active,
                    'problem' => TransportCompliance::driverProblem($d, $day),
                ])->all(),
        ]);
    }

    public function bookings(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $from = $request->query('from');
        $to = $request->query('to');
        $q = trim((string) $request->query('q', ''));

        $query = TransferBooking::with(['service', 'booking.user', 'booking.schedule.trip'])
            ->when($status === 'unassigned', fn ($q) => $q->where('status', TransferBooking::STATUS_CONFIRMED)->whereNull('assigned_at'))
            ->when($status && $status !== 'unassigned' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($from, fn ($q) => $q->whereDate('service_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('service_date', '<=', $to))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('ref', 'like', "%{$q}%")
                        ->orWhere('contact_name', 'like', "%{$q}%")
                        ->orWhere('contact_phone', 'like', "%{$q}%")
                        ->orWhere('flight_number', 'like', "%{$q}%")
                        ->orWhereHas('booking', fn ($b) => $b->where('booking_ref', 'like', "%{$q}%"));
                });
            })
            ->orderBy('service_date')->orderBy('pickup_time')
            ->limit(300)
            ->get();

        return $this->success([
            'items' => $query->map(fn (TransferBooking $o) => $this->transfers->presentAdmin($o))->all(),
            'summary' => $this->summaryCounts(),
        ]);
    }

    /** ป้ายเมนู: งานที่จ่ายแล้วแต่ยังไม่ได้จัดรถ (ยังไม่ถึงวัน) */
    public function summary(): JsonResponse
    {
        return $this->success($this->summaryCounts());
    }

    public function assign(Request $request, TransferBooking $transfer): JsonResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['nullable', 'integer'],
            'driver_id' => ['nullable', 'integer'],
            'provider_name' => ['nullable', 'string', 'max:160'],
            'provider_license_no' => ['nullable', 'string', 'max:80'],
            'vehicle_plate' => ['nullable', 'string', 'max:40'],
            'vehicle_desc' => ['nullable', 'string', 'max:120'],
            'driver_name' => ['nullable', 'string', 'max:120'],
            'driver_phone' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $transfer = $this->transfers->assign($transfer, $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->transfers->presentAdmin($transfer->load(['service', 'booking.user', 'booking.schedule.trip'])), 'จัดรถและแจ้งลูกค้าแล้ว');
    }

    public function update(Request $request, TransferBooking $transfer): JsonResponse
    {
        $data = $request->validate([
            'cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $transfer->update($data);

        return $this->success($this->transfers->presentAdmin($transfer->load(['service', 'booking.user', 'booking.schedule.trip'])), 'บันทึกแล้ว');
    }

    public function complete(TransferBooking $transfer): JsonResponse
    {
        try {
            $transfer = $this->transfers->complete($transfer);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->transfers->presentAdmin($transfer->load(['service', 'booking.user', 'booking.schedule.trip'])), 'ปิดงานแล้ว');
    }

    public function cancel(Request $request, TransferBooking $transfer): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'remove_charge' => ['boolean'],
        ], ['reason.required' => 'ระบุเหตุผลที่ยกเลิก (ลูกค้าจะเห็น)']);

        try {
            $transfer = $this->transfers->adminCancel($transfer, $data['reason'], (bool) ($data['remove_charge'] ?? false));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->transfers->presentAdmin($transfer->load(['service', 'booking.user', 'booking.schedule.trip'])), 'ยกเลิกแล้ว');
    }

    /** @return array<string, int> */
    private function summaryCounts(): array
    {
        $today = now('Asia/Bangkok')->toDateString();

        return [
            'unassigned' => TransferBooking::where('status', TransferBooking::STATUS_CONFIRMED)
                ->whereNull('assigned_at')->whereDate('service_date', '>=', $today)->count(),
            'awaiting_payment' => TransferBooking::where('status', TransferBooking::STATUS_AWAITING)->count(),
            'upcoming' => TransferBooking::where('status', TransferBooking::STATUS_CONFIRMED)
                ->whereDate('service_date', '>=', $today)->count(),
        ];
    }

    /** @return array{fields: array<string, mixed>, trip_ids: list<int>} */
    private function validateService(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(TransferService::KINDS)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'area' => ['nullable', 'string', 'max:120'],
            'destination_name' => ['required', 'string', 'max:255'],
            'destination_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'destination_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'airport_code' => ['nullable', 'string', 'max:8'],
            'meeting_instructions' => ['nullable', 'string', 'max:2000'],
            'directions' => ['nullable', 'array'],
            'directions.*' => [Rule::in(TransferService::DIRECTIONS)],
            'pickup_zone' => ['nullable', 'array'],
            'vehicle_tiers' => ['required', 'array', 'min:1', 'max:10'],
            'vehicle_tiers.*.key' => ['nullable', 'string', 'max:40'],
            'vehicle_tiers.*.label' => ['required', 'string', 'max:120'],
            'vehicle_tiers.*.max_passengers' => ['required', 'integer', 'min:1', 'max:60'],
            'vehicle_tiers.*.max_luggage' => ['nullable', 'integer', 'min:0', 'max:60'],
            'vehicle_tiers.*.price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'free_wait_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'min_hours_ahead' => ['nullable', 'integer', 'min:0', 'max:720'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'trip_ids' => ['nullable', 'array'],
            'trip_ids.*' => ['integer', 'exists:trips,id'],
        ], [
            'vehicle_tiers.required' => 'ใส่ราคารถอย่างน้อย 1 ขนาด',
            'destination_name.required' => 'กรอกชื่อปลายทาง (สถานที่ จุดนัด หรือสนามบิน)',
        ]);

        $tiers = TransferService::normalizeVehicleTiers($data['vehicle_tiers']);
        if ($tiers === []) {
            abort(response()->json(['success' => false, 'message' => 'ใส่ราคารถอย่างน้อย 1 ขนาด'], 422));
        }

        $isAirport = $data['kind'] === TransferService::KIND_AIRPORT;

        return [
            'fields' => [
                'kind' => $data['kind'],
                'title' => trim($data['title']),
                'description' => $data['description'] ?? null,
                'area' => $data['area'] ?? null,
                'destination_name' => trim($data['destination_name']),
                'destination_lat' => $data['destination_lat'] ?? null,
                'destination_lng' => $data['destination_lng'] ?? null,
                'airport_code' => $isAirport && filled($data['airport_code'] ?? null) ? strtoupper(trim($data['airport_code'])) : null,
                'meeting_instructions' => $data['meeting_instructions'] ?? null,
                'directions' => array_values(array_unique($data['directions'] ?? TransferService::DIRECTIONS)),
                'pickup_zone' => PickupZone::normalize($data['pickup_zone'] ?? null),
                'vehicle_tiers' => $tiers,
                'free_wait_minutes' => (int) ($data['free_wait_minutes'] ?? ($isAirport ? 60 : 15)),
                'min_hours_ahead' => (int) ($data['min_hours_ahead'] ?? 24),
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ],
            'trip_ids' => array_values(array_unique(array_map('intval', $data['trip_ids'] ?? []))),
        ];
    }

    /** @return array<string, mixed> */
    private function presentService(TransferService $service): array
    {
        return [
            'id' => $service->id,
            'kind' => $service->kind,
            'title' => $service->title,
            'description' => $service->description,
            'area' => $service->area,
            'destination_name' => $service->destination_name,
            'destination_lat' => $service->destination_lat,
            'destination_lng' => $service->destination_lng,
            'airport_code' => $service->airport_code,
            'meeting_instructions' => $service->meeting_instructions,
            'directions' => $service->allowedDirections(),
            'pickup_zone' => $service->pickup_zone,
            'vehicle_tiers' => $service->vehicleTiers(),
            'free_wait_minutes' => $service->free_wait_minutes,
            'min_hours_ahead' => $service->min_hours_ahead,
            'duration_minutes' => $service->duration_minutes,
            'is_active' => $service->is_active,
            'sort_order' => $service->sort_order,
            'trip_ids' => $service->trips->pluck('id')->all(),
            'trips' => $service->trips->map(fn (Trip $t) => ['id' => $t->id, 'title' => $t->title])->all(),
            'open_bookings_count' => (int) ($service->open_bookings_count ?? 0),
        ];
    }
}
