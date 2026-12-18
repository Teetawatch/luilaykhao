<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchedulePickupPointResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'schedule_id' => $this->schedule_id,
            'region' => $this->region,
            'region_label' => $this->resource->tr('region_label'),
            'pickup_location' => $this->resource->tr('pickup_location'),
            // ราคาที่ต้องจ่ายจริง (หักแคมเปญวันพิเศษแล้ว) กับราคาก่อนลดไว้ขีดฆ่า
            'price' => $this->effective_price,
            'original_price' => (float) $this->price,
            'map_url' => $this->map_url,
            'image_url' => $this->image_url,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'notes' => $this->resource->tr('notes'),
            'pickup_time' => $this->pickup_time,
            'sort_order' => $this->sort_order,
            // คู่มือ "รอตรงไหน" — ช่องดิบให้ฟอร์มแอดมิน + ฉบับลูกค้าใน meeting_guide
            'meeting_spot' => $this->resource->tr('meeting_spot'),
            'meeting_map_url' => $this->meeting_map_url,
            'meeting_latitude' => $this->meeting_latitude,
            'meeting_longitude' => $this->meeting_longitude,
            'meeting_steps' => $this->resource->tr('meeting_steps') ?: [],
            'meeting_guide' => $this->resource->meetingGuide(),
            // BTS/MRT ใกล้จุดนี้ — ลงสถานีไหน ทางออกไหน (หน้าเลือกจุดขึ้นรถโชว์ได้ทันที)
            'transit' => $this->resource->transitForCustomer(),
            // รถถึงจุดนี้แล้วหรือยัง + รูปตรงที่จอดที่สตาฟถ่ายไว้ — null ทั้งชุด
            // จนกว่าจะถึงวันเดินทางจริง
            'arrived_at' => $this->arrived_at?->toISOString(),
            'arrival_note' => $this->arrival_note,
            'arrival_photo_url' => $this->arrival_photo_url,
        ];
    }
}
