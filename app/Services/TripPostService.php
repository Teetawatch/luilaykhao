<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\SmartNotification;
use App\Models\Trip;
use App\Models\TripPost;
use App\Models\TripPostComment;
use App\Models\TripPostLike;
use App\Models\TripPostReport;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\MediaDisk;
use App\Support\SiteSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ฟีดรูปหลังทริป (community feed) — โพสต์สาธารณะต่อทริปจากลูกค้าที่เดินทางจริง
 * โพสต์ขึ้นฟีดทันที (ไม่ต้องรออนุมัติ) แอดมินซ่อน/ลบภายหลังได้
 * และซ่อนอัตโนมัติเมื่อถูก report ครบ AUTO_HIDE_REPORTS ครั้ง
 */
class TripPostService
{
    /** โพสต์สั้น (moment) */
    public const MAX_PHOTOS = 6;

    /** เรื่องเล่า (story) */
    public const MAX_STORY_PHOTOS = 20;

    public const TITLE_MIN_CHARS = 4;

    public const TITLE_MAX_CHARS = 150;

    public const STORY_MAX_BLOCKS = 80;

    public const STORY_BLOCK_MAX_CHARS = 4000;

    public const STORY_MIN_CHARS = 50;

    public const STORY_MAX_CHARS = 20000;

    public const PHOTO_CAPTION_MAX_CHARS = 200;

    public const PLACE_MAX_CHARS = 120;

    /** พาร์ทเนอร์/ครีเอเตอร์ที่ได้รับอนุมัติ: เล่าทริปที่เปิดขายได้ทุกทริป */
    public const ANY_TRIP_LIMIT = 300;

