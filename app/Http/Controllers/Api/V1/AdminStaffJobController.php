<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ScheduleStaffAssignment;
use App\Models\StaffApplication;
use App\Models\StaffJobOpening;
use App\Models\StaffJobRequest;
use App\Models\TripSchedule;
use App\Services\StaffJobBoardService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หลังบ้านกระดานงานสตาฟ — เปิดรับคนต่อรอบ/ตำแหน่ง และยืนยัน/ปฏิเสธคนที่ขอรับงาน
 */
class AdminStaffJobController extends Controller
{
    use ApiResponse;

    public function __construct(private StaffJobBoardService $board) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([...StaffJobOpening::STATUSES, 'all'])],
            'past' => ['nullable', 'boolean'],
        ]);

        $openings = StaffJobOpening::with('schedule.trip')
            ->withCount([
                'requests as confirmed_count' => fn ($q) => $q->where('status', StaffJobRequest::STATUS_CONFIRMED),
                'requests as pending_count' => fn ($q) => $q->where('status', StaffJobRequest::STATUS_PENDING),
            ])
            ->when(($data['status'] ?? 'all') !== 'all', fn ($q) => $q->where('status', $data['status']))
            ->whereHas('schedule', fn ($q) => ($data['past'] ?? false)
                ? $q->whereDate('departure_date', '<', now('Asia/Bangkok')->toDateString())
                : $q->notDeparted())
            ->get()
            ->sortBy(fn (StaffJobOpening $o) => [$o->pending_count > 0 ? 0 : 1, $o->schedule->departure_date?->toDateString(), $o->id])
            ->values();

        return $this->success(
            $openings->map(fn (StaffJobOpening $o) => $this->board->openingPayload($o) + ['pending_count' => (int) $o->pending_count])->all(),
            meta: ['options' => $this->options()],
        );
    }

    /** คำขอที่รอยืนยัน — ป้ายตัวเลขในเมนูแอดมิน */
    public function summary(): JsonResponse
    {
        $requests = StaffJobRequest::where('status', StaffJobRequest::STATUS_PENDING)
            ->whereHas('opening.schedule', fn ($q) => $q->notDeparted())
            ->count();
        // สตาฟแจ้ง "ไปไม่ได้" หลังเส้นตาย — ต้องหาคนแทน ด่วนกว่าคำขอรับงาน
        $drops = ScheduleStaffAssignment::whereNull('released_at')->whereNotNull('drop_requested_at')->count();

        return $this->success([
            'pending' => $requests + $drops,
            'requests' => $requests,
            'drop_requests' => $drops,
        ]);
    }

    /** รอบที่ยังไม่ออกเดินทาง ให้เลือกตอนเปิดรับ */
    public function schedules(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        $schedules = TripSchedule::with('trip:id,title,location,region')
            ->withCount('activeStaff')
            ->notDeparted()
            ->where('status', '!=', 'cancelled')
            ->when($data['q'] ?? null, fn ($q, $term) => $q->whereHas('trip', fn ($t) => $t->where('title', 'like', '%'.$term.'%')))
            ->orderBy('departure_date')
            ->limit(80)
            ->get();

        $openingCounts = StaffJobOpening::whereIn('schedule_id', $schedules->modelKeys())
            ->where('status', '!=', StaffJobOpening::STATUS_CLOSED)
            ->selectRaw('schedule_id, COUNT(*) as total')
            ->groupBy('schedule_id')
            ->pluck('total', 'schedule_id');

        return $this->success($schedules->map(fn (TripSchedule $s) => [
            'id' => $s->id,
            'trip_title' => $s->trip?->title,
            'location' => $s->trip?->location,
            'date_label' => $s->dateRangeLabelThai(),
            'departure_date' => $s->departure_date?->toDateString(),
            'days' => (new StaffJobOpening)->setRelation('schedule', $s)->days(),
            'staff_count' => (int) $s->active_staff_count,
            'open_jobs' => (int) ($openingCounts[$s->id] ?? 0),
        ])->all());
    }

    public function show(int $opening): JsonResponse
    {
        return $this->success($this->detail($opening));
    }

    public function store(Request $request, int $schedule): JsonResponse
    {
        $data = $request->validate($this->rules(required: true));

        try {
            $opening = $this->board->open(TripSchedule::findOrFail($schedule), $request->user(), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->detail($opening->id), 'เปิดรับสตาฟแล้ว — แจ้งสตาฟที่ตำแหน่งและภาคตรงกันแล้ว', 201);
    }

    public function update(Request $request, int $opening): JsonResponse
    {
        $data = $request->validate($this->rules(required: false));

        return $this->act(fn () => $this->board->update(StaffJobOpening::findOrFail($opening), $data), $opening, 'บันทึกแล้ว');
    }

    public function close(Request $request, int $opening): JsonResponse
    {
        return $this->act(fn () => $this->board->close(StaffJobOpening::findOrFail($opening), $request->user()), $opening, 'ปิดรับแล้ว');
    }

    public function reopen(int $opening): JsonResponse
    {
        return $this->act(fn () => $this->board->reopen(StaffJobOpening::findOrFail($opening)), $opening, 'เปิดรับอีกครั้งแล้ว');
    }

    public function confirm(Request $request, int $jobRequest): JsonResponse
    {
        $row = StaffJobRequest::findOrFail($jobRequest);

        return $this->act(
            fn () => $this->board->confirm($row, $request->user()),
            $row->opening_id,
            'ยืนยันแล้ว — เพิ่มเข้าทีมของรอบนี้และแจ้งสตาฟแล้ว',
        );
    }

    public function decline(Request $request, int $jobRequest): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $row = StaffJobRequest::findOrFail($jobRequest);

        return $this->act(fn () => $this->board->decline($row, $request->user(), $data['reason'] ?? null), $row->opening_id, 'แจ้งสตาฟแล้ว');
    }

    private function act(callable $action, int $openingId, string $message): JsonResponse
    {
        try {
            $action();
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->detail($openingId), $message);
    }

    private function detail(int $openingId): array
    {
        $opening = StaffJobOpening::with(['schedule.trip', 'createdBy:id,name'])->findOrFail($openingId);

        $requests = StaffJobRequest::with('user')
            ->where('opening_id', $opening->id)
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'confirmed' THEN 1 ELSE 2 END")
            ->orderBy('updated_at')
            ->get();

        return $this->board->openingPayload($opening) + [
            'pending_count' => $requests->where('status', StaffJobRequest::STATUS_PENDING)->count(),
            'created_by' => $opening->createdBy?->name,
            'created_at' => $opening->created_at?->toISOString(),
            'requests' => $requests->map(fn (StaffJobRequest $r) => $this->board->requestPayload($r, $opening))->all(),
        ];
    }

    private function rules(bool $required): array
    {
        $req = $required ? 'required' : 'sometimes';

        return [
            'position' => [$required ? 'required' : 'prohibited', Rule::in(array_keys(StaffApplication::POSITIONS))],
            'slots' => [$req, 'integer', 'min:1', 'max:'.StaffJobOpening::MAX_SLOTS],
            'pay_type' => [$req, Rule::in(StaffJobOpening::PAY_TYPES)],
            'pay_amount' => [$req, 'numeric', 'min:0', 'max:100000'],
            'required_skills' => ['nullable', 'array'],
            'required_skills.*' => [Rule::in(array_keys(StaffApplication::SKILLS))],
            'note' => ['nullable', 'string', 'max:1000'],
            'closes_at' => ['nullable', 'date', 'after:now'],
            'instant_claim' => ['sometimes', 'boolean'],
        ];
    }

    private function options(): array
    {
        $pairs = fn (array $map) => collect($map)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all();

        return [
            'positions' => $pairs(StaffApplication::POSITIONS),
            'skills' => $pairs(StaffApplication::SKILLS),
            'pay_types' => [
                ['key' => StaffJobOpening::PAY_FLAT, 'label' => 'เหมาทั้งรอบ'],
                ['key' => StaffJobOpening::PAY_PER_DAY, 'label' => 'ต่อวัน × จำนวนวันของทริป'],
            ],
        ];
    }
}
