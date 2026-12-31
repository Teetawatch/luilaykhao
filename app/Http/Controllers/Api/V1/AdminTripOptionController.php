<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Services\TripOptionService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * กลุ่มตัวเลือกของทริป (ตั๋วเครื่องบิน / เอทีวี …) — ตั้งที่หน้าแก้ไขทริป
 * แล้วปรับราคา/จำนวน/ปิดข้อเฉพาะรอบได้จากหน้ารอบเดินทาง
 */
class AdminTripOptionController extends Controller
{
    use ApiResponse;

    public function __construct(private TripOptionService $options) {}

    public function index(int $id): JsonResponse
    {
        return $this->success($this->options->forEditor(Trip::findOrFail($id)));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $trip = Trip::findOrFail($id);
        $data = $request->validate([
            'groups' => ['present', 'array', 'max:10'],
            'groups.*.id' => ['nullable', 'integer'],
            'groups.*.name' => ['required', 'string', 'max:120'],
            'groups.*.description' => ['nullable', 'string', 'max:500'],
            'groups.*.is_active' => ['nullable', 'boolean'],
            'groups.*.choices' => ['required', 'array', 'min:1', 'max:20'],
            'groups.*.choices.*.id' => ['nullable', 'integer'],
            'groups.*.choices.*.name' => ['required', 'string', 'max:120'],
            'groups.*.choices.*.note' => ['nullable', 'string', 'max:300'],
            'groups.*.choices.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'groups.*.choices.*.capacity' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'groups.*.choices.*.is_active' => ['nullable', 'boolean'],
        ], [
            'groups.*.name.required' => 'กรุณากรอกชื่อกลุ่มตัวเลือก',
            'groups.*.choices.required' => 'กลุ่มตัวเลือกต้องมีอย่างน้อยหนึ่งข้อ',
            'groups.*.choices.min' => 'กลุ่มตัวเลือกต้องมีอย่างน้อยหนึ่งข้อ',
            'groups.*.choices.*.name.required' => 'กรุณากรอกชื่อตัวเลือกให้ครบทุกข้อ',
        ]);

        $this->options->save($trip, $data['groups']);

        return $this->success($this->options->forEditor($trip), 'บันทึกตัวเลือกของทริปแล้ว');
    }

    public function schedule(int $id): JsonResponse
    {
        return $this->success($this->options->forSchedule(TripSchedule::findOrFail($id)));
    }

    public function updateSchedule(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($id);
        $data = $request->validate([
            'choices' => ['present', 'array', 'max:200'],
            'choices.*.choice_id' => ['required', 'integer'],
            'choices.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'choices.*.capacity' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'choices.*.is_available' => ['nullable', 'boolean'],
        ]);

        $this->options->saveSchedule($schedule, $data['choices']);

        return $this->success($this->options->forSchedule($schedule), 'บันทึกตัวเลือกของรอบนี้แล้ว');
    }
}
