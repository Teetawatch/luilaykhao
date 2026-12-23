<?php

namespace App\Services;

use App\Events\ConvoyRoomSignal;
use App\Models\ConvoyMessage;
use App\Models\ConvoyRoomRead;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ห้องสตาฟของขบวน — สตาฟกับคนขับทุกคันคุยกันได้ในห้องเดียว ลูกค้าไม่เห็น
 *
 * เดิมสตาฟต่างคันประสานกันผ่านกลุ่ม LINE ที่ตั้งเองทุกทริป ข้อความ "คันสามแวะปั๊ม"
 * จมอยู่ใต้รูปและสติกเกอร์ ห้องนี้จึงเน้นของที่ต้องเห็นเร็ว:
 * - ปุ่มสถานะกดครั้งเดียว (ออกแล้ว / แวะพัก / รถติด / รถมีปัญหา …) ไม่ต้องพิมพ์ระหว่างรถวิ่ง
 * - ข้อความเสียงแบบกดค้างพูด (ไฟล์เดียวกับเสียงในแชท) ไม่เล่นเองเด็ดขาด — คนฟังกดเล่นเอง
 * - ระบบโพสต์เองเมื่อทุกคันออกแล้ว / ครบทุกคันที่จุดรวม / SOS หรือแจ้งเหตุของคันอื่น
 *
 * ห้องของขบวน = ข้อความของทุกคันในขบวนรวมกัน (ผูกกับคันของคนส่ง) คันเข้า/ออกจาก
 * ขบวนจึงไม่ต้องย้ายข้อมูล หายไปพร้อมห้องแชทหลังจบทริป (PurgeEndedTripChatsJob)
 */
class ConvoyRoomService
{
    /**
     * ปุ่มสถานะ — ข้อความภาษาไทยอย่างเดียวเหมือนหน้าสตาฟทั้งหมด
     * urgent = push แบบไม่ยุบรวมกับข้อความอื่น
     */
    public const STATUSES = [
        'departed' => ['label' => 'ออกเดินทางแล้ว', 'emoji' => '🚐', 'urgent' => false],
        'all_aboard' => ['label' => 'คนครบ ขึ้นรถแล้ว', 'emoji' => '✅', 'urgent' => false],
        'rest_stop' => ['label' => 'แวะพัก', 'emoji' => '☕', 'urgent' => false],
        'fuel' => ['label' => 'เติมน้ำมัน', 'emoji' => '⛽', 'urgent' => false],
        'traffic' => ['label' => 'รถติด ช้ากว่าแผน', 'emoji' => '🐢', 'urgent' => false],
        'waiting' => ['label' => 'จอดรอคันหลังอยู่', 'emoji' => '⏳', 'urgent' => false],
        'at_stop' => ['label' => 'ถึงจุดรวมแล้ว', 'emoji' => '📍', 'urgent' => false],
        'problem' => ['label' => 'รถมีปัญหา ต้องการคนช่วย', 'emoji' => '⚠️', 'urgent' => true],
    ];

    public const PAGE_SIZE = 40;

    public function __construct(
        private ConvoyService $convoys,
        private FcmService $fcm,
    ) {}

    /** รายการปุ่มสถานะสำหรับแอป */
    public function statusOptions(): array
    {
        return collect(self::STATUSES)
            ->map(fn (array $s, string $code) => ['code' => $code, 'label' => $s['label'], 'emoji' => $s['emoji'], 'urgent' => $s['urgent']])
            ->values()
            ->all();
    }

