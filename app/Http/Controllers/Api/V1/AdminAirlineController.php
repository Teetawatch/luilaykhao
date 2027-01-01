<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AirlineLogoService;
use App\Support\OnlineCheckIn;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** โลโก้และเวลาเช็กอินออนไลน์ของสายการบิน (หน้าเตรียมบิน) */
class AdminAirlineController extends Controller
{
    use ApiResponse;

    public function __construct(private AirlineLogoService $airlines) {}

    public function index(): JsonResponse
    {
        return $this->success($this->airlines->list());
    }

    public function save(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'logo' => ['nullable', 'required_without:name', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'name' => ['nullable', 'string', 'max:100'],
        ], ['logo.mimes' => 'ใช้ไฟล์ PNG, JPG หรือ WebP']);

        try {
            $this->airlines->save($code, $request->file('logo'), $data['name'] ?? null, $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->airlines->list(), 'บันทึกแล้ว');
    }

    public function saveCheckIn(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['present', 'nullable', Rule::in([OnlineCheckIn::ONLINE, OnlineCheckIn::COUNTER])],
            'url' => ['nullable', 'required_if:mode,online', 'url:https', 'max:500'],
            'opens_hours' => ['nullable', 'required_if:mode,online', 'integer', 'min:1', 'max:720'],
            'closes_minutes' => ['nullable', 'required_if:mode,online', 'integer', 'min:0', 'max:1440'],
        ], [
            'url.required_if' => 'ใส่ลิงก์หน้าเช็กอินของสายการบิน',
            'opens_hours.required_if' => 'ใส่ว่าเปิดก่อนเครื่องออกกี่ชั่วโมง',
            'closes_minutes.required_if' => 'ใส่ว่าปิดก่อนเครื่องออกกี่นาที',
        ]);

        try {
            $this->airlines->saveCheckIn($code, $data, $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->airlines->list(), 'บันทึกเวลาเช็กอินแล้ว');
    }

    public function destroy(string $code): JsonResponse
    {
        $this->airlines->remove($code);

        return $this->success($this->airlines->list(), 'เอาโลโก้ออกแล้ว');
    }
}
