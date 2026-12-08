<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChatCall;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\ChatCallService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * โทรในแอป (เสียง) ลูกทริป ↔ ทีมงานของรอบ — กติกาทั้งหมดอยู่ใน ChatCallService
 * สายอ้างด้วย uuid (ไม่ใช่ id เรียงเลข) เพราะเป็นค่าที่ไปอยู่ใน push และ CallKit
 */
class ChatCallController extends Controller
{
    use ApiResponse;

    public function __construct(private ChatCallService $calls) {}

    /**
     * เริ่มโทร — user_id = คนที่จะโทรหา (ลูกทริป: ทีมงานคนหนึ่ง / ทีมงาน: ลูกทริป)
     * หรือ team = true (ลูกทริปเท่านั้น): ดังทีมงานทุกคน ใครว่างรับก่อน
     */
    public function store(Request $request, int $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required_without:team', 'nullable', 'integer'],
            'team' => ['sometimes', 'boolean'],
        ]);

        $schedule = TripSchedule::with('trip:id,title')->findOrFail($scheduleId);

        if ($request->boolean('team')) {
            if ($reason = $this->calls->denyTeamReason($request->user(), $schedule)) {
                return $this->error($reason, 422);
            }
            $call = $this->calls->startTeam($request->user(), $schedule);

            return $this->success($this->payload($call, $request->user(), withCredentials: true), 'กำลังโทร', 201);
        }

        $callee = User::find($validated['user_id']);
        if (! $callee) {
            return $this->error('ไม่พบผู้รับสาย', 404);
        }

        if ($reason = $this->calls->denyReason($request->user(), $schedule, $callee)) {
            return $this->error($reason, 422);
        }

        $call = $this->calls->start($request->user(), $schedule, $callee);

        return $this->success($this->payload($call, $request->user(), withCredentials: true), 'กำลังโทร', 201);
    }

    /** สายที่ยังเปิดอยู่ของฉัน (ดัง/กำลังคุย) — แอปเรียกตอนเปิดขึ้นมาเพื่อกลับเข้าสายเดิม */
    public function active(Request $request): JsonResponse
    {
        $call = $this->calls->openCallOf($request->user());

        return $this->success($call ? $this->payload($call, $request->user(), withCredentials: $call->status === ChatCall::ACTIVE) : null);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $call = $this->find($request, $uuid);
        $this->calls->expireStale();

        return $this->success($this->payload($call->refresh(), $request->user()));
    }

    public function accept(Request $request, string $uuid): JsonResponse
    {
        $call = $this->find($request, $uuid);

        try {
            $call = $this->calls->accept($request->user(), $call);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return $this->success($this->payload($call, $request->user(), withCredentials: true));
    }

    public function hangup(Request $request, string $uuid): JsonResponse
    {
        $call = $this->calls->hangup($request->user(), $this->find($request, $uuid));

        return $this->success($this->payload($call, $request->user()));
    }

    public function heartbeat(Request $request, string $uuid): JsonResponse
    {
        $call = $this->calls->heartbeat($request->user(), $this->find($request, $uuid));

        return $this->success($this->payload($call, $request->user()));
    }

    /** แอดมิน: นาที/ค่าใช้จ่าย/สายที่ไม่ได้รับ เดือนนี้ — การ์ดบน /admin/support */
    public function adminUsage(): JsonResponse
    {
        return $this->success($this->calls->usageSummary());
    }

    private function find(Request $request, string $uuid): ChatCall
    {
        $call = ChatCall::where('uuid', $uuid)->firstOrFail();
        abort_unless($call->involves($request->user()), 404);

        return $call;
    }

    /** @return array<string, mixed> */
    private function payload(ChatCall $call, User $viewer, bool $withCredentials = false): array
    {
        return [
            'call' => $this->calls->present($call, $viewer),
            'agora' => $withCredentials && $call->isOpen() ? $this->calls->credentials($call, $viewer) : null,
        ];
    }
}