    /**
     * ข้อความของห้อง — เปิดครั้งแรกได้ชุดล่าสุด เลื่อนขึ้นส่ง before_id ดึงของใหม่ส่ง after_id
     *
     * @return array{messages: array<int, array<string, mixed>>, has_more: bool}
     */
    public function messages(TripSchedule $schedule, User $viewer, int $beforeId = 0, int $afterId = 0): array
    {
        $vans = $this->convoys->vans($schedule);

        $query = ConvoyMessage::query()
            ->whereIn('schedule_id', $vans->pluck('id'))
            ->with('user:id,name,nickname,avatar');

        if ($afterId > 0) {
            $rows = $query->where('id', '>', $afterId)->orderBy('id')->limit(self::PAGE_SIZE + 1)->get();
            $hasMore = $rows->count() > self::PAGE_SIZE;
            $rows = $rows->take(self::PAGE_SIZE);
        } else {
            if ($beforeId > 0) {
                $query->where('id', '<', $beforeId);
            }
            $rows = $query->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();
            $hasMore = $rows->count() > self::PAGE_SIZE;
            $rows = $rows->take(self::PAGE_SIZE)->reverse()->values();
        }

        return [
            'messages' => $rows->map(fn (ConvoyMessage $m) => $this->present($m, $vans, (int) $viewer->id))->values()->all(),
            'has_more' => $hasMore,
        ];
    }

    /**
     * โพสต์จากคน — ตัวอักษร / ปุ่มสถานะ / เสียง อย่างใดอย่างหนึ่ง
     * คนที่ไม่ได้อยู่คันไหน (ออฟฟิศ) โพสต์ในนามรอบที่เปิดดูอยู่ และขึ้นป้าย "ออฟฟิศ"
     */
    public function post(
        TripSchedule $schedule,
        User $sender,
        ?string $body,
        ?string $statusCode = null,
        ?UploadedFile $audio = null,
        ?int $audioDurationMs = null,
        ?float $latitude = null,
        ?float $longitude = null,
    ): ConvoyMessage {
        $vans = $this->convoys->vans($schedule);
        $van = $this->convoys->vanFor($vans, $sender);
        $body = $body !== null ? trim($body) : null;

        if ($statusCode !== null && ! isset(self::STATUSES[$statusCode])) {
            throw new \InvalidArgumentException('ไม่รู้จักสถานะนี้');
        }

        $kind = match (true) {
            $audio !== null => ConvoyMessage::KIND_VOICE,
            $statusCode !== null => ConvoyMessage::KIND_STATUS,
            default => ConvoyMessage::KIND_TEXT,
        };

        if ($kind === ConvoyMessage::KIND_TEXT && ($body === null || $body === '')) {
            throw new \InvalidArgumentException('พิมพ์ข้อความก่อนส่ง');
        }

        $audioPath = $audio?->store('chat/convoy/audio/'.date('Y/m'), MediaDisk::name());

        $message = ConvoyMessage::create([
            'schedule_id' => $van?->id ?? $schedule->id,
            'user_id' => $sender->id,
            'kind' => $kind,
            'status_code' => $kind === ConvoyMessage::KIND_STATUS ? $statusCode : null,
            'body' => $kind === ConvoyMessage::KIND_VOICE ? null : ($body !== '' ? $body : null),
            'audio_path' => $audioPath,
            'audio_duration_ms' => $audioPath ? $audioDurationMs : null,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'meta' => $van === null ? ['office' => true] : null,
        ]);

        $message->setRelation('user', $sender);
        $this->markRead($schedule, $sender, (int) $message->id);
        $this->deliver($message, $vans, $sender);

        return $message;
    }

    /**
     * ระบบโพสต์เอง — [key] กันซ้ำทั้งขบวน (เช่น "ทุกคันออกแล้ว" ครั้งเดียวต่อวัน)
     * คืน null เมื่อเคยโพสต์ key นี้ไปแล้ว
     */
    public function postSystem(TripSchedule $schedule, string $key, string $body, array $meta = [], bool $push = true): ?ConvoyMessage
    {
        $vans = $this->convoys->vans($schedule);

        if (ConvoyMessage::whereIn('schedule_id', $vans->pluck('id'))->where('system_key', $key)->exists()) {
            return null;
        }

        $message = ConvoyMessage::create([
            'schedule_id' => $schedule->id,
            'user_id' => null,
            'kind' => ConvoyMessage::KIND_SYSTEM,
            'body' => $body,
            'system_key' => $key,
            'meta' => $meta ?: null,
        ]);

        $this->deliver($message, $vans, null, $push);

        return $message;
    }

