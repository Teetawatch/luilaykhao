<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\NotifyTripCrewAssignedJob;
use App\Jobs\SendDriverAssignmentPushJob;
use App\Models\Driver;
use App\Models\ScheduleStaffAssignment;
use App\Models\TripSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\SeatLayoutConflict;
use App\Services\SeatLayoutGuard;
use App\Services\StaffAssignmentService;
use App\Services\VehicleDriverService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * "เตรียมรถและทีม" — รถ คนขับ และสตาฟของรอบ บันทึกในหน้าต่างเดียว
 *
 * เดิมก่อนทริปออกแอดมินต้องไปสร้างรถที่หน้ายานพาหนะ (รถเช่ามาได้ทะเบียน/คนขับใหม่ทุกรอบ)
 * แล้วกลับมาแก้รอบให้ชี้รถคันนั้น แล้วไปอีกหน้าเพื่อจัดสตาฟ — สามหน้า ทุกรอบ
 *
 * ที่นี่ไม่มีกติกาใหม่: รถใหม่สร้างจาก "รถต้นแบบ" (ชนิด ความจุ ผังที่นั่ง รูปการ์ด) แล้ว
 * ใส่แค่ทะเบียน/สี/รุ่น, เปลี่ยนรถผ่าน SeatLayoutGuard เหมือนหน้าแก้รอบ, คนขับผ่าน
 * VehicleDriverService เหมือนหน้ายานพาหนะ, สตาฟผ่าน StaffAssignmentService เหมือนหน้าจัดสตาฟ
 * — แจ้งคนขับ/ลูกค้า/สตาฟตามทางเดิมทั้งหมด
 */
class AdminScheduleCrewController extends Controller
{
    use ApiResponse;

    private const TYPE_LABELS = ['van' => 'รถตู้', 'bus' => 'รถบัส', 'boat' => 'เรือ'];

    public function __construct(
        private SeatLayoutGuard $seatLayoutGuard,
        private VehicleDriverService $vehicleDrivers,
        private StaffAssignmentService $staffAssignments,
    ) {}

    /** GET admin/schedules/{id}/crew */
    public function show(int $id): JsonResponse
    {
        $schedule = TripSchedule::with(['trip:id,title', 'vehicle'])->findOrFail($id);

        return $this->success($this->payload($schedule));
    }

