<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayExperience;
use App\Models\StayMessage;
use App\Models\StayReview;
use App\Models\StayRoomType;
use App\Models\StayThread;
use App\Models\User;
use App\Services\StayAvailabilityService;
use App\Services\StayBookingService;
use App\Services\StayMessageService;
use App\Services\StayPresenter;
use App\Services\StayRoomMapService;
use App\Support\ThaiSlug;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หลังบ้านที่พักชุมชน — ข้อมูลที่พัก ห้อง กิจกรรม ปฏิทิน ใบจอง และการโอนให้เจ้าของ
 */
class AdminStayController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StayBookingService $bookings,
        private StayAvailabilityService $availability,
        private StayMessageService $messages,
        private StayRoomMapService $roomMap,
    ) {}

    // ── ที่พัก ───────────────────────────────────────────────────────

    public function index(): JsonResponse
    {
        $stays = Stay::withCount([
            'roomTypes',
            'bookings',
            'bookings as open_requests_count' => fn ($q) => $q->where('status', StayBooking::STATUS_REQUESTED),
            'bookings as upcoming_count' => fn ($q) => $q->where('status', StayBooking::STATUS_CONFIRMED),
            'bookings as slip_review_count' => fn ($q) => $q->where('status', StayBooking::STATUS_PAYMENT_REVIEW),
            'roomTypes as active_rooms_count' => fn ($q) => $q->where('is_active', true),
        ])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        // ยอดรอโอนของทุกที่พักใน query เดียว — เดิมถามทีละที่พัก
        $pendingPayout = $this->bookings->payableQuery()
            ->selectRaw('stay_id, SUM(host_amount) as total')
            ->groupBy('stay_id')
            ->pluck('total', 'stay_id');

        return $this->success([
            'stays' => $stays->map(fn (Stay $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'slug' => $s->slug,
                'type_label' => $s->typeLabel(),
                'province' => $s->province,
                'community_name' => $s->community_name,
                'status' => $s->status,
                'booking_mode' => $s->booking_mode,
                'commission_percent' => (float) $s->commission_percent,
                'cover_image' => $s->coverUrl(),
                'room_types_count' => $s->room_types_count,
                'active_rooms_count' => $s->active_rooms_count,
                'open_requests_count' => $s->open_requests_count,
                'slip_review_count' => $s->slip_review_count,
                'upcoming_count' => $s->upcoming_count,
                'bookings_count' => $s->bookings_count,
                'pending_payout' => round((float) ($pendingPayout[$s->id] ?? 0), 2),
                'map_ready' => $s->latitude !== null && $s->longitude !== null,
                'payout_account_ready' => filled($s->payout_account['number'] ?? null),
                'rating_avg' => $s->rating_avg !== null ? (float) $s->rating_avg : null,
                'rating_count' => (int) $s->rating_count,
            ])->values()->all(),
            'options' => self::options(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        return $this->success($this->full(Stay::findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);

        $data['slug'] = ThaiSlug::unique(
            $data['slug'] ?? $data['name'],
            fn (string $slug) => Stay::where('slug', $slug)->exists(),
            'stay',
        );
        $data['commission_percent'] ??= (float) config('stays.default_commission_percent', 12);
        $data['sort_order'] ??= (Stay::max('sort_order') ?? -1) + 1;
        $data['host_token'] = Stay::newHostToken();

        $tripIds = $data['trips'] ?? null;
        unset($data['trips']);

        $stay = Stay::create($data);
        $this->syncTrips($stay, $tripIds);

        return $this->success($this->full($stay->fresh()), 'สร้างที่พักแล้ว', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $stay = Stay::findOrFail($id);
        $data = $this->validated($request, $id);

        if (array_key_exists('slug', $data)) {
            $data['slug'] = ThaiSlug::unique(
                $data['slug'] ?: $stay->name,
                fn (string $slug) => Stay::where('slug', $slug)->where('id', '!=', $id)->exists(),
                'stay',
            );
        }

        $tripIds = $data['trips'] ?? null;
        unset($data['trips']);

        $stay->update($data);
        $this->syncTrips($stay, $tripIds);

        return $this->success($this->full($stay->fresh()), 'บันทึกแล้ว');
    }

    /**
     * ลบที่พักถาวร พร้อมห้อง ปฏิทิน กิจกรรม แชท รีวิว และประวัติใบจองทั้งหมด
     * ใบจองที่ยังไม่จบต้องยกเลิกก่อน; ที่พักที่มีประวัติการจองลบได้เฉพาะแอดมิน
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $stay = Stay::findOrFail($id);
        $history = $stay->bookings()->get();

        if ($history->isNotEmpty() && ! $request->user()->hasRole('admin')) {
            return $this->error('ที่พักนี้มีประวัติการจอง ลบได้เฉพาะแอดมิน', 403);
        }

        $open = $history->filter(fn (StayBooking $b) => $b->deletionProblem() !== null);
        if ($open->isNotEmpty()) {
            return $this->error(
                'ยังมีใบจองที่ไม่จบ '.$open->count().' ใบ ('.$open->take(3)->pluck('ref')->implode(', ').($open->count() > 3 ? ' …' : '').') กรุณายกเลิก/บันทึกคืนเงินก่อนลบที่พัก',
                422,
            );
        }

        try {
            $this->bookings->deleteBookings($history);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $stay->delete();

        return $this->success(null, $history->isEmpty()
            ? 'ลบที่พักแล้ว'
            : 'ลบที่พักและประวัติการจอง '.$history->count().' ใบแล้ว');
    }

    public function regenerateHostToken(int $id): JsonResponse
    {
        $stay = Stay::findOrFail($id);
        $stay->update(['host_token' => Stay::newHostToken()]);

        return $this->success(['host_url' => $stay->fresh()->hostUrl()], 'สร้างลิงก์ใหม่แล้ว ลิงก์เก่าใช้ไม่ได้อีก');
    }

    // ── ห้อง / กิจกรรม ──────────────────────────────────────────────

    public function storeRoom(Request $request, int $id): JsonResponse
    {
        $stay = Stay::findOrFail($id);
        $data = $this->validatedRoom($request, true);
        $data['sort_order'] ??= (int) $stay->roomTypes()->max('sort_order') + 1;
        $room = $stay->roomTypes()->create($data);

        return $this->success(StayPresenter::room($room) + ['is_active' => $room->is_active, 'sort_order' => $room->sort_order], 'เพิ่มห้องแล้ว', 201);
    }

    public function updateRoom(Request $request, int $room): JsonResponse
    {
        $model = StayRoomType::findOrFail($room);
        $data = $this->validatedRoom($request, false);
        // แบบห้องที่มีผัง — จำนวนห้องมาจากห้องบนผังเสมอ แก้ที่ช่องตัวเลขไม่ได้
        if ($this->roomMap->typeUsesMap($model)) {
            unset($data['units']);
        }
        $model->update($data);

        return $this->success(StayPresenter::room($model) + ['is_active' => $model->is_active, 'sort_order' => $model->sort_order], 'บันทึกแล้ว');
    }

    /** ลบห้องถาวร — ใบจองเก่ายังเก็บชื่อห้องไว้ (room_name) ส่วนใบที่ยังไม่จบต้องยกเลิกก่อน */
    public function destroyRoom(int $room): JsonResponse
    {
        $model = StayRoomType::findOrFail($room);

        $open = StayBooking::where('room_type_id', $model->id)
            ->where(fn ($q) => $q->whereIn('status', StayBooking::OPEN_STATUSES)
                ->orWhere('refund_status', StayBooking::REFUND_PENDING))
            ->count();

        if ($open > 0) {
            return $this->error('ห้องนี้ยังมีใบจองที่ไม่จบ '.$open.' ใบ กรุณายกเลิกก่อน หรือปิดการขายห้องแทน', 422);
        }

        $model->delete();

        return $this->success(null, 'ลบห้องแล้ว');
    }

    /**
     * PUT /admin/stays/{id}/room-map — บันทึกผังห้องทั้งชุด (รูปพื้นหลัง จุดสังเกต ห้องทุกห้อง)
     */
    public function saveRoomMap(Request $request, int $id): JsonResponse
    {
        $stay = Stay::findOrFail($id);
        $data = $request->validate([
            'image' => ['nullable', 'string', 'max:2048'],
            'aspect' => ['nullable', 'numeric', 'min:0.5', 'max:3'],
            'landmarks' => ['nullable', 'array', 'max:40'],
            'landmarks.*.kind' => ['required', 'string', 'max:30'],
            'landmarks.*.label' => ['nullable', 'string', 'max:60'],
            'landmarks.*.x' => ['required', 'numeric', 'min:0', 'max:1000'],
            'landmarks.*.y' => ['required', 'numeric', 'min:0', 'max:1000'],
            'rooms' => ['nullable', 'array', 'max:'.config('stays.map_max_rooms', 80)],
            'rooms.*.id' => ['nullable', 'integer'],
            'rooms.*.room_type_id' => ['required', 'integer'],
            'rooms.*.name' => ['required', 'string', 'max:60'],
            'rooms.*.x' => ['required', 'numeric', 'min:0', 'max:1000'],
            'rooms.*.y' => ['required', 'numeric', 'min:0', 'max:1000'],
            'rooms.*.w' => ['required', 'numeric', 'min:20', 'max:1000'],
            'rooms.*.h' => ['required', 'numeric', 'min:20', 'max:1000'],
            'rooms.*.rotation' => ['nullable', 'integer', 'min:-180', 'max:180'],
            'rooms.*.shape' => ['nullable', Rule::in(\App\Models\StayRoom::SHAPES)],
            'rooms.*.note' => ['nullable', 'string', 'max:200'],
            'rooms.*.is_active' => ['nullable', 'boolean'],
        ], [
            'rooms.*.name.required' => 'ตั้งชื่อห้องบนผังให้ครบทุกห้อง',
            'rooms.*.room_type_id.required' => 'เลือกแบบห้องให้ครบทุกห้องบนผัง',
        ]);

        try {
            $this->roomMap->saveMap($stay, $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->full($stay->fresh()), 'บันทึกผังห้องแล้ว');
    }

    public function storeExperience(Request $request, int $id): JsonResponse
    {
        $stay = Stay::findOrFail($id);
        $data = $this->validatedExperience($request, true);
        $data['sort_order'] ??= (int) $stay->experiences()->max('sort_order') + 1;
        $experience = $stay->experiences()->create($data);

        return $this->success(StayPresenter::experience($experience) + ['is_active' => $experience->is_active], 'เพิ่มกิจกรรมแล้ว', 201);
    }

    public function updateExperience(Request $request, int $experience): JsonResponse
    {
        $model = StayExperience::findOrFail($experience);
        $model->update($this->validatedExperience($request, false));

        return $this->success(StayPresenter::experience($model) + ['is_active' => $model->is_active], 'บันทึกแล้ว');
    }

    public function destroyExperience(int $experience): JsonResponse
    {
        StayExperience::findOrFail($experience)->delete();

        return $this->success(null, 'ลบกิจกรรมแล้ว');
    }

    // ── ปฏิทิน ──────────────────────────────────────────────────────

    public function calendar(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return $this->success(StayHostController::monthCalendar($this->availability, Stay::findOrFail($id), $data['month'] ?? null));
    }

    public function setNights(Request $request, int $id): JsonResponse
    {
        $stay = Stay::findOrFail($id);
        $data = $request->validate([
            'room_type_id' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
            'closed_units' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'closed_room_ids' => ['nullable', 'array', 'max:200'],
            'closed_room_ids.*' => ['integer'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'clear_price' => ['nullable', 'boolean'],
        ]);
        $room = StayRoomType::where('stay_id', $stay->id)->findOrFail($data['room_type_id']);

        try {
            $count = StayHostController::applyNights($this->bookings, $this->roomMap, $room, $data, $request->has('closed_room_ids'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(['nights' => $count], 'บันทึกแล้ว');
    }

    // ── ใบจอง ───────────────────────────────────────────────────────

    /**
     * GET /admin/stay-bookings/summary — ภาพรวมของทั้งระบบที่พัก
     *
     * attention = งานที่รอคนในทีม (คำขอรอตอบ + สลิปรอตรวจ + เงินคืนรอโอน) ใช้เป็นตัวเลข
     * บนเมนูข้าง ส่วน month คือใบที่ "ได้เงินแล้ว" ในเดือนนี้ (นับตาม paid_at เวลาไทย)
     */
    public function summary(): JsonResponse
    {
        $counts = StayBooking::query()
            ->whereIn('status', [StayBooking::STATUS_REQUESTED, StayBooking::STATUS_PAYMENT_REVIEW, StayBooking::STATUS_AWAITING_PAYMENT])
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $refundPending = StayBooking::where('refund_status', StayBooking::REFUND_PENDING)->count();

        $monthStart = now('Asia/Bangkok')->startOfMonth()->utc();
        $month = StayBooking::whereNotNull('paid_at')
            ->where('paid_at', '>=', $monthStart)
            ->whereNotIn('status', [StayBooking::STATUS_CANCELLED])
            ->selectRaw('COUNT(*) as bookings, COALESCE(SUM(total_amount), 0) as revenue, COALESCE(SUM(commission_amount), 0) as commission, COALESCE(SUM(nights * units), 0) as room_nights')
            ->first();

        $requested = (int) ($counts[StayBooking::STATUS_REQUESTED] ?? 0);
        $slipReview = (int) ($counts[StayBooking::STATUS_PAYMENT_REVIEW] ?? 0);
        // แชทที่ลูกค้าพูดล่าสุด = ยังไม่มีใครตอบ (เจ้าของหรือทีมงาน)
        $unanswered = StayThread::where('last_sender_role', StayMessage::ROLE_CUSTOMER)->count();

        return $this->success([
            'attention' => $requested + $slipReview + $refundPending + $unanswered,
            'unanswered_messages' => $unanswered,
            'requested' => $requested,
            'payment_review' => $slipReview,
            'awaiting_payment' => (int) ($counts[StayBooking::STATUS_AWAITING_PAYMENT] ?? 0),
            'refund_pending' => $refundPending,
            'upcoming' => StayBooking::where('status', StayBooking::STATUS_CONFIRMED)
                ->where('check_in', '>=', now('Asia/Bangkok')->toDateString())->count(),
            'checking_in_today' => StayBooking::where('status', StayBooking::STATUS_CONFIRMED)
                ->where('check_in', now('Asia/Bangkok')->toDateString())->count(),
            'active_stays' => Stay::where('status', Stay::STATUS_ACTIVE)->count(),
            // สูตรเดียวกับปุ่ม "บันทึกว่าโอนแล้ว" ของแต่ละที่พัก
            'pending_payout_total' => round((float) $this->bookings->payableQuery()->sum('host_amount'), 2),
            'month' => [
                'bookings' => (int) ($month->bookings ?? 0),
                'revenue' => round((float) ($month->revenue ?? 0), 2),
                'commission' => round((float) ($month->commission ?? 0), 2),
                'room_nights' => (int) ($month->room_nights ?? 0),
            ],
        ]);
    }

    // ── แชทลูกค้า ↔ ที่พัก ──────────────────────────────────────────

    public function threads(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filter' => ['nullable', Rule::in(['all', 'unanswered'])],
            'stay_id' => ['nullable', 'integer'],
        ]);

        $threads = StayThread::query()
            ->whereNotNull('last_message_at')
            ->when(($data['filter'] ?? 'all') === 'unanswered', fn ($q) => $q->where('last_sender_role', StayMessage::ROLE_CUSTOMER))
            ->when($data['stay_id'] ?? null, fn ($q, $id) => $q->where('stay_id', $id))
            ->with(['user:id,name,nickname,phone', 'booking', 'stay:id,name,slug,host_user_id'])
            ->orderByDesc('last_message_at')
            ->limit(200)
            ->get();

        return $this->success($threads->map(fn (StayThread $t) => StayMessageService::presentThread($t, 'staff'))->values()->all());
    }

    public function thread(Request $request, int $thread): JsonResponse
    {
        $model = StayThread::with(['user:id,name,nickname,phone,email', 'booking', 'stay'])->findOrFail($thread);
        $items = $this->messages->messages($model, $request->integer('after_id') ?: null)
            ->map(fn (StayMessage $m) => StayMessageService::presentMessage($m, $model, 'staff'))
            ->all();

        return $this->success([
            'thread' => StayMessageService::presentThread($model, 'staff') + [
                'customer_email' => $model->user?->email,
                'host_url' => $model->stay?->hostUrl(),
                'host_phone' => $model->stay?->host_phone,
            ],
            'messages' => $items,
        ]);
    }

    public function threadReply(Request $request, int $thread): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.StayMessageService::MAX_LENGTH],
        ]);
        $model = StayThread::with(['user:id,name,nickname', 'stay'])->findOrFail($thread);

        try {
            $message = $this->messages->post($model, StayMessage::ROLE_STAFF, $data['body'], $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(StayMessageService::presentMessage($message, $model, 'staff'), 'ส่งข้อความแล้ว', 201);
    }

    public function bookings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_merge(StayBooking::STATUSES, ['refund_pending']))],
            'stay_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = StayBooking::with(['stay:id,name,slug', 'user:id,name,email,phone', 'bookingRooms'])
            ->when($data['status'] ?? null, fn ($q, $s) => $s === 'refund_pending'
                ? $q->where('refund_status', StayBooking::REFUND_PENDING)
                : $q->where('status', $s))
            ->when($data['stay_id'] ?? null, fn ($q, $id) => $q->where('stay_id', $id))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('ref', 'like', '%'.$term.'%')
                ->orWhere('guest_name', 'like', '%'.$term.'%')
                ->orWhere('guest_phone', 'like', '%'.$term.'%')))
            // งานที่ต้องทำก่อน: คำขอใหม่ สลิปรอตรวจ
            ->orderByRaw("CASE status WHEN 'requested' THEN 0 WHEN 'payment_review' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->paginate($data['per_page'] ?? 30);

        $counts = StayBooking::query()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $counts['refund_pending'] = StayBooking::where('refund_status', StayBooking::REFUND_PENDING)->count();

        return $this->paginated(
            $page->through(fn (StayBooking $b) => StayPresenter::adminBooking($b)),
            meta: ['counts' => $counts],
        );
    }

    public function showBooking(string $ref): JsonResponse
    {
        return $this->success($this->detail($this->findBooking($ref)));
    }

    public function bookingAction(Request $request, string $ref, string $action): JsonResponse
    {
        $booking = $this->findBooking($ref);
        $admin = $request->user();

        try {
            [$booking, $message] = match ($action) {
                'approve' => [
                    $this->bookings->approveRequest($booking, 'staff', $request->filled('total_amount')
                        ? (float) $request->validate(['total_amount' => ['numeric', 'min:1', 'max:10000000']])['total_amount'] : null),
                    'ยืนยันห้องว่างแล้ว แจ้งลูกค้าให้ชำระเงินแล้ว',
                ],
                'decline' => [
                    $this->bookings->declineRequest($booking, 'staff', $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null),
                    'ปฏิเสธคำขอและแจ้งลูกค้าแล้ว',
                ],
                'confirm-payment' => [$this->bookings->confirmPayment($booking, $admin), 'ยืนยันการชำระเงินแล้ว'],
                'reject-slip' => [
                    $this->bookings->rejectSlip($booking, $admin, $request->validate(['note' => ['required', 'string', 'max:300']], ['note.required' => 'กรุณาบอกเหตุผล ลูกค้าจะเห็นข้อความนี้'])['note']),
                    'แจ้งลูกค้าให้ส่งสลิปใหม่แล้ว',
                ],
                'cancel' => (function () use ($request, $booking) {
                    $data = $request->validate([
                        'reason' => ['required', 'string', 'max:300'],
                        'refund_amount' => ['nullable', 'numeric', 'min:0'],
                    ], ['reason.required' => 'กรุณาบอกเหตุผลที่ยกเลิก']);

                    return [
                        $this->bookings->cancelByStaff($booking, $data['reason'], isset($data['refund_amount']) ? (float) $data['refund_amount'] : null),
                        'ยกเลิกใบจองแล้ว',
                    ];
                })(),
                'refunded' => [
                    $this->bookings->markRefunded($booking, $request->validate(['note' => ['nullable', 'string', 'max:300']])['note'] ?? null),
                    'บันทึกการคืนเงินแล้ว',
                ],
                'move-rooms' => [
                    $this->bookings->moveRooms($booking, $request->validate([
                        'room_ids' => ['required', 'array', 'min:1', 'max:50'],
                        'room_ids.*' => ['integer', 'distinct'],
                    ], ['room_ids.required' => 'เลือกห้องที่จะย้ายไป'])['room_ids'], 'staff'),
                    'ย้ายห้องแล้ว',
                ],
                default => abort(404),
            };
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->detail($this->findBooking($booking->ref)), $message);
    }

    /** GET /admin/stay-bookings/{ref}/room-options — ห้องบนผังของแบบห้องนี้ พร้อมสถานะในวันของใบนี้ */
    public function roomOptions(string $ref): JsonResponse
    {
        return $this->success($this->roomMap->roomOptions($this->findBooking($ref)));
    }

    /** ลบประวัติใบจองถาวร (route จำกัด role:admin) */
    public function destroyBooking(string $ref): JsonResponse
    {
        $booking = $this->findBooking($ref);

        try {
            $this->bookings->deleteBookings([$booking]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'ลบใบจอง '.$booking->ref.' แล้ว');
    }

    public function bookingNote(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:2000']]);
        $booking = $this->findBooking($ref);
        $booking->update(['admin_note' => $data['admin_note'] ?? null]);

        return $this->success($this->detail($booking->fresh(['stay', 'user', 'tripBooking'])), 'บันทึกแล้ว');
    }

    // ── จ่ายเจ้าของ / รีวิว ─────────────────────────────────────────

    public function payouts(int $id): JsonResponse
    {
        $stay = Stay::findOrFail($id);
        $payable = $this->bookings->payableQuery($stay)->orderBy('check_in')->get();

        return $this->success([
            'pending_amount' => round((float) $payable->sum('host_amount'), 2),
            'payable' => $payable->map(fn (StayBooking $b) => [
                'ref' => $b->ref,
                'guest_name' => $b->guest_name,
                'check_in' => $b->check_in?->toDateString(),
                'check_out' => $b->check_out?->toDateString(),
                'status' => $b->status,
                'total_amount' => (float) $b->total_amount,
                'host_amount' => (float) $b->host_amount,
            ])->all(),
            'history' => $stay->payouts()->with('paidBy:id,name')->latest('paid_at')->limit(50)->get()->map(fn ($p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'booking_count' => (int) $p->booking_count,
                'paid_at' => $p->paid_at?->toISOString(),
                'reference' => $p->reference,
                'note' => $p->note,
                'paid_by' => $p->paidBy?->name,
            ])->all(),
            'payout_account' => $stay->payout_account,
        ]);
    }

    public function payout(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $payout = $this->bookings->payout(Stay::findOrFail($id), $request->user(), $data['reference'] ?? null, $data['note'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(['id' => $payout->id, 'amount' => (float) $payout->amount], 'บันทึกการโอนให้ที่พักแล้ว');
    }

    public function toggleReview(int $review): JsonResponse
    {
        $model = StayReview::findOrFail($review);
        $model->update(['is_hidden' => ! $model->is_hidden]);
        $this->bookings->refreshRating($model->stay_id);

        return $this->success(['is_hidden' => $model->is_hidden], $model->is_hidden ? 'ซ่อนรีวิวแล้ว' : 'แสดงรีวิวแล้ว');
    }

    // ── ภายใน ──────────────────────────────────────────────────────

    private function findBooking(string $ref): StayBooking
    {
        return StayBooking::with(['stay', 'user', 'tripBooking', 'bookingRooms'])->where('ref', $ref)->firstOrFail();
    }

    /**
     * ใบจองแบบเต็ม + ใบชำระผ่าน Beam ทุกใบ (ทั้งที่ไม่สำเร็จ) และลิงก์เจ้าของที่พัก
     * — ทีมงานต้องเห็นว่าลูกค้า "พยายามจ่าย" ไปกี่รอบ เวลาลูกค้าโทรมาบอกว่าจ่ายแล้ว
     *
     * @return array<string, mixed>
     */
    private function detail(StayBooking $booking): array
    {
        return StayPresenter::adminBooking($booking, detail: true) + [
            'host_url' => $booking->stay?->hostUrl(),
            'beam_payments' => $booking->payments()->limit(20)->get()->map(fn (Payment $p) => [
                'id' => $p->id,
                'status' => $p->status,
                'amount' => (float) $p->amount,
                'method' => $p->payment_method_type,
                'reference_id' => $p->reference_id,
                'failure_code' => $p->failure_code,
                'created_at' => $p->created_at?->toISOString(),
                'succeeded_at' => $p->succeeded_at?->toISOString(),
            ])->all(),
        ];
    }

    private function full(Stay $stay): array
    {
        $stay->load(['roomTypes', 'experiences', 'trips:id,title,slug', 'hostUser:id,name,email,phone', 'rooms']);

        return array_merge($stay->makeVisible(['payout_account', 'admin_note'])->only([
            'id', 'name', 'slug', 'type', 'community_name', 'province', 'district', 'address',
            'latitude', 'longitude', 'map_url', 'summary', 'description', 'community_story',
            'highlights', 'amenities', 'house_rules', 'check_in_time', 'check_out_time',
            'cover_image', 'gallery', 'booking_mode', 'cancellation_policy', 'host_user_id',
            'host_name', 'host_phone', 'host_line_id', 'public_phone', 'license_type', 'license_no',
            'payout_account', 'status', 'sort_order', 'admin_note',
        ]), [
            'commission_percent' => (float) $stay->commission_percent,
            'community_share_percent' => $stay->communitySharePercent(),
            'host_url' => $stay->hostUrl(),
            'host_user' => $stay->hostUser ? $stay->hostUser->only(['id', 'name', 'email', 'phone']) : null,
            'rooms' => $stay->roomTypes->map(fn (StayRoomType $r) => StayPresenter::room($r) + [
                'is_active' => (bool) $r->is_active,
                'sort_order' => (int) $r->sort_order,
                'photos_raw' => $r->photos ?? [],
                // มีห้องบนผัง = จำนวนห้องนับจากผัง แก้ที่ช่องตัวเลขไม่ได้
                'map_rooms_count' => $stay->rooms->where('room_type_id', $r->id)->where('is_active', true)->count(),
            ])->values()->all(),
            'room_map' => $this->roomMap->presentAdmin($stay),
            'experiences' => $stay->experiences->map(fn (StayExperience $e) => StayPresenter::experience($e) + [
                'is_active' => (bool) $e->is_active,
                'image_raw' => $e->image,
            ])->values()->all(),
            'trips' => $stay->trips->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'slug' => $t->slug,
                'distance_note' => $t->pivot?->distance_note,
            ])->values()->all(),
            'reviews' => $stay->reviews()->latest()->limit(50)->get()->map(fn (StayReview $r) => StayPresenter::review($r) + ['is_hidden' => (bool) $r->is_hidden])->all(),
        ]);
    }

    /** @param  array<int, array{id: int, distance_note?: ?string}>|null  $trips */
    private function syncTrips(Stay $stay, ?array $trips): void
    {
        if ($trips === null) {
            return;
        }

        $stay->trips()->sync(collect($trips)->mapWithKeys(fn ($t) => [
            (int) $t['id'] => ['distance_note' => trim((string) ($t['distance_note'] ?? '')) ?: null],
        ])->all());
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?int $id): array
    {
        $required = $id === null ? 'required' : 'sometimes';

        $data = $request->validate([
            'name' => [$required, 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', Rule::in(array_keys(Stay::TYPES))],
            'community_name' => ['nullable', 'string', 'max:160'],
            'province' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'map_url' => ['nullable', 'string', 'max:1000'],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'community_story' => ['nullable', 'string', 'max:20000'],
            'highlights' => ['nullable', 'array', 'max:20'],
            'highlights.*' => ['string', 'max:200'],
            'amenities' => ['nullable', 'array', 'max:40'],
            'amenities.*' => ['string', Rule::in(array_keys((array) config('stays.amenities', [])))],
            'house_rules' => ['nullable', 'string', 'max:5000'],
            'check_in_time' => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'cover_image' => ['nullable', 'string', 'max:2048'],
            'gallery' => ['nullable', 'array', 'max:40'],
            'gallery.*' => ['string', 'max:2048'],
            'booking_mode' => ['nullable', Rule::in([Stay::MODE_REQUEST, Stay::MODE_INSTANT])],
            'cancellation_policy' => ['nullable', Rule::in(array_keys((array) config('stays.policies', [])))],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'host_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'host_name' => ['nullable', 'string', 'max:150'],
            'host_phone' => ['nullable', 'string', 'max:30'],
            'host_line_id' => ['nullable', 'string', 'max:60'],
            'public_phone' => ['nullable', 'boolean'],
            'license_type' => ['nullable', Rule::in(array_keys(Stay::LICENSE_TYPES))],
            'license_no' => ['nullable', 'string', 'max:100'],
            'payout_account' => ['nullable', 'array'],
            'payout_account.bank' => ['nullable', 'string', 'max:60'],
            'payout_account.number' => ['nullable', 'string', 'max:30'],
            'payout_account.name' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in([Stay::STATUS_DRAFT, Stay::STATUS_ACTIVE, Stay::STATUS_PAUSED])],
            'sort_order' => ['nullable', 'integer'],
            'admin_note' => ['nullable', 'string', 'max:5000'],
            'trips' => ['nullable', 'array', 'max:50'],
            'trips.*.id' => ['required', 'integer', Rule::exists('trips', 'id')],
            'trips.*.distance_note' => ['nullable', 'string', 'max:200'],
        ]);

        // เปิดขายได้เมื่อมีห้องอย่างน้อยหนึ่งแบบ — ไม่งั้นลูกค้าเห็นหน้าเปล่า
        if (($data['status'] ?? null) === Stay::STATUS_ACTIVE) {
            $hasRoom = $id !== null && StayRoomType::where('stay_id', $id)->where('is_active', true)->exists();
            if (! $hasRoom) {
                abort(response()->json([
                    'success' => false, 'data' => null,
                    'message' => 'เพิ่มห้องอย่างน้อยหนึ่งแบบก่อนเปิดขาย',
                ], 422));
            }
        }

        // คอลัมน์ไม่รับ null — ส่ง null มา = ไม่เปลี่ยน
        if (array_key_exists('public_phone', $data) && $data['public_phone'] === null) {
            unset($data['public_phone']);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function validatedRoom(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        $data = $request->validate([
            'name' => [$required, 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'units' => [$required, 'integer', 'min:1', 'max:1000'],
            'base_guests' => [$required, 'integer', 'min:1', 'max:100'],
            'max_guests' => [$required, 'integer', 'min:1', 'max:100', 'gte:base_guests'],
            'price_per_night' => [$required, 'numeric', 'min:0', 'max:1000000'],
            'weekend_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'extra_guest_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'breakfast_included' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:20'],
            'photos.*' => ['string', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ], ['max_guests.gte' => 'จำนวนคนสูงสุดต้องไม่น้อยกว่าจำนวนคนที่รวมในราคา']);

        if (array_key_exists('extra_guest_price', $data) && $data['extra_guest_price'] === null) {
            $data['extra_guest_price'] = 0;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function validatedExperience(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'title' => [$required, 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_per_person' => [$required, 'numeric', 'min:0', 'max:1000000'],
            'duration_label' => ['nullable', 'string', 'max:60'],
            'image' => ['nullable', 'string', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);
    }

    public static function options(): array
    {
        return [
            'types' => collect(Stay::TYPES)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values()->all(),
            'license_types' => collect(Stay::LICENSE_TYPES)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values()->all(),
            'policies' => collect(array_keys((array) config('stays.policies', [])))->map(fn ($k) => StayPresenter::policy($k))->all(),
            'amenities' => StayPresenter::amenityOptions(),
            'default_commission_percent' => (float) config('stays.default_commission_percent', 12),
            'hosts' => User::query()->whereIn('id', Stay::whereNotNull('host_user_id')->pluck('host_user_id'))->get(['id', 'name', 'phone'])->all(),
        ];
    }
}