    /** บันทึกประกาศของหัวหน้าทริปไว้ในห้อง ให้สตาฟทุกคันเห็นว่าลูกค้าได้รับข้อความอะไรไป */
    public function postBroadcastRecord(TripSchedule $schedule, User $sender, string $title, string $body, array $meta): ConvoyMessage
    {
        $vans = $this->convoys->vans($schedule);
        $van = $this->convoys->vanFor($vans, $sender);

        $message = ConvoyMessage::create([
            'schedule_id' => $van?->id ?? $schedule->id,
            'user_id' => $sender->id,
            'kind' => ConvoyMessage::KIND_BROADCAST,
            'body' => trim($title."\n".$body),
            'meta' => $meta + ($van === null ? ['office' => true] : []),
        ]);

        $message->setRelation('user', $sender);
        $this->markRead($schedule, $sender, (int) $message->id);
        // ไม่ push ซ้ำ — สตาฟได้ push ของประกาศเองแล้วถ้าอยู่ในห้องลูกค้า และเห็นในห้องนี้
        $this->deliver($message, $vans, $sender, push: false);

        return $message;
    }

    public function markRead(TripSchedule $schedule, User $user, ?int $messageId = null): int
    {
        if (! $schedule->departure_date) {
            return 0;
        }

        $vans = $this->convoys->vans($schedule);
        $latest = (int) ConvoyMessage::whereIn('schedule_id', $vans->pluck('id'))->max('id');
        $target = $messageId !== null ? min($messageId, $latest) : $latest;

        $read = ConvoyRoomRead::firstOrNew([
            'user_id' => $user->id,
            'trip_id' => $schedule->trip_id,
            'departure_date' => $schedule->departure_date->toDateString(),
        ]);

        if ((int) $read->last_read_id < $target) {
            $read->last_read_id = $target;
            $read->save();
        }

        return (int) $read->last_read_id;
    }

    public function lastReadId(TripSchedule $schedule, User $user): int
    {
        if (! $schedule->departure_date) {
            return 0;
        }

        return (int) ConvoyRoomRead::query()
            ->where('user_id', $user->id)
            ->where('trip_id', $schedule->trip_id)
            ->whereDate('departure_date', $schedule->departure_date->toDateString())
            ->value('last_read_id');
    }

    /** ข้อความที่ยังไม่อ่าน (ไม่นับของตัวเอง) — ใช้เป็นป้ายแดงบนเมนูการ์ดขบวน */
    public function unreadCount(TripSchedule $schedule, User $user, ?Collection $vans = null): int
    {
        $vans ??= $this->convoys->vans($schedule);
        if ($vans->count() < 2) {
            return 0;
        }

        return ConvoyMessage::query()
            ->whereIn('schedule_id', $vans->pluck('id'))
            ->where('id', '>', $this->lastReadId($schedule, $user))
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->count();
    }