    /**
     * โพสต์ได้ถ้าเคยเดินทางทริปนี้จริง: มี booking confirmed
     * (เป็นเจ้าของ หรือสมาชิก active) บนรอบที่ออกเดินทางไปแล้ว
     * หรือเป็นพาร์ทเนอร์/ครีเอเตอร์ที่ active อยู่ ซึ่งเล่าทริปที่เปิดขายได้ทุกทริป
     * (เจ้าของ 2026-12-18: คนที่อยากเล่าแต่ยังไม่เคยไปกับเราก็เล่าได้)
     */
    public function canPost(User $user, Trip $trip): bool
    {
        if ($trip->status === 'active' && $this->canPostAnyTrip($user)) {
            return true;
        }

        return Booking::where('status', 'confirmed')
            ->whereHas('schedule', function ($q) use ($trip) {
                $q->where('trip_id', $trip->id)
                    // รอบที่ยกเลิก (เช่น เลื่อนเพราะน้ำป่า) ไม่มีใครได้ไปจริง
                    ->where('status', '!=', 'cancelled')
                    ->whereDate('departure_date', '<=', now('Asia/Bangkok')->toDateString());
            })
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereHas('members', fn ($m) => $m
                        ->where('user_id', $user->id)
                        ->where('status', 'active'));
            })
            ->exists();
    }

    /**
     * ทริปที่ผู้ใช้โพสต์ได้ (กติกาเดียวกับ [canPost]) — ให้ปุ่ม "+" บนฟีดรวม
     * เลือกทริปก่อนเปิดหน้าเขียนโพสต์ เรียงจากทริปที่เพิ่งไปล่าสุด
     *
     * @return list<array<string, mixed>>
     */
    /**
     * พาร์ทเนอร์/ครีเอเตอร์ที่ active (กติกาเดียวกับป้ายโค้ดบนโพสต์) — ไม่ต้องเคยเดินทาง
     * ทีมงานอนุมัติพาร์ทเนอร์แล้ว หรือสมัครครีเอเตอร์แล้วและโครงการยังเปิดอยู่
     */
    public function canPostAnyTrip(User $user): bool
    {
        return $this->creatorCode($user) !== null;
    }

    public function postableTrips(User $user, int $limit = 50): array
    {
        $rows = TripSchedule::query()
            ->select('trip_id')
            ->selectRaw('MAX(departure_date) as last_departure')
            ->where('status', '!=', 'cancelled')
            ->whereDate('departure_date', '<=', now('Asia/Bangkok')->toDateString())
            ->whereHas('bookings', function ($q) use ($user) {
                $q->where('status', 'confirmed')
                    ->where(function ($q) use ($user) {
                        $q->where('user_id', $user->id)
                            ->orWhereHas('members', fn ($m) => $m
                                ->where('user_id', $user->id)
                                ->where('status', 'active'));
                    });
            })
            ->groupBy('trip_id')
            ->orderByDesc('last_departure')
            ->limit($limit)
            ->get();

        // พาร์ทเนอร์/ครีเอเตอร์: ต่อท้ายด้วยทริปที่เปิดขายอยู่ที่ยังไม่เคยไป (คนดูเยอะก่อน)
        // แถวที่ไม่ได้ไปมี last_travelled_on = null — แอปรุ่นที่ออกไปแล้วข้ามบรรทัดวันที่ให้เอง
        if ($this->canPostAnyTrip($user)) {
            $others = Trip::query()
                ->where('status', 'active')
                ->whereNotIn('id', $rows->pluck('trip_id'))
                ->orderByDesc('views_count')
                ->orderByDesc('id')
                ->limit(self::ANY_TRIP_LIMIT)
                ->pluck('id');

            $rows = $rows->concat($others->map(fn ($id) => (object) ['trip_id' => $id, 'last_departure' => null]));
        }

        if ($rows->isEmpty()) {
            return [];
        }

        $trips = Trip::whereIn('id', $rows->pluck('trip_id'))->get()->keyBy('id');
        $postCounts = TripPost::where('user_id', $user->id)
            ->whereIn('trip_id', $rows->pluck('trip_id'))
            ->selectRaw('trip_id, COUNT(*) as aggregate')
            ->groupBy('trip_id')
            ->pluck('aggregate', 'trip_id');

        return $rows
            ->map(function ($row) use ($trips, $postCounts) {
                $trip = $trips->get($row->trip_id);
                if (! $trip) {
                    return null;
                }

                return [
                    'id' => $trip->id,
                    'slug' => $trip->slug,
                    'title' => $trip->tr('title'),
                    'province' => $trip->province,
                    'image' => $trip->cardImageUrl() ?: $trip->cardImageSource(),
                    'last_travelled_on' => $row->last_departure !== null ? substr((string) $row->last_departure, 0, 10) : null,
                    'my_posts_count' => (int) ($postCounts[$trip->id] ?? 0),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * สร้างโพสต์สั้น (รูป + แคปชัน) — เก็บรูปขึ้น storage (R2) แล้วขึ้นฟีดทันที
     *
     * @param  list<UploadedFile>  $images
     */
    public function create(
        User $user,
        Trip $trip,
        array $images,
        ?string $caption,
        ?int $scheduleId = null,
        ?string $placeName = null,
    ): TripPost {
        if (! $this->canPost($user, $trip)) {
            throw new \Exception('โพสต์ได้เฉพาะผู้ที่เคยเดินทางทริปนี้ หรือครีเอเตอร์ที่ได้รับอนุมัติ');
        }

        if ($images === [] || count($images) > self::MAX_PHOTOS) {
            throw new \Exception('กรุณาแนบรูป 1-'.self::MAX_PHOTOS.' รูป');
        }

        return TripPost::create([
            'trip_id' => $trip->id,
            // ผูกกับรอบที่เดินทางล่าสุดของผู้โพสต์ ถ้าไม่ได้ระบุมา
            'schedule_id' => $scheduleId ?? $this->latestTraveledScheduleId($user, $trip),
            'user_id' => $user->id,
            'kind' => TripPost::KIND_MOMENT,
            'caption' => $caption !== null && trim($caption) !== '' ? trim($caption) : null,
            'photos' => $this->storePhotos($images),
            'place_name' => $this->cleanPlace($placeName),
            'status' => TripPost::STATUS_PUBLISHED,
        ]);
    }

    /**
     * สร้างเรื่องเล่า — หัวข้อ + บล็อกข้อความ/รูปเรียงตามที่ผู้เขียนจัด
     * ตรวจทุกอย่างก่อนอัปโหลดรูป จะได้ไม่มีไฟล์ค้างบน storage เมื่อข้อมูลไม่ผ่าน
     *
     * @param  list<UploadedFile>  $images
     * @param  array<int, mixed>  $blocks  [{type: text, text} | {type: photo, photo: index, caption?}]
     */
    public function createStory(
        User $user,
        Trip $trip,
        array $images,
        string $title,
        array $blocks,
        ?int $coverIndex = null,
        ?string $placeName = null,
        ?int $scheduleId = null,
    ): TripPost {
        if (! $this->canPost($user, $trip)) {
            throw new \Exception('โพสต์ได้เฉพาะผู้ที่เคยเดินทางทริปนี้ หรือครีเอเตอร์ที่ได้รับอนุมัติ');
        }

        if ($images === [] || count($images) > self::MAX_STORY_PHOTOS) {
            throw new \Exception('กรุณาแนบรูป 1-'.self::MAX_STORY_PHOTOS.' รูป');
        }

        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        if (mb_strlen($title) < self::TITLE_MIN_CHARS) {
            throw new \Exception('กรุณาตั้งหัวข้อเรื่องเล่าอย่างน้อย '.self::TITLE_MIN_CHARS.' ตัวอักษร');
        }
        if (mb_strlen($title) > self::TITLE_MAX_CHARS) {
            throw new \Exception('หัวข้อยาวเกิน '.self::TITLE_MAX_CHARS.' ตัวอักษร');
        }

        $clean = $this->normalizeBlocks($blocks, count($images));
        $cover = $coverIndex !== null && $coverIndex >= 0 && $coverIndex < count($images) ? $coverIndex : 0;

        return TripPost::create([
            'trip_id' => $trip->id,
            'schedule_id' => $scheduleId ?? $this->latestTraveledScheduleId($user, $trip),
            'user_id' => $user->id,
            'kind' => TripPost::KIND_STORY,
            'title' => $title,
            'blocks' => $clean,
            'photos' => $this->storePhotos($images),
            'cover_index' => $cover,
            'place_name' => $this->cleanPlace($placeName),
            'status' => TripPost::STATUS_PUBLISHED,
        ]);
    }

    /**
     * ทำความสะอาดบล็อกเรื่องเล่า — ตัดช่องว่าง ทิ้งบล็อกว่าง ตรวจความยาว
     * รูปที่อัปโหลดมาแต่ไม่ได้วางในเนื้อหาจะต่อท้ายให้ (ยกเว้นรูปที่ซ้ำ) จะได้ไม่มีรูปหาย
     *
     * @param  array<int, mixed>  $blocks
     * @return list<array<string, mixed>>
     */
    public function normalizeBlocks(array $blocks, int $photoCount): array
    {
        if (count($blocks) > self::STORY_MAX_BLOCKS) {
            throw new \Exception('เรื่องเล่ามีได้ไม่เกิน '.self::STORY_MAX_BLOCKS.' ช่วง');
        }

        $clean = [];
        $used = [];
        $totalChars = 0;

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            if (($block['type'] ?? null) === 'text') {
                $text = str_replace(["\r\n", "\r"], "\n", (string) ($block['text'] ?? ''));
                $text = trim((string) preg_replace("/\n{3,}/u", "\n\n", $text));
                if ($text === '') {
                    continue;
                }
                if (mb_strlen($text) > self::STORY_BLOCK_MAX_CHARS) {
                    throw new \Exception('ย่อหน้ายาวเกิน '.number_format(self::STORY_BLOCK_MAX_CHARS).' ตัวอักษร ลองแบ่งเป็นหลายย่อหน้า');
                }
                $totalChars += mb_strlen($text);
                $clean[] = ['type' => 'text', 'text' => $text];

                continue;
            }

            if (($block['type'] ?? null) === 'photo') {
                $index = filter_var($block['photo'] ?? null, FILTER_VALIDATE_INT);
                if ($index === false || $index < 0 || $index >= $photoCount || isset($used[$index])) {
                    continue;
                }
                $used[$index] = true;
                $caption = trim((string) ($block['caption'] ?? ''));
                $clean[] = array_filter([
                    'type' => 'photo',
                    'photo' => $index,
                    'caption' => $caption !== '' ? mb_substr($caption, 0, self::PHOTO_CAPTION_MAX_CHARS) : null,
                ], fn ($value) => $value !== null);
            }
        }

        if ($totalChars < self::STORY_MIN_CHARS) {
            throw new \Exception('เล่าเรื่องอย่างน้อย '.self::STORY_MIN_CHARS.' ตัวอักษร');
        }
        if ($totalChars > self::STORY_MAX_CHARS) {
            throw new \Exception('เรื่องเล่ายาวเกิน '.number_format(self::STORY_MAX_CHARS).' ตัวอักษร');
        }

        for ($i = 0; $i < $photoCount; $i++) {
            if (! isset($used[$i])) {
                $clean[] = ['type' => 'photo', 'photo' => $i];
            }
        }

        return $clean;
    }

    /**
     * กดไลก์/เลิกไลก์ — คืน true เมื่อผลลัพธ์คือ "ไลก์อยู่"
     * แจ้งเจ้าของโพสต์ผ่าน push เมื่อมีคนอื่นมากดไลก์
     */
    public function toggleLike(User $user, TripPost $post): bool
    {
        $existing = TripPostLike::where('post_id', $post->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            DB::transaction(function () use ($existing, $post) {
                $existing->delete();
                TripPost::whereKey($post->id)->where('likes_count', '>', 0)->decrement('likes_count');
            });

            return false;
        }

        DB::transaction(function () use ($user, $post) {
            TripPostLike::create(['post_id' => $post->id, 'user_id' => $user->id]);
            $post->increment('likes_count');
        });

        if ($post->user_id !== $user->id) {
            $this->notifyOwner(
                $post,
                'trip_post_liked',
                'มีคนถูกใจรูปของคุณ',
                ($user->nickname ?: $user->name).' ถูกใจโพสต์ของคุณในทริป '.$this->tripTitle($post),
            );
        }

        return true;
    }

    /**
     * คอมเมนต์ใต้โพสต์ + แจ้งเจ้าของโพสต์
     */
    public function addComment(User $user, TripPost $post, string $body): TripPostComment
    {
        $body = trim($body);

        if ($body === '') {
            throw new \Exception('กรุณาพิมพ์ข้อความคอมเมนต์');
        }

        $comment = DB::transaction(function () use ($user, $post, $body) {
            $comment = TripPostComment::create([
                'post_id' => $post->id,
                'user_id' => $user->id,
                'body' => $body,
            ]);
            $post->increment('comments_count');

            return $comment;
        });

        if ($post->user_id !== $user->id) {
            $this->notifyOwner(
                $post,
                'trip_post_comment',
                'มีคอมเมนต์ใหม่ในโพสต์ของคุณ',
                ($user->nickname ?: $user->name).': '.mb_strimwidth($body, 0, 80, '…'),
            );
        }

        return $comment;
    }

    /**
     * ลบคอมเมนต์ — เจ้าของคอมเมนต์ เจ้าของโพสต์ หรือแอดมิน
     */
    public function deleteComment(User $user, TripPost $post, int $commentId): void
    {
        $comment = TripPostComment::where('post_id', $post->id)->whereKey($commentId)->first();

        if (! $comment) {
            throw new \Exception('ไม่พบคอมเมนต์');
        }

        $allowed = $comment->user_id === $user->id
            || $post->user_id === $user->id
            || $user->hasAnyRole(['admin', 'operator']);

        if (! $allowed) {
            throw new \Exception('คุณไม่มีสิทธิ์ลบคอมเมนต์นี้');
        }

        DB::transaction(function () use ($comment, $post) {
            $comment->delete();
            TripPost::whereKey($post->id)->where('comments_count', '>', 0)->decrement('comments_count');
        });
    }

    /**
     * ผู้ใช้รายงานโพสต์ — แจ้งแอดมิน และซ่อนอัตโนมัติเมื่อครบเกณฑ์
     */
    public function report(User $user, TripPost $post, ?string $reason = null): void
    {
        $exists = TripPostReport::where('post_id', $post->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($exists) {
            throw new \Exception('คุณรายงานโพสต์นี้ไปแล้ว');
        }

        DB::transaction(function () use ($user, $post, $reason) {
            TripPostReport::create([
                'post_id' => $post->id,
                'user_id' => $user->id,
                'reason' => $reason !== null ? trim($reason) : null,
            ]);
            $post->increment('reports_count');
        });

        $post->refresh();

        if ($post->isPublished() && $post->reports_count >= TripPost::AUTO_HIDE_REPORTS) {
            $this->hide($post);
        }

        $this->notifyAdmins($post, $reason);
    }

    /**
     * แอดมินซ่อนโพสต์ (หรือระบบซ่อนอัตโนมัติจาก report)
     */
    public function hide(TripPost $post, ?int $adminId = null): void
    {
        $post->update([
            'status' => TripPost::STATUS_HIDDEN,
            'hidden_at' => now(),
            'hidden_by' => $adminId,
        ]);

        app(CreatorService::class)->postRemoved($post, 'โพสต์ถูกซ่อน');
    }

    public function unhide(TripPost $post): void
    {
        $post->update([
            'status' => TripPost::STATUS_PUBLISHED,
            'hidden_at' => null,
            'hidden_by' => null,
        ]);

        app(CreatorService::class)->postRestored($post);
    }

    /**
     * payload โพสต์สำหรับ API — ข้อมูลผู้โพสต์ รูป ยอดไลก์/คอมเมนต์
     * และสถานะของผู้ที่กำลังดู (ไลก์แล้วหรือยัง / ลบได้ไหม)
     * $detail = true แนบเนื้อหาเรื่องเล่าทั้งเรื่อง (blocks) — ฟีดส่งแค่คำโปรย
     */
    public function present(TripPost $post, ?int $viewerId = null, bool $detail = false): array
    {
        $user = $post->relationLoaded('user') ? $post->user : $post->user()->first();
        $trip = $post->relationLoaded('trip') ? $post->trip : $post->trip()->first();
        $photos = collect($post->photos ?? [])->values()->map(fn ($p) => [
            'url' => $p['url'] ?? null,
            'width' => $p['width'] ?? null,
            'height' => $p['height'] ?? null,
        ]);
        $cover = $photos->get($post->cover_index) ?? $photos->first();
        $creatorCode = $this->creatorCode($user);
        $isMine = $viewerId !== null && $post->user_id === $viewerId;

        $payload = [
            'id' => $post->id,
            'kind' => $post->kind ?: TripPost::KIND_MOMENT,
            'title' => $post->title,
            'caption' => $post->caption,
            'excerpt' => $post->excerpt(),
            'place_name' => $post->place_name,
            'cover' => $cover,
            'photos' => $photos->all(),
            'likes_count' => $post->likes_count,
            'comments_count' => $post->comments_count,
            'status' => $post->status,
            'created_at' => $post->created_at?->toISOString(),
            'share_url' => url('/feed/'.$post->id),
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->nickname ?: $user->name,
                'avatar_url' => $user->avatar_url,
                ...$user->tierBadge(),
                // ป้าย "ครีเอเตอร์" ข้างชื่อ — เฉพาะครีเอเตอร์ที่ยังเปิดอยู่ (พาร์ทเนอร์ตามสัญญาไม่ขึ้น)
                'is_creator' => $creatorCode !== null && $user->partner?->isCreator() === true,
            ] : null,
            'trip' => $trip ? [
                'id' => $trip->id,
                'slug' => $trip->slug,
                'title' => $trip->tr('title'),
                'province' => $trip->province,
            ] : null,
            'liked_by_me' => $viewerId !== null && $post->relationLoaded('likes')
                ? $post->likes->contains('user_id', $viewerId)
                : false,
            'is_mine' => $isMine,
            'featured' => $post->featured_at !== null,
            // โค้ดของผู้เขียน — แอป/เว็บจำไว้ตอนกด "ดูทริปนี้" เพื่อให้คอมจากการจอง
            'creator_code' => $creatorCode,
        ];

        // ผู้เขียนเห็นสถิติโพสต์ตัวเอง (คนอื่นไม่เห็น)
        if ($isMine) {
            $payload['stats'] = [
                'views' => (int) $post->views_count,
                'trip_clicks' => (int) $post->trip_clicks_count,
            ];
        }

        if ($detail) {
            $payload['blocks'] = $this->presentBlocks($post, $photos->all());
        }

        return $payload;
    }

    private function creatorCode(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        $partner = $user->relationLoaded('partner') ? $user->partner : $user->partner()->first();

        if (! $partner || ! $partner->isActive()) {
            return null;
        }

        if ($partner->isCreator() && ! SiteSettings::bool('creator_program_enabled')) {
            return null;
        }

        return $partner->code;
    }

    /**
     * บล็อกเรื่องเล่าพร้อม URL รูป — รูปปกที่ผู้เขียนวางไว้เป็นบล็อกแรกถูกตัดออก
     * เพราะหน้าเรื่องเล่าโชว์รูปปกเต็มหัวอยู่แล้ว (จะได้ไม่เห็นรูปเดียวกันซ้ำติดกัน)
     *
     * @param  list<array<string, mixed>>  $photos
     * @return list<array<string, mixed>>
     */
    private function presentBlocks(TripPost $post, array $photos): array
    {
        if (! $post->isStory()) {
            return [];
        }

        $blocks = array_values($post->blocks ?? []);
        $first = $blocks[0] ?? null;
        if (is_array($first) && ($first['type'] ?? null) === 'photo' && (int) ($first['photo'] ?? -1) === (int) $post->cover_index) {
            array_shift($blocks);
        }

        $out = [];
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) === 'text') {
                $out[] = ['type' => 'text', 'text' => (string) ($block['text'] ?? '')];
            } elseif (($block['type'] ?? null) === 'photo' && isset($photos[(int) $block['photo']])) {
                $out[] = [
                    'type' => 'photo',
                    'photo' => (int) $block['photo'],
                    ...$photos[(int) $block['photo']],
                    'caption' => $block['caption'] ?? null,
                ];
            }
        }

        return $out;
    }

    public function presentComment(TripPostComment $comment, ?int $viewerId = null, ?TripPost $post = null): array
    {
        $user = $comment->relationLoaded('user') ? $comment->user : $comment->user()->first();

        $canDelete = $viewerId !== null && (
            $comment->user_id === $viewerId
            || ($post !== null && $post->user_id === $viewerId)
        );

        return [
            'id' => $comment->id,
            'body' => $comment->body,
            'created_at' => $comment->created_at?->toISOString(),
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->nickname ?: $user->name,
                'avatar_url' => $user->avatar_url,
                ...$user->tierBadge(),
            ] : null,
            'can_delete' => $canDelete,
        ];
    }

    /**
     * รอบล่าสุดของทริปนี้ที่ผู้ใช้เดินทางไปแล้ว — ไว้ผูกโพสต์กับรอบเดินทาง
     */
    private function latestTraveledScheduleId(User $user, Trip $trip): ?int
    {
        $booking = Booking::where('status', 'confirmed')
            ->whereHas('schedule', function ($q) use ($trip) {
                $q->where('trip_id', $trip->id)
                    // รอบที่ยกเลิก (เช่น เลื่อนเพราะน้ำป่า) ไม่มีใครได้ไปจริง
                    ->where('status', '!=', 'cancelled')
                    ->whereDate('departure_date', '<=', now('Asia/Bangkok')->toDateString());
            })
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereHas('members', fn ($m) => $m
                        ->where('user_id', $user->id)
                        ->where('status', 'active'));
            })
            ->with('schedule:id,departure_date')
            ->get()
            ->sortByDesc(fn (Booking $b) => $b->schedule?->departure_date)
            ->first();

        return $booking?->schedule_id;
    }

    private function notifyOwner(TripPost $post, string $type, string $title, string $body): void
    {
        if (! $post->user_id) {
            return;
        }

        try {
            SmartNotification::send(
                $post->user_id,
                $type,
                $title,
                $body,
                [
                    'post_id' => $post->id,
                    'trip_slug' => $post->trip?->slug ?? $post->trip()->first()?->slug,
                    'route' => 'trip_post',
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('Trip post notification failed: '.$e->getMessage());
        }
    }

    private function notifyAdmins(TripPost $post, ?string $reason): void
    {
        $tripTitle = $this->tripTitle($post);
        $reasonText = $reason !== null && trim($reason) !== '' ? ' (เหตุผล: '.trim($reason).')' : '';

        try {
            User::role(['admin', 'operator'])->each(function (User $admin) use ($post, $tripTitle, $reasonText) {
                SmartNotification::send(
                    $admin->id,
                    'trip_post_reported',
                    'มีการรายงานโพสต์ในฟีดทริป',
                    "โพสต์ #{$post->id} ของทริป {$tripTitle} ถูกรายงาน{$reasonText} รวม {$post->reports_count} ครั้ง",
                    [
                        'post_id' => $post->id,
                        'route' => 'admin.trip_posts',
                    ],
                );
            });
        } catch (\Throwable $e) {
            Log::warning('Trip post admin report notification failed: '.$e->getMessage());
        }
    }

    private function tripTitle(TripPost $post): string
    {
        $trip = $post->relationLoaded('trip') ? $post->trip : $post->trip()->first();

        return $trip?->title ?? 'ทริป';
    }

    /**
     * อัปโหลดรูปขึ้น media disk ตามลำดับที่ส่งมา (ลำดับนี้คือ index ที่บล็อกอ้างถึง)
     *
     * @param  list<UploadedFile>  $images
     * @return list<array<string, mixed>>
     */
    private function storePhotos(array $images): array
    {
        $disk = MediaDisk::name();
        $photos = [];

        foreach (array_values($images) as $image) {
            $path = $image->store('trip-posts/'.date('Y/m'), $disk);
            [$width, $height] = $this->imageSize($image);

            $photos[] = [
                'disk' => $disk,
                'path' => $path,
                'url' => MediaDisk::url($path),
                'width' => $width,
                'height' => $height,
            ];
        }

        return $photos;
    }

    private function cleanPlace(?string $place): ?string
    {
        $place = trim((string) preg_replace('/\s+/u', ' ', (string) $place));

        return $place === '' ? null : mb_substr($place, 0, self::PLACE_MAX_CHARS);
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function imageSize(UploadedFile $image): array
    {
        try {
            $size = getimagesize($image->getRealPath());

            return [$size[0] ?? null, $size[1] ?? null];
        } catch (\Throwable) {
            return [null, null];
        }
    }
}
