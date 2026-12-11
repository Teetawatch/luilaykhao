<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    /**
     * เบอร์คนขับ + ข้อมูลทะเบียนคนขับ ส่งเฉพาะผู้ที่มีสิทธิ์ (แอดมิน / เจ้าของการจอง)
     * ค่าเริ่มต้นเปิดไว้ให้หน้าแอดมินที่เรียกตรง ๆ — รอบที่ออกทางหน้าสาธารณะ
     * (หน้าทริป / รายการรอบ) ปิดผ่าน TripScheduleResource เสมอ
     */
    protected bool $withDriverContact = true;

    public function withDriverContact(bool $on = true): static
    {
        $this->withDriverContact = $on;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'capacity' => $this->capacity,
            'seat_layout' => $this->seat_layout,
            'license_plate' => $this->license_plate,
            'color' => $this->color,
            'model' => $this->model,
            // เอกสารรถ — เฉพาะหน้าทีมงาน (หน้าทริปสาธารณะไม่ต้องเห็น)
            'transport_license_no' => $this->when($this->forTeam($request), fn () => $this->transport_license_no),
            'transport_license_expires_at' => $this->when($this->forTeam($request), fn () => $this->transport_license_expires_at?->toDateString()),
            'insurance_expires_at' => $this->when($this->forTeam($request), fn () => $this->insurance_expires_at?->toDateString()),
            'driver_id' => $this->driver_id,
            // ข้อมูลคนขับทั้งใบจากทะเบียน — หน้ายานพาหนะจะได้แสดงครบโดยไม่ต้องยิงซ้ำ
            // และไม่ต้องให้แอดมินกรอกอะไรของ "คน" ซ้ำอีกเลย
            'driver' => $this->when($this->withDriverContact, fn () => $this->whenLoaded('driver', fn () => $this->driver
                ? new DriverResource($this->driver)
                : null)),
            'driver_name' => $this->driver_name,
            // หน้าทริปเปิดให้ใครก็ได้ดู — เบอร์คนขับต้องไม่หลุดไปถึงคนที่ยังไม่ได้จอง
            'driver_phone' => $this->withDriverContact ? $this->driver_phone : null,
            'driver_user_id' => $this->driver_user_id,
            // whenLoaded() คืน null ทันทีที่ relation ถูกโหลดแล้วได้ค่าว่าง ทำให้ค่านี้เคยเป็น
            // null แทน false ในรถที่ยังไม่มีบัญชีคนขับ — เช็คเองเพื่อให้เป็น boolean เสมอ
            'has_driver_pin' => $this->relationLoaded('driverUser') && $this->hasDriverPin(),
            'driver_photo' => $this->driver_photo,
            'interior_video' => $this->interior_video,
            'images' => $this->images ?? [],
            // รูปรถพื้นใสสำหรับการ์ดวันเดินทางบนหน้าจอล็อก
            'cutout_image' => $this->cutout_image,
            'pickup_points' => $this->whenLoaded('pickupPoints', fn () => $this->pickupPoints->map(fn ($p) => [
                'id' => $p->id,
                'region' => $p->region,
                'region_label' => $p->region_label,
                'pickup_location' => $p->pickup_location,
                'map_url' => $p->map_url,
                'image_url' => $p->image_url,
                'latitude' => $p->latitude,
                'longitude' => $p->longitude,
                'notes' => $p->notes,
                'sort_order' => $p->sort_order,
            ])
            ),
            // ตัวนับรวมรอบที่ใช้รถผ่าน "ตัวเลือกยานพาหนะ" ด้วย (รอบเดียววิ่งทั้งบัสและตู้)
            'schedules_count' => $this->when(
                isset($this->schedules_count),
                fn () => $this->schedules_count + ($this->option_schedules_count ?? 0),
            ),
            'upcoming_schedules_count' => $this->when(
                isset($this->upcoming_schedules_count),
                fn () => $this->upcoming_schedules_count + ($this->upcoming_option_schedules_count ?? 0),
            ),
            'last_departure_date' => collect([
                $this->schedules_max_departure_date ?? null,
                $this->option_schedules_max_departure_date ?? null,
            ])->filter()->max(),
            // active (มีรอบที่ยังไม่จบ) | never_used (ยังไม่เคยถูกใช้) | past (ใช้ผ่านมาแล้ว)
            'usage_status' => $this->when(isset($this->schedules_count), fn () => $this->usageStatus()),
            // เคยมีรอบ แต่ไม่เหลือรอบที่ยังไม่จบแล้ว — คงไว้ให้ผู้เรียกเดิม (= usage_status past)
            'is_retired' => $this->when(isset($this->schedules_count), fn () => $this->usageStatus() === 'past'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    private function forTeam(Request $request): bool
    {
        return $this->withDriverContact || (bool) $request->user()?->hasAnyRole(['admin', 'operator']);
    }
}
