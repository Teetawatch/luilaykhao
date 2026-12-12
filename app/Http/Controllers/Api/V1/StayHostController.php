<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayMessage;
use App\Models\StayReview;
use App\Models\StayThread;
use App\Models\StayRoomType;
use App\Services\StayAvailabilityService;
use App\Services\StayBookingService;
use App\Services\StayMessageService;
use App\Services\StayPresenter;
use App\Services\StayRoomMapService;
use App\Traits\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * หน้าของเจ้าของที่พัก — เปิดจากลิงก์ลับ (host_token) ที่ทีมงานส่งทาง LINE
 * ไม่ต้องสมัครหรือลงแอป: เห็นคำขอ ยืนยัน/ปฏิเสธ ปิดห้องรายวัน ดูยอดที่จะได้รับ
 *
 * ลิงก์คือกุญแจ — ทีมงานสร้างใหม่ได้ที่หลังบ้านเมื่อเจ้าของทำหลุด ลิงก์เก่าใช้ไม่ได้ทันที
 */
class StayHostController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StayBookingService $bookings,
        private StayAvailabilityService $availability,
        private StayMessageService $messages,
        private StayRoomMapService $roomMap,
    ) {}

    public function show(Request $request, string $token): JsonResponse
    {
        $stay = $this->stay($token);
        $today = now('Asia/Bangkok')->toDateString();

        $requests = StayBooking::with('bookingRooms')->where('stay_id', $stay->id)
            ->where('status', StayBooking::STATUS_REQUESTED)
            ->orderBy('check_in')
            ->get();

        $upcoming = StayBooking::with('bookingRooms')->where('stay_id', $stay->id)
            ->whereIn('status', [StayBooking::STATUS_AWAITING_PAYMENT, StayBooking::STATUS_PAYMENT_REVIEW, StayBooking::STATUS_CONFIRMED])
            ->where('check_out', '>=', $today)
            ->orderBy('check_in')
            ->limit(100)
            ->get();

        $recent = StayBooking::with('bookingRooms')->where('stay_id', $stay->id)
            ->whereIn('status', [StayBooking::STATUS_COMPLETED, StayBooking::STATUS_CANCELLED])
            ->orderByDesc('check_in')
            ->limit(20)
            ->get();

        $pendingPayout = round((float) $this->bookings->payableQuery($stay)->sum('host_amount'), 2);
        $upcomingEarnings = round((float) StayBooking::where('stay_id', $stay->id)
            ->where('status', StayBooking::STATUS_CONFIRMED)->sum('host_amount'), 2);

        return $this->success([
            'stay' => [
                'id' => $stay->id,
                'name' => $stay->name,
                'slug' => $stay->slug,
                'cover_image' => $stay->coverUrl(),
                'booking_mode' => $stay->booking_mode,
                'community_share_percent' => $stay->communitySharePercent(),
                'check_in_time' => $stay->check_in_time,
                'check_out_time' => $stay->check_out_time,
                'rating_avg' => $stay->rating_avg !== null ? (float) $stay->rating_avg : null,
                'rating_count' => (int) $stay->rating_count,
            ],
            'rooms' => $stay->roomTypes()->get()->map(fn (StayRoomType $r) => StayPresenter::room($r) + ['is_active' => (bool) $r->is_active])->values()->all(),
            'requests' => $requests->map(fn ($b) => StayPresenter::hostBooking($b))->all(),
            'upcoming' => $upcoming->map(fn ($b) => StayPresenter::hostBooking($b))->all(),
            'recent' => $recent->map(fn ($b) => StayPresenter::hostBooking($b))->all(),
            'earnings' => [
                'pending_payout' => $pendingPayout,
                'upcoming' => $upcomingEarnings,
                'paid_total' => round((float) $stay->payouts()->sum('amount'), 2),
                'payouts' => $stay->payouts()->latest('paid_at')->limit(10)->get()->map(fn ($p) => [
                    'amount' => (float) $p->amount,
                    'booking_count' => (int) $p->booking_count,
                    'paid_at' => $p->paid_at?->toISOString(),
                    'reference' => $p->reference,
                ])->all(),
            ],
            'reviews' => $stay->reviews()->where('is_hidden', false)->with('user:id,name,nickname')->latest()->limit(20)->get()
                ->map(fn (StayReview $r) => StayPresenter::review($r))->all(),
            'messages_unread' => (int) StayMessage::query()
                ->join('stay_threads', 'stay_threads.id', '=', 'stay_messages.stay_thread_id')
                ->where('stay_threads.stay_id', $stay->id)
                ->where('stay_messages.sender_role', StayMessage::ROLE_CUSTOMER)
                ->whereColumn('stay_messages.id', '>', 'stay_threads.host_last_read_id')
                ->count(),
        ]);
    }

    /** ห้องแชทกับแขกทั้งหมดของที่พักนี้ ล่าสุดก่อน */
    public function threads(string $token): JsonResponse
    {
        $stay = $this->stay($token);
        $threads = StayThread::where('stay_id', $stay->id)
            ->whereNotNull('last_message_at')
            ->with(['user:id,name,nickname', 'booking', 'stay'])
            ->orderByDesc('last_message_at')
            ->limit(100)
            ->get();

        return $this->success($threads->map(fn (StayThread $t) => StayMessageService::presentThread($t, 'host', $this->messages->unread($t, 'host')))->values()->all());
    }

    public function thread(Request $request, string $token, int $thread): JsonResponse
    {
        $model = $this->ownThread($token, $thread);
        $items = $this->messages->messages($model, $request->integer('after_id') ?: null)
            ->map(fn (StayMessage $m) => StayMessageService::presentMessage($m, $model, 'host'))
            ->all();
        $this->messages->markRead($model, 'host');

        return $this->success([
            'thread' => StayMessageService::presentThread($model, 'host'),
            'messages' => $items,
        ]);
    }

    public function reply(Request $request, string $token, int $thread): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.StayMessageService::MAX_LENGTH],
        ], ['body.required' => 'กรุณาพิมพ์ข้อความ']);
        $model = $this->ownThread($token, $thread);

        try {
            $message = $this->messages->post($model, StayMessage::ROLE_HOST, $data['body']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(StayMessageService::presentMessage($message, $model, 'host'), 'ส่งข้อความแล้ว', 201);
    }

    public function calendar(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $stay = $this->stay($token);

        return $this->success(self::monthCalendar($this->availability, $stay, $data['month'] ?? null));
    }

    public function setNights(Request $request, string $token): JsonResponse
    {
        $stay = $this->stay($token);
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
            $count = self::applyNights($this->bookings, $this->roomMap, $room, $data, $request->has('closed_room_ids'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(['nights' => $count], 'บันทึกแล้ว');
    }

    /**
     * ปิดห้อง/ราคาพิเศษเป็นช่วง — หลังบ้านใช้ตัวเดียวกัน
     * แบบห้องที่มีผัง ปิดเป็นรายห้อง (closed_room_ids) ส่งจำนวนห้องมาเฉย ๆ ไม่ได้ เพราะไม่รู้ว่าห้องไหน
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \Exception
     */
    public static function applyNights(StayBookingService $bookings, StayRoomMapService $roomMap, StayRoomType $room, array $data, bool $hasRoomIds): int
    {
        $price = ! empty($data['clear_price']) ? null : (isset($data['price']) ? (float) $data['price'] : false);

        if ($roomMap->typeUsesMap($room)) {
            if (isset($data['closed_units']) && ! $hasRoomIds) {
                throw new \Exception('ห้องแบบนี้มีผังห้อง เลือกห้องที่จะปิดเป็นรายห้องนะครับ');
            }
            $count = 0;
            if ($hasRoomIds) {
                if ($data['to'] < $data['from']) {
                    throw new \Exception('วันสิ้นสุดต้องไม่ก่อนวันเริ่ม');
                }
                $count = $roomMap->setClosures($room, $data['from'], $data['to'], $data['closed_room_ids'] ?? []);
            }
            if ($price !== false) {
                $count = $bookings->setNights($room, $data['from'], $data['to'], null, $price);
            }

            return $count;
        }

        return $bookings->setNights($room, $data['from'], $data['to'], isset($data['closed_units']) ? (int) $data['closed_units'] : null, $price);
    }

    /** GET bookings/{ref}/room-options — ห้องของแบบเดียวกันพร้อมสถานะในวันของแขกคนนี้ */
    public function roomOptions(string $token, string $ref): JsonResponse
    {
        return $this->success($this->roomMap->roomOptions($this->booking($token, $ref)));
    }

    public function moveRooms(Request $request, string $token, string $ref): JsonResponse
    {
        $data = $request->validate([
            'room_ids' => ['required', 'array', 'min:1', 'max:50'],
            'room_ids.*' => ['integer', 'distinct'],
        ], ['room_ids.required' => 'เลือกห้องที่จะย้ายไป']);
        $booking = $this->booking($token, $ref);

        try {
            $booking = $this->bookings->moveRooms($booking, $data['room_ids'], 'host');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(StayPresenter::hostBooking($booking), 'ย้ายห้องแล้ว ระบบแจ้งแขกแล้วครับ');
    }

    public function approve(string $token, string $ref): JsonResponse
    {
        $booking = $this->booking($token, $ref);

        try {
            $booking = $this->bookings->approveRequest($booking, 'host');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(StayPresenter::hostBooking($booking), 'ยืนยันห้องว่างแล้ว ระบบแจ้งแขกให้ชำระเงินแล้วครับ');
    }

    public function decline(Request $request, string $token, string $ref): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $booking = $this->booking($token, $ref);

        try {
            $booking = $this->bookings->declineRequest($booking, 'host', $data['reason'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(StayPresenter::hostBooking($booking), 'แจ้งแขกแล้วว่าห้องไม่ว่าง');
    }

    public function replyReview(Request $request, string $token, int $review): JsonResponse
    {
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:1000']]);
        $stay = $this->stay($token);
        $model = StayReview::where('stay_id', $stay->id)->findOrFail($review);
        $model->update(['host_reply' => trim((string) ($data['reply'] ?? '')) ?: null]);

        return $this->success(StayPresenter::review($model->load('user')), 'บันทึกคำตอบแล้ว');
    }

    /**
     * ปฏิทินห้องว่างของทั้งเดือน — หลังบ้านใช้ตัวเดียวกัน
     */
    public static function monthCalendar(StayAvailabilityService $availability, Stay $stay, ?string $month): array
    {
        $start = $month
            ? CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')
            : CarbonImmutable::parse(now('Asia/Bangkok')->toDateString())->startOfMonth();
        $end = $start->endOfMonth();

        return [
            'month' => $start->format('Y-m'),
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'rooms' => $availability->calendar($stay, $start->toDateString(), $end->toDateString()),
        ];
    }

    private function stay(string $token): Stay
    {
        abort_if(strlen($token) < 20, 404);

        return Stay::where('host_token', $token)->firstOrFail();
    }

    private function ownThread(string $token, int $thread): StayThread
    {
        $stay = $this->stay($token);
        $model = StayThread::where('stay_id', $stay->id)->with(['user:id,name,nickname', 'booking'])->findOrFail($thread);
        $model->setRelation('stay', $stay);

        return $model;
    }

    private function booking(string $token, string $ref): StayBooking
    {
        $stay = $this->stay($token);

        return StayBooking::where('stay_id', $stay->id)->where('ref', $ref)->with('stay')->firstOrFail();
    }
}
