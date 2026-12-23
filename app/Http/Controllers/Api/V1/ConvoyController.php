<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\TripSchedule;
use App\Services\AnnouncementService;
use App\Services\ConvoyBoardService;
use App\Services\ConvoyRoomService;
use App\Services\ConvoyService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * การ์ดขบวนรถ — ใช้ร่วมกันทั้งแอดมิน (SPA) แอปลูกค้าในโหมดสตาฟ และแอปคนขับ
 * สิทธิ์ตัดสินใน ConvoyService (ดูได้: ทีมของคันไหนก็ได้ในขบวน, แก้ได้: ออฟฟิศ
 * หรือหัวหน้าทริป, ตั้งหัวหน้า: ออฟฟิศเท่านั้น)
 */
class ConvoyController extends Controller
{
    use ApiResponse;

    public function __construct(
        private ConvoyService $convoys,
        private ConvoyRoomService $room,
        private ConvoyBoardService $board,
    ) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canView($schedule, $request->user())) {
            return $this->error('ดูการ์ดขบวนได้เฉพาะทีมงานของรถในขบวนนี้', 403);
        }

        return $this->success($this->convoys->staffCard($schedule, $request->user()));
    }

    public function order(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canEdit($schedule, $request->user())) {
            return $this->error('จัดลำดับคันได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $validated = $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1'],
            'schedule_ids.*' => ['integer'],
        ]);

        try {
            $this->convoys->setOrder($schedule, $validated['schedule_ids']);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->convoys->staffCard($schedule, $request->user()), 'จัดลำดับคันแล้ว');
    }

    public function lead(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canSetLead($request->user())) {
            return $this->error('ตั้งหัวหน้าทริปได้เฉพาะแอดมิน', 403);
        }

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer'],
        ]);

        try {
            $this->convoys->setLead($schedule, isset($validated['user_id']) ? (int) $validated['user_id'] : null);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->convoys->staffCard($schedule, $request->user()),
            isset($validated['user_id']) ? 'ตั้งหัวหน้าทริปแล้ว' : 'ล้างหัวหน้าทริปแล้ว',
        );
    }

    public function storeStop(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canEdit($schedule, $request->user())) {
            return $this->error('เพิ่มจุดรวมขบวนได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $this->convoys->createStop($schedule, $this->validateStop($request), $request->user());

        return $this->success($this->convoys->staffCard($schedule, $request->user()), 'เพิ่มจุดรวมขบวนแล้ว', 201);
    }

    public function updateStop(Request $request, int $id, int $stopId): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canEdit($schedule, $request->user())) {
            return $this->error('แก้จุดรวมขบวนได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $stop = $this->convoys->findStop($schedule, $stopId);
        if (! $stop) {
            return $this->error('ไม่พบจุดรวมขบวนนี้', 404);
        }

        $stop->update($this->validateStop($request));

        return $this->success($this->convoys->staffCard($schedule, $request->user()), 'แก้จุดรวมขบวนแล้ว');
    }

    public function destroyStop(Request $request, int $id, int $stopId): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canEdit($schedule, $request->user())) {
            return $this->error('ลบจุดรวมขบวนได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $stop = $this->convoys->findStop($schedule, $stopId);
        if (! $stop) {
            return $this->error('ไม่พบจุดรวมขบวนนี้', 404);
        }

        $stop->delete();

        return $this->success($this->convoys->staffCard($schedule, $request->user()), 'ลบจุดรวมขบวนแล้ว');
    }

    // ── ห้องสตาฟของขบวน (เฟส 2) ────────────────────────────────────────────

    public function room(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);
        $user = $request->user();

        if (! $this->convoys->canView($schedule, $user)) {
            return $this->error('ห้องสตาฟของขบวนเปิดได้เฉพาะทีมงานของรถในขบวนนี้', 403);
        }

        $page = $this->room->messages(
            $schedule,
            $user,
            (int) $request->query('before_id', 0),
            (int) $request->query('after_id', 0),
        );

        return $this->success($page + [
            'statuses' => $this->room->statusOptions(),
            'last_read_id' => $this->room->lastReadId($schedule, $user),
            'can_broadcast' => $this->convoys->canEdit($schedule, $user),
            'audio_max_seconds' => ChatMessage::AUDIO_MAX_SECONDS,
        ]);
    }

    public function postRoom(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);
        $user = $request->user();

        if (! $this->convoys->canView($schedule, $user)) {
            return $this->error('ห้องสตาฟของขบวนเปิดได้เฉพาะทีมงานของรถในขบวนนี้', 403);
        }

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:1000'],
            'status_code' => ['nullable', 'string', 'in:'.implode(',', array_keys(ConvoyRoomService::STATUSES))],
            'audio' => ['nullable', 'file', 'mimes:'.implode(',', ChatMessage::AUDIO_EXTENSIONS), 'max:'.ChatMessage::AUDIO_MAX_KB],
            'audio_duration_ms' => ['nullable', 'required_with:audio', 'integer', 'min:'.ChatMessage::AUDIO_MIN_MS, 'max:'.((ChatMessage::AUDIO_MAX_SECONDS + 5) * 1000)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ], [
            'status_code.in' => 'ไม่รู้จักสถานะนี้',
            'audio.mimes' => 'ไฟล์เสียงไม่รองรับ',
        ]);

        try {
            $message = $this->room->post(
                $schedule,
                $user,
                $validated['body'] ?? null,
                $validated['status_code'] ?? null,
                $request->file('audio'),
                isset($validated['audio_duration_ms']) ? (int) $validated['audio_duration_ms'] : null,
                isset($validated['latitude']) ? (float) $validated['latitude'] : null,
                isset($validated['longitude']) ? (float) $validated['longitude'] : null,
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->room->present($message, $this->convoys->vans($schedule), (int) $user->id),
            'ส่งแล้ว',
            201,
        );
    }

    public function readRoom(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::findOrFail($id);
        $user = $request->user();

        if (! $this->convoys->canView($schedule, $user)) {
            return $this->error('ห้องสตาฟของขบวนเปิดได้เฉพาะทีมงานของรถในขบวนนี้', 403);
        }

        $messageId = $request->input('message_id');

        return $this->success([
            'last_read_id' => $this->room->markRead($schedule, $user, $messageId !== null ? (int) $messageId : null),
        ]);
    }

    // ── กระดานขบวน (เฟส 3) ─────────────────────────────────────────────────

    public function board(Request $request, int $id): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);

        if (! $this->convoys->canView($schedule, $request->user())) {
            return $this->error('ดูกระดานขบวนได้เฉพาะทีมงานของรถในขบวนนี้', 403);
        }

        return $this->success($this->board->board($schedule, $request->user()));
    }

    public function arrive(Request $request, int $id, int $stopId): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);
        $user = $request->user();

        if (! $this->convoys->canView($schedule, $user)) {
            return $this->error('ดูกระดานขบวนได้เฉพาะทีมงานของรถในขบวนนี้', 403);
        }

        $stop = $this->convoys->findStop($schedule, $stopId);
        if (! $stop) {
            return $this->error('ไม่พบจุดรวมขบวนนี้', 404);
        }

        $validated = $request->validate([
            'schedule_id' => ['nullable', 'integer'],
            'arrived' => ['nullable', 'boolean'],
        ]);

        try {
            $this->board->markArrival(
                $schedule,
                $user,
                $stop,
                isset($validated['schedule_id']) ? (int) $validated['schedule_id'] : null,
                $request->boolean('arrived', true),
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->board->board($schedule, $user),
            $request->boolean('arrived', true) ? 'บันทึกว่าถึงจุดรวมแล้ว' : 'ยกเลิกแล้ว',
        );
    }

    // ── หัวหน้าทริปสั่งครั้งเดียวทุกคัน (เฟส 5) ──────────────────────────────

    /**
     * ประกาศถึงลูกค้าทุกคันในครั้งเดียว — โพสต์เป็นประกาศของแต่ละคัน (ลูกค้าได้ push
     * ตามปกติ คนละหนึ่งครั้ง) และเก็บสำเนาไว้ในห้องสตาฟให้ทุกคันเห็นว่าประกาศอะไรไป
     */
    public function broadcast(Request $request, int $id, AnnouncementService $announcements): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);
        $user = $request->user();
        $vans = $this->convoys->vans($schedule);

        if (! $this->convoys->canEdit($schedule, $user, $vans)) {
            return $this->error('ประกาศถึงทุกคันได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'in:'.implode(',', AnnouncementService::CATEGORIES)],
        ], [
            'title.required' => 'ใส่หัวข้อประกาศ',
            'body.required' => 'ใส่ข้อความประกาศ',
        ]);

        $category = $validated['category'] ?? 'general';
        foreach ($vans as $van) {
            $announcements->post($van, $user, $category, $validated['title'], $validated['body']);
        }

        $this->room->postBroadcastRecord($schedule, $user, trim($validated['title']), trim($validated['body']), [
            'category' => $category,
            'vans' => $vans->count(),
        ]);

        return $this->success(['vans' => $vans->count()], "ประกาศถึงลูกค้าทั้ง {$vans->count()} คันแล้ว");
    }

    /** ติ๊กกำหนดการรายการเดียวกันให้ทุกคันพร้อมกัน — หัวหน้าทริป/ออฟฟิศ */
    public function reach(Request $request, int $id, int $itemId): JsonResponse
    {
        $schedule = TripSchedule::with('trip')->findOrFail($id);
        $user = $request->user();

        if (! $this->convoys->canEdit($schedule, $user)) {
            return $this->error('ติ๊กกำหนดการทุกคันได้เฉพาะหัวหน้าทริปหรือแอดมิน', 403);
        }

        $reached = $request->boolean('reached', true);
        $count = $this->board->reachEverywhere($schedule, $user, $itemId, $reached);

        return $this->success(
            $this->board->board($schedule, $user),
            $reached ? "เช็คอินจุดนี้ให้ {$count} คันแล้ว" : "ยกเลิกเช็คอิน {$count} คันแล้ว",
        );
    }

    private function validateStop(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'time' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'stop_date' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
            'map_url' => ['nullable', 'url', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ], [
            'title.required' => 'กรุณาใส่ชื่อจุดรวมขบวน',
            'time.regex' => 'เวลาต้องเป็นรูปแบบ 08:30',
            'map_url.url' => 'ลิงก์แผนที่ไม่ถูกต้อง',
        ]);

        return [
            'title' => trim($validated['title']),
            'time' => $validated['time'] ?? null,
            'stop_date' => $validated['stop_date'] ?? null,
            'note' => isset($validated['note']) ? trim($validated['note']) : null,
            'map_url' => $validated['map_url'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
        ];
    }
}