    /** PUT admin/schedules/{id}/crew */
    public function update(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('vehicle')->findOrFail($id);

        $validated = $request->validate([
            // keep = ไม่แตะรถ, existing = เลือกคันที่มีอยู่, new = สร้างจากรถต้นแบบ, none = เอารถออก
            'vehicle_mode' => ['required', Rule::in(['keep', 'existing', 'new', 'none'])],
            'vehicle_id' => ['required_if:vehicle_mode,existing', 'nullable', 'integer', 'exists:vehicles,id'],
            'template_vehicle_id' => ['required_if:vehicle_mode,new', 'nullable', 'integer', 'exists:vehicles,id'],
            'license_plate' => ['required_if:vehicle_mode,new', 'nullable', 'string', 'max:20'],
            'vehicle_name' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:100'],

            // keep = คนขับเดิมของรถ, existing = จากทะเบียนคนขับ, new = เพิ่มเข้าทะเบียน
            'driver_mode' => ['nullable', Rule::in(['keep', 'existing', 'new'])],
            'driver_id' => ['required_if:driver_mode,existing', 'nullable', 'integer', 'exists:drivers,id'],
            'driver_name' => ['required_if:driver_mode,new', 'nullable', 'string', 'max:100'],
            'driver_phone' => ['nullable', 'string', 'max:20'],

            // ไม่ส่ง = ไม่แตะสตาฟ, ส่ง [] = เอาทุกคนออก
            'staff_ids' => ['sometimes', 'array'],
            'staff_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ], [
            'license_plate.required_if' => 'กรอกป้ายทะเบียนของรถคันใหม่',
            'template_vehicle_id.required_if' => 'เลือกรถต้นแบบ (ชนิดรถและผังที่นั่ง) ของรถคันใหม่',
            'vehicle_id.required_if' => 'เลือกรถที่จะใช้กับรอบนี้',
            'driver_id.required_if' => 'เลือกคนขับจากทะเบียน',
            'driver_name.required_if' => 'กรอกชื่อคนขับ',
        ]);

        $vehicleMode = $validated['vehicle_mode'];
        $driverMode = $vehicleMode === 'none' ? 'keep' : ($validated['driver_mode'] ?? 'keep');
        $touchStaff = array_key_exists('staff_ids', $validated);
        $staffIds = collect($validated['staff_ids'] ?? [])->map(fn ($v) => (int) $v)->values();

        // ตรวจทุกอย่างที่ตอบได้ก่อนเขียนอะไรลงไป — ไม่ให้บันทึกครึ่ง ๆ (ได้รถแต่สตาฟติด)
        if ($touchStaff) {
            $missingRole = $this->staffAssignments->missingStaffRole($schedule, $staffIds);
            if ($missingRole->isNotEmpty()) {
                return $this->error(
                    "เพิ่ม {$missingRole->pluck('name')->implode(', ')} ไม่ได้ เพราะบัญชีนี้ยังไม่ได้ตั้งสิทธิ์เป็นสตาฟ — แก้สิทธิ์ที่หน้าผู้ใช้งานก่อน",
                    422,
                );
            }
        }

        if ($vehicleMode === 'new') {
            $clash = $this->vehicleWithPlate($validated['license_plate']);
            if ($clash) {
                return $this->error(
                    "ทะเบียน {$clash->license_plate} มีในระบบแล้ว ({$clash->name}) — เลือกจาก \"ใช้รถที่มีอยู่\" แทน",
                    422,
                );
            }
        }

        $previousVehicleId = $schedule->vehicle_id;
        $notes = [];

        try {
            $driverChangedOnSameVehicle = DB::transaction(function () use ($schedule, $validated, $vehicleMode, $driverMode, &$notes) {
                $driver = match ($driverMode) {
                    'existing' => Driver::findOrFail($validated['driver_id']),
                    'new' => $this->findOrCreateDriver($validated['driver_name'], $validated['driver_phone'] ?? null, $notes),
                    default => null,
                };

                $vehicle = match ($vehicleMode) {
                    'existing' => Vehicle::findOrFail($validated['vehicle_id']),
                    'new' => $this->createFromTemplate($validated, $driver, $notes),
                    'none' => null,
                    default => $schedule->vehicle,
                };

                // คนขับของรถที่มีอยู่แล้ว (รถคันใหม่ใส่คนขับไปตอนสร้างแล้ว)
                $driverChanged = false;
                if ($vehicle && $vehicleMode !== 'new' && $driver && (int) $vehicle->driver_id !== $driver->id) {
                    $this->assignDriver($vehicle, $driver);
                    $driverChanged = true;
                    $notes[] = "คนขับ {$driver->name}";
                }

                $newVehicleId = $vehicle?->id;
                if ($vehicleMode !== 'keep' && $newVehicleId !== $schedule->vehicle_id) {
                    // เปลี่ยนรถ = เปลี่ยนผังของรอบ — ห้ามทำให้ที่นั่งที่ขายแล้วหลุดผัง (ย้อนทั้งหมด
                    // รวมรถ/คนขับที่เพิ่งสร้างข้างบนด้วย เพราะอยู่ใน transaction เดียวกัน)
                    $this->seatLayoutGuard->guard(
                        fn () => [$schedule],
                        fn () => $schedule->update(['vehicle_id' => $newVehicleId]),
                    );
                    $notes[] = $vehicle
                        ? 'รถ '.($vehicle->license_plate ?: $vehicle->name)
                        : 'เอารถออกจากรอบ';
                }

                return $driverChanged;
            });
        } catch (SeatLayoutConflict $e) {
            return $this->error($e->getMessage(), 422);
        }

        // รถคันเดิมแต่เปลี่ยนคนขับ — saved hook ของรอบไม่ยิง (vehicle_id ไม่เปลี่ยน)
        // คนขับคนใหม่ต้องได้งาน และลูกค้าต้องได้เบอร์ใหม่ (ฝั่งลูกค้ากันซ้ำด้วยเนื้อความอยู่แล้ว)
        if ($driverChangedOnSameVehicle && $schedule->vehicle_id && $schedule->vehicle_id === $previousVehicleId) {
            SendDriverAssignmentPushJob::dispatch($schedule->id, (int) $schedule->vehicle_id);
            NotifyTripCrewAssignedJob::dispatch($schedule->id, NotifyTripCrewAssignedJob::KIND_VEHICLE);
        }

        if ($touchStaff) {
            $result = $this->staffAssignments->sync($schedule, $staffIds, $request->user());
            if ($result['added']->isNotEmpty()) {
                $notes[] = "เพิ่มสตาฟ {$result['added']->count()} คน";
            }
            if ($result['removed']->isNotEmpty()) {
                $notes[] = "เอาสตาฟออก {$result['removed']->count()} คน";
            }
        }

        $schedule->unsetRelation('vehicle')->load(['trip:id,title', 'vehicle']);

        return $this->success(
            $this->payload($schedule),
            $notes ? 'บันทึกแล้ว: '.implode(' · ', $notes) : 'ไม่มีอะไรเปลี่ยน',
        );
    }

