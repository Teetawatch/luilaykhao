<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingPassengerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'name' => $this->name,
            // ชื่อ/นามสกุลแยกช่อง — ใบเก่าที่กรอกช่องเดียวแยกจากช่องว่างแรกให้
            'first_name' => $this->nameParts()[0],
            'last_name' => $this->nameParts()[1],
            'nickname' => $this->nickname,
            'id_card' => $this->id_card,
            // เอกสารเดินทาง — ว่างทั้งชุดสำหรับทริปในประเทศ
            'name_en' => $this->name_en,
            'first_name_en' => $this->name_en ? $this->nameEnParts()[0] : null,
            'last_name_en' => $this->name_en ? $this->nameEnParts()[1] : null,
            'nationality' => $this->nationality,
            'passport_no' => $this->passport_no,
            'passport_expires_at' => $this->passport_expires_at?->toDateString(),
            // passport | border_pass — มีค่าเฉพาะทริปที่ให้เลือก Border Pass
            'travel_document' => $this->travel_document,
            // ค่าทำ Border Pass ที่คิดกับคนนี้ · ทีมงานยื่นทำแล้ว (= เปลี่ยนเอกสารเองไม่ได้ ค่าทำไม่คืน)
            'border_pass_fee' => $this->border_pass_fee !== null ? (float) $this->border_pass_fee : null,
            'border_pass_submitted' => $this->border_pass_submitted_at !== null,
            // ตัวเลือกของทริปที่คนนี้เลือก (ราคารวมใน total_amount แล้ว)
            'options' => $this->whenLoaded(
                'options',
                fn () => $this->options->map(fn ($option) => $option->present())->all()
            ),
            'phone' => $this->phone,
            'email' => $this->email,
            'blood_group' => $this->blood_group,
            'allergies' => $this->allergies,
            'health_notes' => $this->health_notes,
            'emergency_contact' => $this->emergency_contact,
            'emergency_relation' => $this->emergency_relation,
            'emergency_phone' => $this->emergency_phone,
            'dive_cert_level' => $this->dive_cert_level,
            'cert_number' => $this->cert_number,
            'weight' => $this->weight,
            'halal_food' => $this->halal_food,
            'pickup_point_id' => $this->pickup_point_id,
            // หมุดจุดรับของคนนี้เอง (ชนะจุดรับรายคนและจุด/หมุดของใบจอง) — null = ไม่ได้ปัก
            'custom_pickup' => $this->ownPickupPin(),
            // เช็คอินรายคน + แจ้งไม่ไป (ตัว QR อยู่ที่ check_in_passes ของใบจอง ตามสิทธิ์ผู้ดู)
            'checked_in_at' => $this->checked_in_at?->toISOString(),
            'not_going_at' => $this->not_going_at?->toISOString(),
            'pickup_point' => $this->when($this->relationLoaded('pickupPoint') && $this->pickupPoint, function () {
                return [
                    'id' => $this->pickupPoint->id,
                    'region' => $this->pickupPoint->region,
                    'region_label' => $this->pickupPoint->region_label,
                    'pickup_location' => $this->pickupPoint->pickup_location,
                    'map_url' => $this->pickupPoint->map_url,
                    'image_url' => $this->pickupPoint->image_url,
                    'notes' => $this->pickupPoint->notes,
                    'price' => $this->pickupPoint->price,
                ];
            }),
        ];
    }
}