    /** @return array<string, mixed> */
    public function present(ConvoyMessage $message, Collection $vans, ?int $viewerId = null): array
    {
        $status = $message->status_code ? (self::STATUSES[$message->status_code] ?? null) : null;
        $user = $message->user;

        return [
            'id' => $message->id,
            'kind' => $message->kind,
            'schedule_id' => (int) $message->schedule_id,
            'position' => ($message->meta['office'] ?? false) ? null : $this->convoys->positionOf($vans, (int) $message->schedule_id),
            'is_office' => (bool) ($message->meta['office'] ?? false),
            'status_code' => $message->status_code,
            'status_label' => $status['label'] ?? null,
            'status_emoji' => $status['emoji'] ?? null,
            'urgent' => (bool) ($status['urgent'] ?? ($message->meta['urgent'] ?? false)),
            'body' => $message->body,
            'audio_url' => $message->audio_url,
            'audio_duration_ms' => $message->audio_duration_ms,
            'latitude' => $message->latitude,
            'longitude' => $message->longitude,
            'meta' => $message->meta ? collect($message->meta)->except('office')->all() : null,
            'is_mine' => $viewerId !== null && (int) $message->user_id === $viewerId,
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'nickname' => $user->nickname,
                'avatar_url' => $user->avatar_url,
            ] : null,
            'created_at' => $message->created_at?->toISOString(),
        ];
    }

    /**
     * ลบห้องของรอบที่จบแล้วพร้อมไฟล์เสียง — เรียกจาก PurgeEndedTripChatsJob
     *
     * @param  array<int, int>  $scheduleIds
     * @return int จำนวนไฟล์ที่ลบ
     */
    public function purge(array $scheduleIds): int
    {
        $paths = ConvoyMessage::whereIn('schedule_id', $scheduleIds)
            ->whereNotNull('audio_path')
            ->pluck('audio_path')
            ->filter(fn ($p) => is_string($p) && str_starts_with($p, 'chat/'))
            ->values();

        try {
            if ($paths->isNotEmpty()) {
                Storage::disk(MediaDisk::name())->delete($paths->all());
            }
        } catch (\Throwable $e) {
            Log::warning('ConvoyRoomService: ลบไฟล์เสียงของห้องขบวนไม่สำเร็จ', ['error' => $e->getMessage()]);
        }

        ConvoyMessage::whereIn('schedule_id', $scheduleIds)->delete();

        return $paths->count();
    }

    /** ส่งเรียลไทม์เข้าช่องทุกคัน + push ถึงทีมงานทุกคันยกเว้นคนส่ง */
    private function deliver(ConvoyMessage $message, Collection $vans, ?User $sender, bool $push = true): void
    {
        $ids = $vans->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        try {
            broadcast(new ConvoyRoomSignal($ids, ConvoyRoomSignal::MESSAGE, [
                'message' => $this->present($message, $vans),
            ]));
        } catch (\Throwable $e) {
            Log::warning('ConvoyRoomService: broadcast failed', ['error' => $e->getMessage()]);
        }

        if ($push) {
            $this->notify($message, $vans, $sender);
        }
    }

    private function notify(ConvoyMessage $message, Collection $vans, ?User $sender): void
    {
        $crew = $this->convoys->crewMap($vans);
        if ($sender) {
            $crew->forget((int) $sender->id);
        }
        if ($crew->isEmpty()) {
            return;
        }

        $first = $vans->first();
        $tripTitle = $first?->trip?->title ?? 'ทริป';
        $position = ($message->meta['office'] ?? false) ? null : $this->convoys->positionOf($vans, (int) $message->schedule_id);
        $status = $message->status_code ? (self::STATUSES[$message->status_code] ?? null) : null;
        $urgent = (bool) ($status['urgent'] ?? ($message->meta['urgent'] ?? false));

        $who = $sender ? ($sender->nickname ?: ($sender->name ?: 'ทีมงาน')) : null;
        $from = match (true) {
            $sender === null => 'ระบบ',
            $position !== null => "{$who} (คัน {$position})",
            default => "{$who} (ออฟฟิศ)",
        };

        $text = match ($message->kind) {
            ConvoyMessage::KIND_STATUS => trim(($status['emoji'] ?? '').' '.($status['label'] ?? '')),
            ConvoyMessage::KIND_VOICE => \App\Models\ChatMessage::audioPreview($message->audio_duration_ms),
            default => Str::limit((string) $message->body, 140),
        };

        $title = $urgent ? '⚠️ ห้องสตาฟขบวน — ด่วน' : '🚐 ห้องสตาฟขบวน';
        $body = $message->kind === ConvoyMessage::KIND_SYSTEM ? $text : "{$from}: {$text}";
        $tag = 'convoy-'.($first?->trip_id ?? 0).'-'.($first?->departure_date?->toDateString() ?? '');

        foreach ($crew as $userId => $vanId) {
            try {
                $this->fcm->sendToUser((int) $userId, $title, $body.' · '.$tripTitle, [
                    'type' => 'convoy_message',
                    'route' => 'convoy_room',
                    'schedule_id' => (string) $vanId,
                    'message_id' => (string) $message->id,
                    'trip_title' => (string) $tripTitle,
                    'tag' => $tag,
                ], $urgent ? [] : ['tag' => $tag, 'thread' => $tag]);
            } catch (\Throwable $e) {
                Log::warning('ConvoyRoomService: push failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        }
    }
}