    private function payload(TripSchedule $schedule): array
    {
        $previous = $this->previousRound($schedule);

        return [
            'schedule' => [
                'id' => $schedule->id,
                'trip_id' => $schedule->trip_id,
                'trip_title' => $schedule->trip?->title,
                'departure_date' => $schedule->departure_date?->toDateString(),
                'return_date' => $schedule->return_date?->toDateString(),
                'transport_type' => $schedule->transport_type,
                'total_seats' => (int) $schedule->total_seats,
                'booked_seats' => (int) $schedule->booked_seats,
                'status' => $schedule->status,
            ],
            'vehicle' => $this->vehicleSummary($schedule->vehicle, $schedule->id),
            'staff' => $this->staffSummaries($schedule->activeStaff()->orderBy('name')->get()),
            'previous' => $previous,
        ];
    }

    /**
     * รอบก่อนหน้าของทริปเดียวกันที่มีทีม — ปุ่ม "ใช้ทีมเดียวกับรอบก่อน"
     *
     * ข้ามรอบวันเดียวกัน (คือรถอีกคันในขบวน ทีมคนละชุด) และนับสตาฟที่ถูกปลดหลังจบทริปแล้วด้วย
     * เพราะรอบที่ผ่านไปแล้วถูกปลดทุกคนตอนตีสาม (ReleaseEndedTripStaffJob)
     */
    private function previousRound(TripSchedule $schedule): ?array
    {
        if (! $schedule->departure_date) {
            return null;
        }

        $previous = TripSchedule::with('vehicle')
            ->where('trip_id', $schedule->trip_id)
            ->where('id', '!=', $schedule->id)
            ->where('status', '!=', 'cancelled')
            ->whereDate('departure_date', '<', $schedule->departure_date->toDateString())
            ->whereHas('staff')
            ->orderByDesc('departure_date')
            ->orderByDesc('id')
            ->first();

        if (! $previous) {
            return null;
        }

        $staffIds = ScheduleStaffAssignment::where('schedule_id', $previous->id)->pluck('user_id');
        $staff = User::whereIn('id', $staffIds)
            ->whereHas('roles', fn ($q) => $q->where('name', 'staff'))
            ->orderBy('name')
            ->get();

        return [
            'id' => $previous->id,
            'departure_date' => $previous->departure_date?->toDateString(),
            'vehicle' => $this->vehicleSummary($previous->vehicle),
            'staff' => $this->staffSummaries($staff),
        ];
    }

    private function vehicleSummary(?Vehicle $vehicle, ?int $exceptScheduleId = null): ?array
    {
        if (! $vehicle) {
            return null;
        }

        return [
            'id' => $vehicle->id,
            'name' => $vehicle->name,
            'type' => $vehicle->type,
            'capacity' => (int) $vehicle->capacity,
            'license_plate' => $vehicle->license_plate,
            'color' => $vehicle->color,
            'model' => $vehicle->model,
            'driver_id' => $vehicle->driver_id,
            'driver_name' => $vehicle->driver_name,
            'driver_phone' => $vehicle->driver_phone,
            // เปลี่ยนคนขับของรถ = เปลี่ยนให้ทุกรอบที่ใช้รถคันนี้ — บอกแอดมินก่อนกด
            'other_upcoming_rounds' => $exceptScheduleId === null ? null : $this->seatLayoutGuard
                ->upcomingSchedulesUsingVehicle($vehicle->id)
                ->where('id', '!=', $exceptScheduleId)
                ->count(),
        ];
    }

