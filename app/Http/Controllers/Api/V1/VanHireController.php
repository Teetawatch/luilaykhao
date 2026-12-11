<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\VanHire;
use App\Models\VanHirePackage;
use App\Services\Beam\BeamException;
use App\Services\BeamPaymentService;
use App\Services\PaymentNotAvailableException;
use App\Services\VanHireService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * เหมารถตู้พร้อมคนขับรายวัน — ฝั่งลูกค้า (เว็บ แอป)
 */
class VanHireController extends Controller
{
    use ApiResponse;

    public function __construct(private VanHireService $hires) {}

    /** แพ็กเกจที่เปิดขาย — ดูได้โดยไม่ต้องล็อกอิน */
    public function packages(): JsonResponse
    {
        return $this->success($this->hires->activePackages()
            ->map(fn (VanHirePackage $p) => $this->hires->presentPackage($p))->values());
    }

    public function package(int $id): JsonResponse
    {
        $package = VanHirePackage::active()->find($id);
        if (! $package) {
            return $this->error('ไม่พบแพ็กเกจนี้', 404);
        }

        return $this->success($this->hires->presentPackage($package));
    }

    public function index(Request $request): JsonResponse
    {
        $hires = VanHire::with('package')->where('user_id', $request->user()->id)
            ->latest('id')->limit(50)->get()
            ->map(fn (VanHire $h) => $this->hires->present($h));

        return $this->success($hires);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'van_hire_package_id' => ['required', 'integer'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'days' => ['required', 'integer', 'min:1', 'max:30'],
            'start_time' => ['required', 'string', 'max:5'],
            'pickup_name' => ['required', 'string', 'max:255'],
            'pickup_address' => ['nullable', 'string', 'max:255'],
            'pickup_lat' => ['required', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['required', 'numeric', 'between:-180,180'],
            'itinerary' => ['nullable', 'string', 'max:2000'],
            'passengers' => ['required', 'integer', 'min:1', 'max:60'],
            'luggage' => ['nullable', 'integer', 'min:0', 'max:60'],
            'vehicle_key' => ['required', 'string', 'max:40'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:1000'],
            'driver_overnight' => ['nullable', 'boolean'],
        ], [
            'pickup_name.required' => 'เลือกจุดรับก่อน',
            'pickup_lat.required' => 'ปักหมุดจุดรับก่อน',
            'contact_phone.required' => 'กรอกเบอร์ที่ทีมงานและคนขับโทรหาได้',
        ]);

        try {
            $hire = $this->hires->request($request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->hires->present($hire->load('package')), 'ส่งคำขอเหมารถแล้ว ทีมงานจะยืนยันรถว่างและราคาให้เร็วที่สุด', 201);
    }

    public function show(Request $request, string $ref): JsonResponse
    {
        $hire = $this->own($request, $ref);

        return $this->success([
            ...$this->hires->present($hire),
            'payment' => $hire->canPay() ? $this->hires->paymentInfo($hire) : null,
            'cancellation' => $hire->canCancel() ? $this->hires->cancellationPreview($hire) : null,
        ]);
    }

    public function uploadSlip(Request $request, string $ref): JsonResponse
    {
        $request->validate([
            'slip_image' => ['required', 'image', 'max:10240'],
        ], ['slip_image.required' => 'กรุณาแนบสลิปการโอน']);

        $hire = $this->own($request, $ref);

        try {
            $hire = $this->hires->submitSlip($hire, $request->file('slip_image'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->hires->present($hire), 'ได้รับสลิปแล้ว ทีมงานกำลังตรวจสอบ');
    }

    public function beamCharge(Request $request, string $ref, BeamPaymentService $beam): JsonResponse
    {
        $validated = $request->validate([
            'payment_method_type' => ['nullable', 'string', 'max:40'],
            'device_type' => ['nullable', 'in:IOS,ANDROID,ios,android'],
            'back_url' => ['nullable', 'string', 'max:500'],
        ]);

        if (! $beam->enabled()) {
            return $this->error('ระบบชำระเงินอัตโนมัติยังไม่เปิดใช้งาน กรุณาโอนและแนบสลิปตามปกติ', 503);
        }

        $hire = $this->own($request, $ref);

        try {
            $payment = $beam->startVanHireCharge($hire, $validated['payment_method_type'] ?? 'QR_PROMPT_PAY', [
                'device_type' => $validated['device_type'] ?? null,
                'user_id' => $request->user()->id,
                'back_url' => $validated['back_url'] ?? null,
            ]);
        } catch (PaymentNotAvailableException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (BeamException $e) {
            Log::error('Beam van hire charge could not be created', ['ref' => $hire->ref, 'error' => $e->getMessage()]);

            return $this->error('ระบบชำระเงินขัดข้องชั่วคราว กรุณาโอนและแนบสลิปแทน', 502);
        }

        return $this->success($payment->toClientArray(), 'สร้างรายการชำระเงินสำเร็จ', 201);
    }

    public function cancel(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $hire = $this->own($request, $ref);

        try {
            $hire = $this->hires->cancelByCustomer($hire, $data['reason'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->hires->present($hire), 'ยกเลิกการเหมารถแล้ว');
    }

    private function own(Request $request, string $ref): VanHire
    {
        $hire = VanHire::with('package')->where('ref', $ref)->where('user_id', $request->user()->id)->first();
        if (! $hire) {
            abort(response()->json(['success' => false, 'message' => __('ไม่พบใบเหมารถนี้')], 404));
        }

        return $hire;
    }
}
