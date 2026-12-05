<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StaffApplication;
use App\Rules\ThaiIdCard;
use App\Services\StaffApplicationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * สมัครเป็นสตาฟฟรีแลนซ์ ฝั่งผู้สมัคร — ดูสถานะ ส่ง/แก้ใบสมัคร ถอนใบสมัคร
 */
class StaffApplicationController extends Controller
{
    use ApiResponse;

    /** รับรูปถ่ายจากมือถือ (แอปย่อรูปก่อนส่ง เว็บไม่ได้ย่อ) */
    private const IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:10240'];

    public function __construct(private StaffApplicationService $applications) {}

    public function show(Request $request): JsonResponse
    {
        return $this->success($this->statusPayload($request));
    }

    public function store(Request $request): JsonResponse
    {
        $adultBy = now('Asia/Bangkok')->subYears(StaffApplication::MIN_AGE)->toDateString();

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'nickname' => ['nullable', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{8,30}$/'],
            'line_id' => ['nullable', 'string', 'max:60'],
            'birth_date' => ['required', 'date', 'before_or_equal:'.$adultBy, 'after:1940-01-01'],
            'province' => ['nullable', 'string', 'max:100'],
            'id_card_number' => ['required', 'string', 'max:20', new ThaiIdCard],
            'positions' => ['required', 'array', 'min:1'],
            'positions.*' => ['string', Rule::in(array_keys(StaffApplication::POSITIONS))],
            'skills' => ['nullable', 'array'],
            'skills.*' => ['string', Rule::in(array_keys(StaffApplication::SKILLS))],
            'regions' => ['required', 'array', 'min:1'],
            'regions.*' => ['string', Rule::in(array_keys(StaffApplication::REGIONS))],
            'availability' => ['required', Rule::in(array_keys(StaffApplication::AVAILABILITY))],
            'experience_years' => ['required', 'integer', 'min:0', 'max:50'],
            'experience' => ['required', 'string', 'min:20', 'max:2000'],
            'emergency_contact_name' => ['required', 'string', 'max:150'],
            'emergency_contact_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{8,30}$/'],
            'consent' => ['accepted'],
            'id_card_image' => ['nullable', ...self::IMAGE_RULES],
            'photo' => ['nullable', ...self::IMAGE_RULES],
        ], [
            'phone.regex' => __('เบอร์โทรไม่ถูกต้อง'),
            'emergency_contact_phone.regex' => __('เบอร์โทรไม่ถูกต้อง'),
            'birth_date.before_or_equal' => __('ต้องมีอายุ :age ปีขึ้นไปจึงจะสมัครได้', ['age' => StaffApplication::MIN_AGE]),
            'positions.required' => __('เลือกตำแหน่งที่อยากทำอย่างน้อย 1 อย่าง'),
            'regions.required' => __('เลือกภาคที่สะดวกไปทำงานอย่างน้อย 1 ภาค'),
            'experience.min' => __('เล่าประสบการณ์สั้น ๆ อย่างน้อย 20 ตัวอักษร'),
            'consent.accepted' => __('กรุณายินยอมให้เก็บข้อมูลเพื่อพิจารณาใบสมัคร'),
            'id_card_image.max' => __('ไฟล์ใหญ่เกิน 10MB'),
            'photo.max' => __('ไฟล์ใหญ่เกิน 10MB'),
        ]);

        try {
            $this->applications->submit(
                $request->user(),
                $data,
                $request->file('id_card_image'),
                $request->file('photo'),
                $request->ip(),
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->statusPayload($request),
            __('ส่งใบสมัครแล้ว ทีมงานจะพิจารณาและแจ้งผลภายใน 3–5 วันทำการ'),
            201,
        );
    }

    public function withdraw(Request $request): JsonResponse
    {
        $latest = $this->applications->latestFor($request->user());
        if (! $latest) {
            return $this->error(__('ยังไม่มีใบสมัคร'), 404);
        }

        try {
            $this->applications->withdraw($latest);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->statusPayload($request), __('ถอนใบสมัครแล้ว'));
    }

    private function statusPayload(Request $request): array
    {
        $user = $request->user();
        $latest = $this->applications->latestFor($user);
        $reason = $this->applications->blockReason($user, $latest);

        return [
            'application' => $latest ? $this->applications->applicantPayload($latest) : null,
            // ส่งใบใหม่ได้ หรือแก้ใบที่ทีมงานขอข้อมูลเพิ่ม
            'can_submit' => $reason === null || $latest?->status === StaffApplication::STATUS_NEEDS_INFO,
            'block_reason' => $reason,
            'reapply_at' => $this->applications->reapplyAt($latest)?->toISOString(),
            'is_staff' => $reason === 'already_staff',
            'options' => $this->applications->options(),
            // เติมฟอร์มจากบัญชีให้ก่อน — ผู้สมัครแก้ได้
            'prefill' => [
                'full_name' => $user->name,
                'phone' => $user->phone,
                'birth_date' => $user->birth_date?->toDateString(),
                'nickname' => $user->nickname,
                'emergency_contact_name' => $user->emergency_contact,
                'emergency_contact_phone' => $user->emergency_phone,
            ],
        ];
    }
}