    /** @param  Collection<int, User>  $users */
    private function staffSummaries(Collection $users): array
    {
        return $users->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'nickname' => $u->nickname,
            'phone' => $u->phone,
            'avatar_url' => $u->avatar_url,
        ])->values()->all();
    }

    private function createFromTemplate(array $validated, ?Driver $driver, array &$notes): Vehicle
    {
        $template = Vehicle::findOrFail($validated['template_vehicle_id']);
        $plate = trim($validated['license_plate']);
        $label = self::TYPE_LABELS[$template->type] ?? 'รถ';

        // รูปรถ/วิดีโอภายในเป็นของคันต้นแบบ ไม่ใช่คันนี้ — เอามาแค่ "รูปทรง" ที่ใช้วาดการ์ด
        $vehicle = new Vehicle([
            'name' => trim((string) ($validated['vehicle_name'] ?? '')) ?: "{$label} {$plate}",
            'type' => $template->type,
            'capacity' => $template->capacity,
            'seat_layout' => $template->seat_layout,
            'cutout_image' => $template->cutout_image,
            'license_plate' => $plate,
            'color' => $validated['color'] ?? null,
            'model' => ($validated['model'] ?? null) ?: $template->model,
            'driver_id' => $driver?->id,
        ]);
        $this->vehicleDrivers->applyDriverSnapshot($vehicle);
        $vehicle->save();

        $notes[] = "สร้างรถใหม่ {$vehicle->name}";
        if ($driver) {
            $notes[] = "คนขับ {$driver->name}";
        }

        return $vehicle;
    }

    /** ทางเดียวกับ AdminController::updateVehicle เมื่อเปลี่ยนแค่คนขับ (คนขับไม่กระทบผังที่นั่ง) */
    private function assignDriver(Vehicle $vehicle, Driver $driver): void
    {
        $previousPinAccountId = $vehicle->driver_user_id;
        $previousDriverId = $vehicle->driver_id;

        $vehicle->driver_id = $driver->id;
        $this->vehicleDrivers->applyDriverSnapshot($vehicle);
        $this->vehicleDrivers->detachInheritedPinAccount($vehicle, $previousDriverId);
        $vehicle->save();

        if ($previousPinAccountId && $previousPinAccountId !== $vehicle->driver_user_id) {
            $this->vehicleDrivers->releaseOrphanedPin($previousPinAccountId);
        }
        $this->vehicleDrivers->syncDriverProfile($vehicle);
    }

    /** คนขับที่เบอร์ตรงกับในทะเบียนอยู่แล้วใช้คนเดิม — ไม่ให้ทะเบียนมีคนเดียวกันซ้ำหลายแถว */
    private function findOrCreateDriver(string $name, ?string $phone, array &$notes): Driver
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits !== '') {
            $existing = Driver::whereNotNull('phone')->get()
                ->first(fn (Driver $d) => preg_replace('/\D+/', '', (string) $d->phone) === $digits);
            if ($existing) {
                return $existing;
            }
        }

        $driver = Driver::create([
            'name' => trim($name),
            'phone' => $phone ? trim($phone) : null,
            'is_active' => true,
        ]);
        $notes[] = "เพิ่ม {$driver->name} เข้าทะเบียนคนขับ";

        return $driver;
    }

    private function vehicleWithPlate(string $plate): ?Vehicle
    {
        $normalize = fn (?string $p) => mb_strtolower(preg_replace('/[\s\-.]+/u', '', (string) $p));
        $wanted = $normalize($plate);
        if ($wanted === '') {
            return null;
        }

        return Vehicle::whereNotNull('license_plate')->get(['id', 'name', 'license_plate'])
            ->first(fn (Vehicle $v) => $normalize($v->license_plate) === $wanted);
    }
}
