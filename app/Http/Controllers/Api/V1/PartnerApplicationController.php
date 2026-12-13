<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PartnerApplication;
use App\Services\PartnerApplicationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * สมัครพาร์ทเนอร์ช่วยขายเอง (เว็บ /partner และแอป หน้าพาร์ทเนอร์)
 */
class PartnerApplicationController extends Controller
{
    use ApiResponse;

    public function __construct(private PartnerApplicationService $applications) {}

    /**
     * หน้าชวนสมัคร — อ่านได้โดยไม่ต้องล็อกอิน (ลิงก์ /partner แชร์ไปชวนคนได้)
     * ล็อกอินอยู่ = แนบใบสมัครล่าสุดและบอกว่าสมัครได้ไหม
     */
    public function show(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user();
        $payload = ['options' => $this->applications->options(), 'signed_in' => (bool) $user];

        if (! $user) {
            return $this->success($payload + ['can_apply' => false, 'application' => null]);
        }

        $latest = $this->applications->latestFor($user);
        $reason = $this->applications->blockReason($user, $latest);
        $reapplyAt = $this->applications->reapplyAt($latest);

        return $this->success($payload + [
            'can_apply' => $reason === null || $latest?->status === PartnerApplication::STATUS_NEEDS_INFO,
            'block_reason' => $reason,
            'block_message' => $reason ? PartnerApplicationService::blockMessage($reason, $reapplyAt) : null,
            'reapply_at' => $reapplyAt?->toISOString(),
            'application' => $latest ? $this->applications->applicantPayload($latest) : null,
            'prefill' => ['display_name' => $user->name, 'phone' => $user->phone],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{8,30}$/'],
            'desired_code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\s]*$/'],
            'channels' => ['required', 'array', 'min:1', 'max:'.PartnerApplication::MAX_CHANNELS],
            'channels.*.type' => ['required', Rule::in(array_keys(PartnerApplication::CHANNEL_TYPES))],
            'channels.*.url' => ['nullable', 'string', 'max:300'],
            'channels.*.followers' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'plan' => ['required', 'string', 'min:10', 'max:2000'],
            'experience' => ['nullable', 'string', 'max:2000'],
            'payout_account' => ['nullable', 'array'],
            'payout_account.bank' => ['nullable', 'string', 'max:60'],
            'payout_account.number' => ['nullable', 'string', 'max:30'],
            'payout_account.name' => ['nullable', 'string', 'max:100'],
            'accept_terms' => ['accepted'],
        ], [
            'channels.required' => 'บอกอย่างน้อยหนึ่งช่องทางที่จะเอาลิงก์ไปแชร์',
            'plan.required' => 'เล่าสั้น ๆ ว่าจะขายให้ใคร ขายยังไง',
            'plan.min' => 'เล่าเพิ่มอีกนิดว่าจะขายให้ใคร ขายยังไง',
            'phone.regex' => 'เบอร์โทรไม่ถูกต้อง',
            'desired_code.regex' => 'โค้ดใช้ได้แค่ตัวอักษรอังกฤษและตัวเลข',
            'accept_terms.accepted' => 'กรุณายอมรับกติกาพาร์ทเนอร์',
        ]);

        try {
            $application = $this->applications->submit($request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->applications->applicantPayload($application),
            'ส่งใบสมัครแล้ว ทีมงานจะตอบกลับทางแจ้งเตือนภายใน 2–3 วันทำการ',
            201,
        );
    }

    public function withdraw(Request $request): JsonResponse
    {
        $latest = $this->applications->latestFor($request->user());
        abort_unless($latest, 404);

        try {
            $application = $this->applications->withdraw($latest);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->applications->applicantPayload($application), 'ถอนใบสมัครแล้ว');
    }
}
