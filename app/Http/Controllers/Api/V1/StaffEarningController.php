<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StaffEarning;
use App\Models\StaffPayout;
use App\Services\StaffPayService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "รายได้ของฉัน" ฝั่งสตาฟ — รายได้แต่ละรอบ ยอดรอจ่าย ประวัติการโอน + ลิงก์ 50 ทวิ
 * และบัญชีรับเงิน (เก็บเข้ารหัส สตาฟเห็นแบบปิดบางส่วน)
 */
class StaffEarningController extends Controller
{
    use ApiResponse;

    public function __construct(private StaffPayService $pay) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->allowed($request)) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        return $this->success($this->pay->statement($request->user()));
    }

    public function updateAccount(Request $request): JsonResponse
    {
        if (! $this->allowed($request)) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }
        $data = $request->validate([
            'bank' => ['nullable', 'string', 'max:60'],
            'number' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'promptpay' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:300'],
        ], ['name.required' => 'กรอกชื่อบัญชี']);

        try {
            $user = $this->pay->updateAccount($request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(['account' => $this->pay->maskedAccount($user)], 'บันทึกบัญชีรับเงินแล้ว');
    }

    /** ลิงก์ 50 ทวิ แบบมีอายุ — เปิดในเบราว์เซอร์แล้วพิมพ์/บันทึกเป็น PDF */
    public function certificate(Request $request, int $payout): JsonResponse
    {
        $model = StaffPayout::where('user_id', $request->user()->id)->findOrFail($payout);
        $url = $this->pay->certificateUrl($model);
        if (! $url) {
            return $this->error('การโอนครั้งนี้ไม่ได้หัก ณ ที่จ่าย จึงไม่มีหนังสือรับรอง', 422);
        }

        return $this->success(['url' => $url]);
    }

    private function allowed(Request $request): bool
    {
        $user = $request->user();

        return $user->hasRole('staff') || StaffEarning::where('user_id', $user->id)->exists();
    }
}
