<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AirlineLogoService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** โลโก้สายการบิน (หน้าเตรียมบิน) */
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

    public function destroy(string $code): JsonResponse
    {
        $this->airlines->remove($code);

        return $this->success($this->airlines->list(), 'เอาโลโก้ออกแล้ว');
    }
}
