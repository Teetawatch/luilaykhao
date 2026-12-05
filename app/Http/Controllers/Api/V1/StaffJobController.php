<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StaffJobOpening;
use App\Models\StaffJobRequest;
use App\Models\StaffStrike;
use App\Models\TripSchedule;
use App\Services\StaffDropoutService;
use App\Services\StaffJobBoardService;
use App\Services\StaffTrustService;
use App\Support\SiteSettings;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * กระดานงานฝั่งสตาฟ — ดูงานที่เปิดรับ ขอรับงาน/กดรับทันที (ขาประจำ) ถอนคำขอ
 * สถานะขาประจำ + ใบเตือน และถอนตัวจากงานที่ได้แล้ว (ทุกงาน ไม่ว่ามาจากกระดานหรือแอดมินใส่ให้)
 * ก่อนได้รับยืนยันเห็นแค่ทริป/วัน/ตำแหน่ง/ค่าตอบแทน ไม่มีข้อมูลลูกค้า
 */
class StaffJobController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StaffJobBoardService $board,
        private StaffTrustService $trust,
        private StaffDropoutService $dropouts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $jobs = $this->board->board($request->user());

        return $this->success($jobs, meta: [
            'pending_count' => collect($jobs)->where('my_request.status', StaffJobRequest::STATUS_PENDING)->count(),
            'standing' => $this->trust->status($request->user()),
        ]);
    }

    public function request(Request $request, int $opening): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        try {
            $this->board->request($request->user(), StaffJobOpening::findOrFail($opening), $data['note'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->jobFor($request, $opening), 'ส่งคำขอแล้ว รอทีมงานยืนยัน', 201);
    }

    public function claim(Request $request, int $opening): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        try {
            $this->board->claim($request->user(), StaffJobOpening::findOrFail($opening));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->jobFor($request, $opening), 'รับงานแล้ว — ชื่อคุณอยู่ในทีมของรอบนี้แล้ว', 201);
    }

    /** สถานะขาประจำ + ใบเตือน + กติกา — หัวกระดานงานบนเว็บ/แอป */
    public function standing(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }

        $strikes = StaffStrike::with('schedule.trip')
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->subYear())
            ->latest('id')
            ->get();

        return $this->success([
            'standing' => $this->trust->status($user),
            'strikes' => $strikes->map(fn (StaffStrike $s) => $this->trust->strikePayload($s))->all(),
            'rules' => [
                'drop_cutoff_days' => StaffDropoutService::cutoffDays(),
                'strike_days' => SiteSettings::int('staff_strike_days'),
                'suspend_points' => SiteSettings::int('staff_suspend_points'),
                'suspend_days' => SiteSettings::int('staff_suspend_days'),
                'late_drop_points' => StaffStrike::POINTS[StaffStrike::REASON_LATE_DROP],
                'no_show_points' => StaffStrike::POINTS[StaffStrike::REASON_NO_SHOW],
            ],
        ]);
    }

    /** ถอนตัว — ก่อนเส้นตายออกทันที หลังเส้นตายเป็นคำขอให้ทีมงานตัดสิน (ต้องมีเหตุผล) */
    public function drop(Request $request, int $schedule): JsonResponse
    {
        if (! $request->user()->hasRole('staff')) {
            return $this->error('สิทธิ์ไม่เพียงพอสำหรับเมนูสตาฟ', 403);
        }
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        try {
            $result = $this->dropouts->drop($request->user(), TripSchedule::with('trip')->findOrFail($schedule), $data['reason'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($result, $result['dropped']
            ? 'ถอนตัวแล้ว — ทีมงานได้รับแจ้งและเปิดรับคนแทนแล้ว'
            : 'แจ้งทีมงานแล้ว รอทีมงานติดต่อกลับ');
    }

    public function cancelDrop(Request $request, int $schedule): JsonResponse
    {
        try {
            $this->dropouts->cancelRequest($request->user(), TripSchedule::with('trip')->findOrFail($schedule));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'ยกเลิกคำขอแล้ว — ไปตามเดิม');
    }

    public function withdraw(Request $request, int $jobRequest): JsonResponse
    {
        $row = StaffJobRequest::where('user_id', $request->user()->id)->findOrFail($jobRequest);

        try {
            $this->board->withdraw($row);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->jobFor($request, $row->opening_id), 'ถอนคำขอแล้ว');
    }

    private function jobFor(Request $request, int $openingId): ?array
    {
        return collect($this->board->board($request->user()))->firstWhere('id', $openingId);
    }
}
