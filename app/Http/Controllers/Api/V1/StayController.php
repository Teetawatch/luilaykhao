<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\SavedStay;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayMessage;
use App\Models\StayPayout;
use App\Models\StayRoomType;
use App\Models\StayThread;
use App\Models\Trip;
use App\Services\Beam\BeamException;
use App\Services\BeamPaymentService;
use App\Services\MailService;
use App\Services\PaymentNotAvailableException;
use App\Services\StayAvailabilityService;
use App\Services\StayBookingService;
use App\Services\StayMessageService;
use App\Services\StayPresenter;
use App\Services\StayRoomMapService;
use App\Support\ClientRequest;
use App\Support\StayPolicySchedule;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * ที่พักชุมชน ฝั่งลูกค้า — ค้นหา ดูห้องว่าง จอง จ่าย ยกเลิก รีวิว
 */
class StayController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StayBookingService $bookings,
        private StayAvailabilityService $availability,
        private StayMessageService $messages,
        private StayRoomMapService $roomMap,
    ) {}

    // ── สาธารณะ ─────────────────────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'province' => ['nullable', 'string', 'max:80'],
            'type' => ['nullable', 'string', 'max:20'],
            'trip' => ['nullable', 'string', 'max:200'],
            'q' => ['nullable', 'string', 'max:100'],
            // ค้นหาด้วยวันที่ — ส่งมาคู่กันเท่านั้น แล้วได้เฉพาะที่พักที่ยังว่างพอ พร้อมราคารวมทั้งช่วง
            'check_in' => ['nullable', 'required_with:check_out', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Bangkok')->toDateString()],
            'check_out' => ['nullable', 'required_with:check_in', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [
            'check_out.after' => 'วันออกต้องอยู่หลังวันเข้าพัก',
            'check_in.after_or_equal' => 'วันเข้าพักต้องไม่ใช่วันที่ผ่านมาแล้ว',
        ]);

        $checkIn = $data['check_in'] ?? null;
        $checkOut = $data['check_out'] ?? null;
        $guests = (int) ($data['guests'] ?? 2);
        $maxNights = (int) config('stays.max_nights', 14);
        if ($checkIn && $checkOut && count($this->availability->nightsBetween($checkIn, $checkOut)) > $maxNights) {
            return $this->error(__('จองได้ครั้งละไม่เกิน :nights คืน', ['nights' => $maxNights]), 422);
        }

        $tripId = null;
        if (filled($data['trip'] ?? null)) {
            $tripId = Trip::where('slug', $data['trip'])->orWhere('id', ctype_digit($data['trip']) ? (int) $data['trip'] : 0)->value('id');
        }

        $stays = Stay::active()
            ->with('roomTypes')
            ->when($tripId, fn ($q, $id) => $q->with(['trips' => fn ($t) => $t->where('trips.id', $id)]))
            ->when($data['province'] ?? null, fn ($q, $p) => $q->where('province', $p))
            ->when($data['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($tripId, fn ($q, $id) => $q->whereHas('trips', fn ($t) => $t->where('trips.id', $id)))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$term.'%')
                ->orWhere('community_name', 'like', '%'.$term.'%')
                ->orWhere('province', 'like', '%'.$term.'%')
                ->orWhere('district', 'like', '%'.$term.'%')
                // พิมพ์ชื่อทริปก็เจอที่พักใกล้ทริปนั้น
                ->orWhereHas('trips', fn ($t) => $t->where('title', 'like', '%'.$term.'%'))))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $saved = $this->savedIds($request);

        $cards = $stays->map(function (Stay $s) use ($saved, $tripId, $checkIn, $checkOut, $guests) {
            $offer = null;
            if ($checkIn && $checkOut) {
                $offer = $this->availability->bestOffer($s, $checkIn, $checkOut, $guests);
                if (! $offer) {
                    return null; // เต็มหรือรับคนไม่พอในวันนั้น — ไม่โชว์ให้กดเข้าไปเจอว่าเต็ม
                }
            }
            $note = $tripId ? $s->trips->first()?->pivot?->distance_note : null;

            return StayPresenter::card($s, $note) + ['is_saved' => isset($saved[$s->id]), 'offer' => $offer];
        })->filter()->values();

        return $this->success([
            'stays' => $cards->all(),
            'search' => $checkIn && $checkOut ? [
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'nights' => count($this->availability->nightsBetween($checkIn, $checkOut)),
                'guests' => $guests,
                // ที่พักที่ตรงตัวกรองอื่นแต่เต็มในวันนั้น — บอกลูกค้าว่าลองเลื่อนวันได้
                'full_count' => $stays->count() - $cards->count(),
            ] : null,
            'filters' => [
                'provinces' => Stay::active()->whereNotNull('province')->distinct()->orderBy('province')->pluck('province')->values()->all(),
                'types' => collect(Stay::TYPES)->map(fn ($label, $key) => ['key' => $key, 'label' => __($label)])->values()->all(),
                'trips' => $this->tripsWithStays(),
                'max_nights' => $maxNights,
            ],
            'my_trips' => $this->myTripsWithStays($request),
            'impact' => self::impact(),
        ]);
    }

    /**
     * ทริปที่มีที่พักชุมชนผูกไว้ พร้อมรอบที่กำลังจะออก — ช่อง "ใกล้ทริปไหน" ในกล่องค้นหา
     * เลือกรอบแล้วหน้าเว็บ/แอปเติมวันให้เอง (คืนก่อนออกเดินทาง หรือคืนวันที่กลับ)
     *
     * @return array<int, array<string, mixed>>
     */
    private function tripsWithStays(): array
    {
        $today = now('Asia/Bangkok')->toDateString();

        return Trip::query()
            ->where('status', 'active')
            ->whereHas('stays', fn ($q) => $q->active())
            ->with(['schedules' => fn ($q) => $q->withoutPrivate()
                ->where('status', '!=', 'cancelled')
                ->whereDate('departure_date', '>=', $today)
                ->orderBy('departure_date')])
            ->orderBy('title')
            ->get()
            ->map(fn (Trip $trip) => [
                'slug' => $trip->slug,
                'title' => $trip->tr('title'),
                'province' => $trip->province,
                'rounds' => $trip->schedules->take(8)->map(fn ($s) => [
                    'id' => $s->id,
                    'departure_date' => $s->departure_date?->toDateString(),
                    'return_date' => ($s->return_date ?? $s->departure_date)?->toDateString(),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * ทริปที่ลูกค้าจองไว้และยังไม่ถึงวันกลับ ที่มีที่พักชุมชนใกล้ ๆ — ขึ้นบนสุดในช่อง "ใกล้ทริปไหน"
     * ส่ง booking_ref ไปด้วย หน้าที่พักจะผูกใบจองที่พักกับทริปนี้ (StayBooking.trip_booking_id)
     *
     * @return array<int, array<string, mixed>>
     */
    private function myTripsWithStays(Request $request): array
    {
        $user = $request->user() ?? $request->user('sanctum');
        if (! $user) {
            return [];
        }
        $today = now('Asia/Bangkok')->toDateString();

        return Booking::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereHas('schedule', fn ($q) => $q->where(fn ($w) => $w
                ->whereDate('return_date', '>=', $today)
                ->orWhere(fn ($x) => $x->whereNull('return_date')->whereDate('departure_date', '>=', $today))))
            ->whereHas('schedule.trip.stays', fn ($q) => $q->active())
            ->with('schedule.trip')
            ->get()
            ->sortBy(fn (Booking $b) => $b->schedule->departure_date)
            ->take(5)
            ->map(fn (Booking $b) => [
                'booking_ref' => $b->booking_ref,
                'trip_slug' => $b->schedule->trip->slug,
                'trip_title' => $b->schedule->trip->tr('title'),
                'departure_date' => $b->schedule->departure_date?->toDateString(),
                'return_date' => ($b->schedule->return_date ?? $b->schedule->departure_date)?->toDateString(),
            ])
            ->values()
            ->all();
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $stay = Stay::active()->where('slug', $slug)->with(['roomTypes', 'experiences', 'trips', 'rooms'])->firstOrFail();
        $stay->increment('views_count');

        return $this->success(StayPresenter::detail($stay) + ['is_saved' => isset($this->savedIds($request)[$stay->id])]);
    }

    /** ห้องว่างและราคาของทุกห้องในวันที่เลือก */
    public function availability(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], ['check_out.after' => 'วันออกต้องอยู่หลังวันเข้าพัก']);

        $stay = Stay::active()->where('slug', $slug)->with('roomTypes')->firstOrFail();
        $guests = (int) ($data['guests'] ?? 2);

        $rooms = $stay->roomTypes->where('is_active', true)->map(function (StayRoomType $room) use ($stay, $data, $guests) {
            ['free' => $free, 'units_needed' => $unitsNeeded, 'quote' => $quote] = $this->availability->roomOffer($stay, $room, $data['check_in'], $data['check_out'], $guests);

            return StayPresenter::room($room) + [
                'available_units' => $free,
                'units_needed' => $unitsNeeded,
                'quote' => $quote ? [
                    'nights' => $quote['nights'],
                    'room_amount' => $quote['room_amount'],
                    'extra_guest_amount' => $quote['extra_guest_amount'],
                    'total_amount' => $quote['total_amount'],
                    'host_amount' => $quote['host_amount'],
                ] : null,
            ];
        })->values()->all();

        return $this->success([
            'check_in' => $data['check_in'],
            'check_out' => $data['check_out'],
            'guests' => $guests,
            'rooms' => $rooms,
            // ที่พักที่มีผังห้อง: ห้องไหนว่าง/มีคนจอง/ปิด — ไม่มีผัง = []
            'room_statuses' => $this->roomMap->statuses($stay, $data['check_in'], $data['check_out']),
            // นโยบายยกเลิกเป็นวันที่จริงของวันที่เลือก — โชว์ก่อนกดจอง
            'policy_schedule' => StayPolicySchedule::for($stay->cancellation_policy, $data['check_in']),
        ]);
    }

    /** ยอดที่แน่นอนก่อนกดจอง (ห้อง จำนวนห้อง กิจกรรม) */
    public function quote(Request $request, string $slug): JsonResponse
    {
        $data = $this->validateBookingInput($request, forQuote: true);
        $stay = Stay::active()->where('slug', $slug)->firstOrFail();
        $room = StayRoomType::where('stay_id', $stay->id)->where('is_active', true)->findOrFail($data['room_type_id']);

        // เลือกห้องบนผังแล้ว — จำนวนห้อง = ห้องที่เลือก และห้องต้องว่างจริง
        $roomIds = collect($data['room_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        $units = $roomIds !== [] ? count($roomIds) : (int) ($data['units'] ?? 1);

        try {
            if ($roomIds !== []) {
                $this->roomMap->resolveRooms($room, $roomIds, $units, $data['check_in'], $data['check_out']);
            }
            $quote = $this->availability->quote($stay, $room, $data['check_in'], $data['check_out'], $units, (int) $data['guests'], $data['experiences'] ?? []);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $quote['units'] = $units;

        $quote['available_units'] = $this->availability->availableUnits($room, $data['check_in'], $data['check_out']);
        $quote['policy_schedule'] = StayPolicySchedule::for($stay->cancellation_policy, $data['check_in']);
        $quote['booking_terms'] = StayPresenter::terms($stay);

        return $this->success($quote);
    }

    public function forTrip(Request $request, string $slug): JsonResponse
    {
        $trip = Trip::where('slug', $slug)->firstOrFail();
        $stays = $trip->stays()->active()->with('roomTypes')->orderBy('sort_order')->get();
        $saved = $this->savedIds($request);

        return $this->success($stays->map(fn (Stay $s) => StayPresenter::card($s, $s->pivot?->distance_note) + ['is_saved' => isset($saved[$s->id])])->values()->all());
    }

    // ── ลูกค้าที่ล็อกอิน ────────────────────────────────────────────

    public function store(Request $request, string $slug): JsonResponse
    {
        $data = $this->validateBookingInput($request);
        $stay = Stay::where('slug', $slug)->firstOrFail();

        try {
            $booking = $this->bookings->create($request->user(), $stay, $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $booking->load(['stay', 'tripBooking']);

        return $this->success(
            StayPresenter::booking($booking),
            $booking->status === StayBooking::STATUS_REQUESTED
                ? 'ส่งคำขอแล้ว ที่พักจะยืนยันห้องว่างภายใน 24 ชั่วโมง แล้วค่อยชำระเงินครับ'
                : 'จองแล้ว กรุณาชำระเงินภายใน '.config('stays.instant_payment_minutes', 30).' นาทีเพื่อยืนยันห้อง',
            $booking->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function myBookings(Request $request): JsonResponse
    {
        $items = StayBooking::with(['stay', 'roomType', 'review', 'tripBooking', 'bookingRooms.room'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return $this->success($items->map(fn (StayBooking $b) => StayPresenter::booking($b))->values()->all());
    }

    public function showBooking(Request $request, string $ref): JsonResponse
    {
        $booking = $this->own($request, $ref);
        $thread = StayThread::where('stay_id', $booking->stay_id)->where('user_id', $request->user()->id)->first();

        return $this->success(StayPresenter::booking($booking) + [
            'chat_unread' => $thread ? $this->messages->unread($thread, 'customer') : 0,
        ]);
    }

    /**
     * POST /stay-bookings/{ref}/email — ส่งใบยืนยันเข้าอีเมลอีกครั้ง (ใบที่ยืนยันแล้วเท่านั้น)
     */
    public function emailBooking(Request $request, string $ref, MailService $mail): JsonResponse
    {
        $booking = $this->own($request, $ref);
        if (! in_array($booking->status, [StayBooking::STATUS_CONFIRMED, StayBooking::STATUS_COMPLETED], true)) {
            return $this->error('ส่งใบยืนยันได้หลังการจองได้รับการยืนยันแล้วครับ', 422);
        }

        $sent = $mail->sendStayBookingEmail($booking, 'confirmed');
        if ($sent === 0) {
            return $this->error('ยังไม่มีอีเมลที่ส่งได้ กรุณาเพิ่มอีเมลในบัญชีของคุณก่อนครับ', 422);
        }

        return $this->success(['sent' => $sent], 'ส่งใบยืนยันเข้าอีเมลแล้ว');
    }

    // ── ที่พักที่บันทึกไว้ (หัวใจ) ─────────────────────────────────────

    /** GET /saved-stays — ล่าสุดก่อน พร้อมข้อมูลเทียบ */
    public function saved(Request $request): JsonResponse
    {
        $rows = SavedStay::where('user_id', $request->user()->id)
            ->whereHas('stay', fn ($q) => $q->where('status', '!=', Stay::STATUS_DRAFT))
            ->with('stay.roomTypes')
            ->latest('id')
            ->limit(SavedStay::MAX_PER_USER)
            ->get();

        return $this->success($rows->map(fn (SavedStay $row) => StayPresenter::compare($row->stay) + [
            'saved_at' => $row->created_at?->toISOString(),
        ])->values()->all());
    }

    public function save(Request $request, string $slug): JsonResponse
    {
        $stay = Stay::active()->where('slug', $slug)->firstOrFail();
        $user = $request->user();

        if (! SavedStay::where('user_id', $user->id)->where('stay_id', $stay->id)->exists()
            && SavedStay::where('user_id', $user->id)->count() >= SavedStay::MAX_PER_USER) {
            return $this->error('บันทึกที่พักได้สูงสุด '.SavedStay::MAX_PER_USER.' แห่ง ลบที่ไม่ใช้ออกก่อนนะครับ', 422);
        }

        // createOrFirst — กดหัวใจรัว ๆ สองครั้งพร้อมกันไม่ชน unique
        SavedStay::createOrFirst(['user_id' => $user->id, 'stay_id' => $stay->id]);

        return $this->success(['slug' => $stay->slug, 'is_saved' => true], 'บันทึกที่พักแล้ว');
    }

    public function unsave(Request $request, string $slug): JsonResponse
    {
        $stayId = Stay::where('slug', $slug)->value('id');
        if ($stayId) {
            SavedStay::where('user_id', $request->user()->id)->where('stay_id', $stayId)->delete();
        }

        return $this->success(['slug' => $slug, 'is_saved' => false], 'นำออกจากที่บันทึกไว้แล้ว');
    }

    // ── แชทกับที่พัก ───────────────────────────────────────────────

    /** GET /stays/{slug}/messages — ห้องของลูกค้าคนนี้กับที่พักนี้ (ยังไม่มี = ว่าง ไม่สร้างห้อง) */
    public function messages(Request $request, string $slug): JsonResponse
    {
        $stay = Stay::where('slug', $slug)->where('status', '!=', Stay::STATUS_DRAFT)->firstOrFail();
        $user = $request->user();
        $thread = StayThread::where('stay_id', $stay->id)->where('user_id', $user->id)->with('stay')->first();
        $afterId = $request->integer('after_id') ?: null;

        $confirmed = StayBooking::where('stay_id', $stay->id)->where('user_id', $user->id)
            ->whereIn('status', [StayBooking::STATUS_CONFIRMED, StayBooking::STATUS_COMPLETED])->exists();

        $items = [];
        if ($thread) {
            $items = $this->messages->messages($thread, $afterId)
                ->map(fn (StayMessage $m) => StayMessageService::presentMessage($m, $thread, 'customer'))
                ->all();
            $this->messages->markRead($thread, 'customer');
        }

        return $this->success([
            'stay' => [
                'id' => $stay->id,
                'slug' => $stay->slug,
                'name' => $stay->tr('name'),
                'cover_image' => $stay->coverUrl(),
                'province' => $stay->tr('province'),
                'host_name' => $confirmed || $stay->public_phone ? $stay->host_name : null,
            ],
            'contact' => StayPresenter::contact($stay, $confirmed),
            'messages' => $items,
            'max_length' => StayMessageService::MAX_LENGTH,
        ]);
    }

    public function sendMessage(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.StayMessageService::MAX_LENGTH],
            'booking_ref' => ['nullable', 'string', 'max:40'],
        ], ['body.required' => 'กรุณาพิมพ์ข้อความ']);

        $stay = Stay::where('slug', $slug)->where('status', '!=', Stay::STATUS_DRAFT)->firstOrFail();
        $user = $request->user();

        $booking = filled($data['booking_ref'] ?? null)
            ? StayBooking::where('ref', $data['booking_ref'])->where('stay_id', $stay->id)->where('user_id', $user->id)->first()
            : null;
        // ไม่ระบุใบ — ผูกกับใบล่าสุดที่ยังไม่จบของที่พักนี้ ให้เจ้าของรู้ว่าแขกคนไหน
        $booking ??= StayBooking::where('stay_id', $stay->id)->where('user_id', $user->id)
            ->whereIn('status', [StayBooking::STATUS_REQUESTED, StayBooking::STATUS_AWAITING_PAYMENT, StayBooking::STATUS_PAYMENT_REVIEW, StayBooking::STATUS_CONFIRMED])
            ->latest('id')->first();

        $thread = $this->messages->threadFor($user, $stay);
        $thread->setRelation('stay', $stay);

        try {
            $message = $this->messages->post($thread, StayMessage::ROLE_CUSTOMER, $data['body'], $user, $booking);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(StayMessageService::presentMessage($message, $thread, 'customer'), 'ส่งข้อความแล้ว', 201);
    }

    public function payment(Request $request, string $ref): JsonResponse
    {
        $booking = $this->own($request, $ref);
        if (! $booking->canPay()) {
            return $this->error('ใบจองนี้ไม่ได้รอชำระเงิน', 422);
        }

        return $this->success($this->bookings->paymentInfo($booking));
    }

    /**
     * POST /stay-bookings/{ref}/beam — ออก QR / ลิงก์จ่ายผ่าน Beam
     *
     * ผลเหมือน /payments/beam/charge ทุกตัวอักษร (client poll ต่อที่ /payments/beam/{id})
     * ผู้ยืนยันใบจองคือ webhook ไม่ใช่ endpoint นี้
     */
    public function beamCharge(Request $request, string $ref, BeamPaymentService $beam): JsonResponse
    {
        $validated = $request->validate([
            'payment_method_type' => ['nullable', 'string', 'max:40'],
            'device_type' => ['nullable', 'in:IOS,ANDROID,ios,android'],
        ]);

        if (! $beam->enabled()) {
            return $this->error('ระบบชำระเงินอัตโนมัติยังไม่เปิดใช้งาน กรุณาโอนและแนบสลิปตามปกติ', 503);
        }

        $booking = $this->own($request, $ref);

        try {
            $payment = $beam->startStayCharge($booking, $validated['payment_method_type'] ?? 'QR_PROMPT_PAY', [
                'device_type' => $validated['device_type'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        } catch (PaymentNotAvailableException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (BeamException $e) {
            Log::error('Beam stay charge could not be created', [
                'stay_ref' => $booking->ref,
                'error' => $e->getMessage(),
            ]);

            return $this->error('ระบบชำระเงินขัดข้องชั่วคราว กรุณาโอนและแนบสลิปแทน', 502);
        }

        return $this->success($payment->toClientArray(), 'สร้างรายการชำระเงินสำเร็จ', 201);
    }

    public function uploadSlip(Request $request, string $ref): JsonResponse
    {
        $request->validate([
            'slip_image' => ['required', 'image', 'max:10240'],
        ], ['slip_image.required' => 'กรุณาแนบสลิปการโอน']);

        $booking = $this->own($request, $ref);

        try {
            $booking = $this->bookings->submitSlip($booking, $request->file('slip_image'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $booking->load(['stay', 'review', 'tripBooking']);

        return $this->success(
            StayPresenter::booking($booking),
            $booking->status === StayBooking::STATUS_CONFIRMED
                ? 'ชำระเงินเรียบร้อย ยืนยันที่พักแล้ว 🎉'
                : 'ได้รับสลิปแล้ว ทีมงานจะตรวจและยืนยันให้เร็วที่สุดครับ',
        );
    }

    public function cancelPreview(Request $request, string $ref): JsonResponse
    {
        $booking = $this->own($request, $ref);

        return $this->success($this->bookings->cancellationPreview($booking) + ['can_cancel' => $booking->canCancel()]);
    }

    public function cancel(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:300'],
            'refund_account' => ['nullable', 'array'],
            'refund_account.bank' => ['nullable', 'string', 'max:60'],
            'refund_account.number' => ['nullable', 'string', 'max:30'],
            'refund_account.name' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $booking = $this->bookings->cancelByCustomer($this->own($request, $ref), $data['reason'] ?? null, $data['refund_account'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $booking->load(['stay', 'review', 'tripBooking']);

        return $this->success(StayPresenter::booking($booking), 'ยกเลิกการจองแล้ว');
    }

    public function refundAccount(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate([
            'bank' => ['required', 'string', 'max:60'],
            'number' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
        ]);

        try {
            $booking = $this->bookings->updateRefundAccount($this->own($request, $ref), $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $booking->load(['stay', 'review', 'tripBooking']);

        return $this->success(StayPresenter::booking($booking), 'บันทึกบัญชีรับเงินคืนแล้ว');
    }

    public function review(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->bookings->review($this->own($request, $ref), (int) $data['rating'], $data['comment'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $booking = $this->own($request, $ref);

        return $this->success(StayPresenter::booking($booking), 'ขอบคุณสำหรับรีวิวครับ 🙏');
    }

    // ── ภายใน ──────────────────────────────────────────────────────

    /** @return array<int, true> id ที่พักที่ผู้ใช้ (ถ้าล็อกอิน) กดหัวใจไว้ */
    private function savedIds(Request $request): array
    {
        $user = $request->user() ?? $request->user('sanctum');
        if (! $user) {
            return [];
        }

        return SavedStay::where('user_id', $user->id)->pluck('stay_id')->flip()->map(fn () => true)->all();
    }

    private function own(Request $request, string $ref): StayBooking
    {
        return StayBooking::with(['stay', 'review', 'tripBooking', 'bookingRooms.room'])
            ->where('ref', $ref)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function validateBookingInput(Request $request, bool $forQuote = false): array
    {
        $req = $forQuote ? 'nullable' : 'required';

        return $request->validate([
            'room_type_id' => ['required', 'integer'],
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'units' => ['nullable', 'integer', 'min:1', 'max:'.config('stays.max_units', 10)],
            // ห้องที่แตะเลือกบนผัง (ที่พักที่มีผังห้อง) — ห้องแบบเดียวกันทั้งหมด
            'room_ids' => ['nullable', 'array', 'max:'.config('stays.max_units', 10)],
            'room_ids.*' => ['integer', 'distinct'],
            'guests' => ['required', 'integer', 'min:1', 'max:100'],
            'guest_name' => [$req, 'string', 'max:150'],
            'guest_phone' => [$req, 'string', 'max:30', 'regex:/^[0-9+\-\s()]{8,30}$/'],
            'guest_email' => ['nullable', 'email', 'max:150'],
            'note' => ['nullable', 'string', 'max:1000'],
            'experiences' => ['nullable', 'array', 'max:20'],
            'experiences.*.id' => ['required', 'integer'],
            'experiences.*.people' => ['nullable', 'integer', 'min:1', 'max:50'],
            'trip_booking_ref' => ['nullable', 'string', 'max:40'],
            // รหัสเดิม = คำขอเดิมที่ส่งซ้ำ (เน็ตหลุดก่อนได้คำตอบ) — ได้ใบจองใบเดิมคืน
            'client_request_id' => ClientRequest::RULES,
        ], [
            'check_out.after' => 'วันออกต้องอยู่หลังวันเข้าพัก',
            'guest_phone.regex' => 'เบอร์โทรไม่ถูกต้อง',
            'guest_name.required' => 'กรุณากรอกชื่อผู้เข้าพัก',
            'guest_phone.required' => 'กรุณากรอกเบอร์โทรผู้เข้าพัก',
        ]);
    }

    /** ตัวเลขที่บอกว่าเงินถึงชุมชนจริงเท่าไหร่ — โชว์หัวหน้ารายการที่พัก */
    public static function impact(): array
    {
        return [
            'stays' => Stay::active()->count(),
            'communities' => Stay::active()->whereNotNull('community_name')->distinct()->count('community_name'),
            'paid_to_communities' => round((float) StayPayout::sum('amount'), 2),
            'nights_hosted' => (int) StayBooking::where('status', StayBooking::STATUS_COMPLETED)->sum('nights'),
        ];
    }
}
