<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use App\Models\ReviewReminderOptOut;
use App\Services\CoinService;
use App\Services\ContentFilterService;
use App\Services\ContentTranslationService;
use App\Services\ModerationService;
use App\Services\ReviewApprovalService;
use App\Services\Reviews\ReviewSummaryService;
use App\Support\ContentLocale;
use App\Support\MediaDisk;
use App\Support\ThaiDate;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    use ApiResponse;

    /** เพดานจำนวนรีวิวที่ดึงมาแตกเป็นรูป — flatMap ทำในหน่วยความจำ จึงต้องมีขอบ */
    private const PHOTO_REVIEW_LIMIT = 500;

    public function __construct(
        private ModerationService $moderation,
        private ContentFilterService $filter,
        private CoinService $coins,
        private ReviewApprovalService $approval,
    ) {}

    /**
     * สิ่งที่หน้าเขียนรีวิวต้องรู้ — ปุ่มคำรีวิวสองชุด และกติกา Coin (ตัวเลขอยู่ที่
     * config/coins.php ที่เดียว แอปไม่ต้องฮาร์ดโค้ด)
     */
    public function composeOptions(): JsonResponse
    {
        return $this->success([
            'tags' => [
                'positive' => array_values(config('coins.tags.positive', [])),
                'improve' => array_values(config('coins.tags.improve', [])),
            ],
            'coins' => $this->coins->rules(),
        ]);
    }

    /**
     * ลูกค้ากด "ไม่ต้องถามอีกสำหรับทริปนี้" — หยุดข้อความเตือนซ้ำของใบนี้ (SendReviewRemindersJob)
     * กดซ้ำได้ ไม่มีผลเพิ่ม และยังเขียนรีวิวเองได้เหมือนเดิม
     */
    public function optOutOfReminders(Request $request): JsonResponse
    {
        $validated = $request->validate(['booking_id' => ['required', 'integer']]);
        $userId = $request->user()->id;

        $booking = Booking::find($validated['booking_id']);
        if (! $booking?->isAccessibleByUser($userId)) {
            return $this->error('ไม่พบการจองนี้', 404);
        }

        ReviewReminderOptOut::firstOrCreate(['booking_id' => $booking->id, 'user_id' => $userId]);

        return $this->success(['booking_id' => $booking->id]);
    }

    /** @return array<int, string> */
    private function allowedTags(): array
    {
        return array_values(array_unique(array_merge(
            config('coins.tags.positive', []),
            config('coins.tags.improve', []),
        )));
    }

    /** @return array<string, array<int, mixed>> */
    private function tagRules(): array
    {
        return [
            'tags' => ['nullable', 'array', 'max:8'],
            'tags.*' => ['string', Rule::in($this->allowedTags())],
        ];
    }

    /**
     * ผลรางวัลที่แนบไปกับคำตอบ — หน้าจอใช้บอก "ได้รับ +N Coin" และยอดล่าสุด
     *
     * @return array<string, mixed>
     */
    private function coinResult(Review $review, int $earned): array
    {
        return [
            'coins_earned' => $earned,
            'coins_awarded' => (int) $review->coins_awarded,
            'coin_breakdown' => $this->coins->reviewBreakdown($review),
            'coin_balance' => $this->coins->balance($review->user_id),
            // รีวิวรอทีมงานตรวจ — Coin ที่จะได้ตอนอนุมัติ (หน้าจอบอก "รออนุมัติ +N Coin")
            'coins_pending' => $review->awaiting_approval ? $this->pendingCoins($review) : 0,
        ];
    }

    private function pendingCoins(Review $review): int
    {
        $asApproved = (clone $review)->forceFill(['is_approved' => true]);

        return max(0, $this->coins->reviewBreakdown($asApproved)['total'] - (int) $review->coins_awarded);
    }

    /** ข้อความตอบกลับหลังส่ง/แก้รีวิว */
    private function savedMessage(Review $review, int $earned, bool $created): string
    {
        if ($review->awaiting_approval) {
            return 'ส่งรีวิวแล้ว ทีมงานจะตรวจก่อนแสดงบนหน้าทริป';
        }

        if ($created) {
            return $earned > 0 ? 'รีวิวสำเร็จแล้ว ได้รับ '.$earned.' Coin' : 'รีวิวสำเร็จแล้ว';
        }

        return $earned > 0 ? 'อัปเดตรีวิวสำเร็จ ได้รับเพิ่ม '.$earned.' Coin' : 'อัปเดตรีวิวสำเร็จ';
    }

    /**
     * id ของคนที่ผู้อ่านคนนี้บล็อกไว้ (หรือถูกบล็อก) — เส้นทางรีวิวอ่านได้
     * สาธารณะ จึงต้องหยิบผู้ใช้จาก guard เอง ไม่มีก็ไม่ต้องกรอง
     *
     * @return array<int, int>
     */
    private function blockedAuthorIds(): array
    {
        return $this->moderation->hiddenAuthorIds(auth('sanctum')->user());
    }

    public function index(Request $request): JsonResponse
    {
        $blocked = $this->blockedAuthorIds();

        $query = Review::with(['user.loyaltyAccount', 'trip', 'repliedBy'])
            ->where('is_approved', true)
            ->when($blocked, fn ($q) => $q->whereNotIn('user_id', $blocked));

        if ($request->filled('trip_id')) {
            $query->where('trip_id', $request->trip_id);
        }

        if ($request->filled('rating')) {
            $query->where('rating', $request->rating);
        }

        if ($request->boolean('has_media')) {
            $query->withMedia();
        }

        // เพดาน 50 ต่อหน้า — ไม่งั้น per_page=100000 ดึงรีวิวทั้งระบบพร้อม relation ในคำขอเดียว
        $perPage = min(max((int) $request->get('per_page', 10), 1), 50);

        // เรียงบนหน้าทริป: ใหม่สุด (ค่าเริ่มต้น) / คะแนนสูง / คะแนนต่ำ — คะแนนเท่ากันใหม่กว่าขึ้นก่อน
        match ($request->input('sort')) {
            'rating_desc' => $query->orderByDesc('rating'),
            'rating_asc' => $query->orderBy('rating'),
            default => null,
        };

        $reviews = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

        return $this->paginated($reviews->through(fn ($r) => $this->formatReview($r)));
    }

    /**
     * สรุปคะแนนรีวิวทั้งหมด (ค่าเฉลี่ยรวม, การกระจายดาว 1-5, ค่าเฉลี่ยรายหมวด)
     * ใช้ในหน้ารีวิวสาธารณะเพื่อแสดงภาพรวมความพึงพอใจ
     */
    public function stats(Request $request): JsonResponse
    {
        // ตัดคนที่ผู้ชมบล็อกออกเหมือน index() — ตัวเลขบนชิปตัวกรองต้องตรงกับรายการที่เห็น
        $blocked = $this->blockedAuthorIds();
        $base = Review::where('is_approved', true)
            ->when($blocked, fn ($q) => $q->whereNotIn('user_id', $blocked));

        if ($request->filled('trip_id')) {
            $base->where('trip_id', $request->trip_id);
        }

        $total = (clone $base)->count();

        $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        foreach ((clone $base)->selectRaw('rating, COUNT(*) as c')->groupBy('rating')->pluck('c', 'rating') as $rating => $count) {
            $distribution[(int) $rating] = (int) $count;
        }

        $average = $total > 0 ? round((clone $base)->avg('rating'), 2) : 0.0;

        $categories = [];
        foreach (['guide' => 'rating_guide', 'vehicle' => 'rating_vehicle', 'food' => 'rating_food', 'value' => 'rating_value'] as $key => $column) {
            $scoped = (clone $base)->whereNotNull($column);
            $count = $scoped->count();
            $categories[$key] = [
                'average' => $count > 0 ? round((clone $scoped)->avg($column), 2) : null,
                'count' => $count,
            ];
        }

        return $this->success([
            'total' => $total,
            'average' => (float) $average,
            'distribution' => $distribution,
            'with_media' => (clone $base)->withMedia()->count(),
            'with_reply' => (clone $base)->whereNotNull('admin_reply')->count(),
            'categories' => $categories,
            // สรุปรีวิวด้วย AI ("ลูกค้าชม / ติ") — เฉพาะหน้าทริป null = ยังไม่มี/ซ่อน
            'summary' => $request->filled('trip_id')
                ? app(ReviewSummaryService::class)->forDisplay((int) $request->trip_id)
                : null,
        ]);
    }

    /**
     * แปลรีวิวหนึ่งรีวิวเป็นภาษาอังกฤษ (หรือจีนบนหน้า /zh) เมื่อผู้อ่านกดปุ่ม — รีวิวคือเสียงของลูกค้า
     * จึงไม่แปลล่วงหน้า และหน้าเว็บโชว์ต้นฉบับไว้ให้กดกลับได้เสมอ
     */
    public function translate(int $id, ContentTranslationService $translations): JsonResponse
    {
        $review = Review::where('is_approved', true)->findOrFail($id);

        try {
            // หน้าจีนได้คำแปลจีน ที่เหลือ (หน้าอังกฤษ แอป) อังกฤษ
            $result = $translations->translateNow($review, 'comment', ContentLocale::current() ?? 'en');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(['id' => $review->id] + $result);
    }

    /**
     * อัลบั้มภาพจากผู้ร่วมทริป — รวมรูปจากทุกรีวิวที่อนุมัติแล้วของทริปนั้น
     * มาเรียงเป็นรายรูป (รีวิวใหม่สุดก่อน)
     */
    public function photos(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // ไม่บังคับ trip_id — ถ้าไม่ส่งมาคือดึงรูปจริงจากทุกทริป (กำแพงรูปหน้า /gallery)
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $blocked = $this->blockedAuthorIds();

        $reviews = Review::with(['user.loyaltyAccount', 'trip:id,title,slug,location', 'booking.schedule:id,departure_date'])
            ->where('is_approved', true)
            ->when($blocked, fn ($q) => $q->whereNotIn('user_id', $blocked))
            ->whereNotNull('images')
            ->when(isset($validated['trip_id']), fn ($q) => $q->where('trip_id', $validated['trip_id']))
            ->orderByDesc('created_at')
            ->limit(self::PHOTO_REVIEW_LIMIT)
            ->get();

        // เดือนที่ "ไปจริง" คือวันออกเดินทางของรอบที่จอง ไม่ใช่วันที่เขียนรีวิว
        $travelDateOf = fn (Review $r) => $r->booking?->schedule?->departure_date ?? $r->created_at;

        if (isset($validated['month'])) {
            $reviews = $reviews->filter(fn (Review $r) => (int) $travelDateOf($r)?->month === (int) $validated['month']);
        }

        $photos = $reviews
            ->sortByDesc(fn (Review $r) => $travelDateOf($r))
            ->flatMap(function (Review $r) use ($travelDateOf) {
                $travelDate = $travelDateOf($r);

                return collect($r->images ?? [])->map(fn ($url) => [
                    'url' => $url,
                    'review_id' => $r->id,
                    'rating' => $r->rating,
                    // เจ้าของรูป — แอปใช้ผูกปุ่มรายงาน/บล็อกบนกำแพงรูป
                    'user_id' => $r->user_id,
                    'user_name' => $r->authorName(),
                    'user_avatar' => $r->authorAvatar(),
                    'created_at' => $r->created_at?->toISOString(),
                    'trip_id' => $r->trip_id,
                    'trip_title' => $r->trip?->tr('title'),
                    'trip_slug' => $r->trip?->slug,
                    'location' => $r->trip?->location,
                    'travel_date' => $travelDate?->toDateString(),
                    'travel_month' => $travelDate ? (int) $travelDate->month : null,
                    'travel_month_label' => $travelDate ? ThaiDate::monthYear($travelDate) : null,
                ]);
            })
            ->values();

        $perPage = (int) ($validated['per_page'] ?? 24);
        $page = (int) ($validated['page'] ?? 1);

        return $this->success([
            'photos' => $photos->forPage($page, $perPage)->values(),
            'total' => $photos->count(),
            'page' => $page,
            'per_page' => $perPage,
            'has_more' => $photos->count() > $page * $perPage,
        ]);
    }

    public function myReviews(Request $request): JsonResponse
    {
        // formatReview อ่าน user (ชื่อ รูป ระดับสมาชิก) และ repliedBy — โหลดมาพร้อมกัน
        // ไม่งั้นยิงคิวรีรีวิวละ 3 ครั้ง
        $reviews = Review::with(['trip', 'booking', 'user.loyaltyAccount', 'repliedBy'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($r) => $this->formatReview($r));

        return $this->success($reviews);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'exists:bookings,id'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'rating_guide' => ['nullable', 'integer', 'min:1', 'max:5'],
            'rating_vehicle' => ['nullable', 'integer', 'min:1', 'max:5'],
            'rating_food' => ['nullable', 'integer', 'min:1', 'max:5'],
            'rating_value' => ['nullable', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['string'],
            'videos' => ['nullable', 'array', 'max:2'],
            'videos.*' => ['string'],
            // ผู้เดินทางที่แอดมินรีวิวแทน — ใช้เฉพาะใบที่แอดมินจองให้ลูกค้า
            'passenger_id' => ['nullable', 'integer'],
            ...$this->tagRules(),
        ]);

        if ($rejected = $this->filter->check($validated['comment'] ?? null)) {
            return $this->error($rejected, 422);
        }

        $userId = $request->user()->id;

        $booking = Booking::where('id', $validated['booking_id'])
            ->where('status', 'confirmed')
            ->with('schedule')
            ->firstOrFail();

        // เจ้าของการจอง หรือเพื่อนร่วมเดินทาง (companion) ที่รับคำเชิญแล้ว รีวิวได้คนละหนึ่งครั้ง
        if (! $booking->isAccessibleByUser($userId)) {
            return $this->error('คุณไม่มีสิทธิ์รีวิวการจองนี้', 403);
        }

        $existing = Review::where('booking_id', $booking->id)
            ->where('user_id', $userId)
            ->first();
        if ($existing) {
            return $this->error('คุณรีวิวการจองนี้ไปแล้ว', 422);
        }

        if (! $booking->schedule?->isReviewAvailable()) {
            return $this->error('สามารถรีวิวได้หลังจบทริปวันสุดท้าย เวลา 20:00 น. เป็นต้นไป', 422);
        }

        // แอดมินจองให้ลูกค้าจากบัญชีตัวเอง → รีวิวออกเป็นชื่อลูกค้า (คนที่เลือก หรือ
        // ผู้เดินทางคนแรกถ้าไม่ได้เลือก) แอปรุ่นเก่าที่ไม่ส่ง passenger_id ก็ได้ชื่อลูกค้า
        $reviewerName = null;
        if ($booking->isBookedOnBehalfBy($request->user())) {
            $passengers = $booking->passengers()->orderBy('id')->get(['id', 'name']);
            $passenger = isset($validated['passenger_id'])
                ? $passengers->firstWhere('id', (int) $validated['passenger_id'])
                : $passengers->first(fn ($p) => trim((string) $p->name) !== '');

            if (isset($validated['passenger_id']) && ! $passenger) {
                return $this->error('ไม่พบผู้เดินทางคนนี้ในการจอง', 422);
            }

            $reviewerName = trim((string) $passenger?->name) ?: null;
        }

        $review = Review::create([
            'user_id' => $userId,
            'reviewer_name' => $reviewerName,
            'booking_id' => $booking->id,
            'trip_id' => $booking->schedule->trip_id,
            'rating' => $validated['rating'],
            'rating_guide' => $validated['rating_guide'] ?? null,
            'rating_vehicle' => $validated['rating_vehicle'] ?? null,
            'rating_food' => $validated['rating_food'] ?? null,
            'rating_value' => $validated['rating_value'] ?? null,
            'comment' => $validated['comment'] ?? null,
            'tags' => array_values(array_unique($validated['tags'] ?? [])),
            'images' => $validated['images'] ?? [],
            'videos' => $validated['videos'] ?? [],
            // เปิดโหมดอนุมัติรีวิว = เก็บไว้ให้ทีมงานตรวจก่อน (ReviewApprovalService)
            ...$this->approval->initialState($request->user()),
        ]);

        $review->load(['user', 'trip', 'booking']);
        $earned = $this->coins->syncReviewReward($review);

        return $this->success(
            [...$this->formatReview($review), ...$this->coinResult($review, $earned)],
            $this->savedMessage($review, $earned, true),
            201,
        );
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $review = Review::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $validated = $request->validate([
            'rating' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'rating_guide' => ['nullable', 'integer', 'min:1', 'max:5'],
            'rating_vehicle' => ['nullable', 'integer', 'min:1', 'max:5'],
            'rating_food' => ['nullable', 'integer', 'min:1', 'max:5'],
            'rating_value' => ['nullable', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['string'],
            'videos' => ['nullable', 'array', 'max:2'],
            'videos.*' => ['string'],
            ...$this->tagRules(),
        ]);

        if ($rejected = $this->filter->check($validated['comment'] ?? null)) {
            return $this->error($rejected, 422);
        }

        if (array_key_exists('tags', $validated)) {
            $validated['tags'] = array_values(array_unique($validated['tags'] ?? []));
        }

        $review->fill($validated);
        $contentChanged = $review->isDirty(['comment', 'images', 'videos']);
        $review->save();

        // เปิดโหมดอนุมัติ: แก้ข้อความ/รูปแล้วต้องให้ทีมงานดูใหม่ก่อนแสดง
        if ($contentChanged) {
            $this->approval->requeueAfterEdit($review, $request->user());
        }

        // เพิ่มรูป/วิดีโอ/ข้อความทีหลังได้ Coin ส่วนที่ยังขาด — ลดเนื้อหาลงไม่ถูกหักคืน
        $review = $review->fresh(['user', 'trip', 'booking']);
        $earned = $this->coins->syncReviewReward($review);

        return $this->success(
            [...$this->formatReview($review), ...$this->coinResult($review, $earned)],
            $this->savedMessage($review, $earned, false),
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $review = Review::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $review->delete();

        return $this->success(null, 'ลบรีวิวสำเร็จ');
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'max:5120'],
        ]);

        $path = $request->file('image')->store('reviews', MediaDisk::name());
        $url = MediaDisk::url($path);

        return $this->success(['url' => $url], 'อัปโหลดรูปภาพสำเร็จ');
    }

    public function uploadVideo(Request $request): JsonResponse
    {
        $request->validate([
            'video' => ['required', 'file', 'mimes:mp4,mov,quicktime,m4v', 'max:51200'], // max 50MB
        ]);

        $file = $request->file('video');
        $path = $file->storeAs(
            'reviews/videos',
            date('YmdHis').'_'.Str::random(10).'.'.strtolower($file->getClientOriginalExtension() ?: 'mp4'),
            MediaDisk::name(),
        );
        $url = MediaDisk::url($path);

        return $this->success(['url' => $url], 'อัปโหลดวิดีโอสำเร็จ');
    }

    private function formatReview(Review $r): array
    {
        return [
            'id' => $r->id,
            'user_name' => $r->authorName(),
            'user_avatar' => $r->authorAvatar(),
            'user' => [
                'name' => $r->reviewer_name ?: $r->user?->name,
                'avatar_url' => $r->authorAvatar(),
                // ระดับสมาชิกเป็นของบัญชีแอดมิน ไม่ใช่ของลูกค้าที่ถูกรีวิวแทน
                ...($r->reviewer_name ? [] : ($r->user?->tierBadge() ?? [])),
            ],
            'user_id' => $r->user_id,
            'trip_id' => $r->trip_id,
            'trip_title' => $r->trip?->tr('title') ?? '-',
            // ลิงก์หน้าทริปในคำบรรยายตอนลูกค้าแชร์การ์ดคำรีวิวลงสตอรี่
            'trip_slug' => $r->trip?->slug,
            'booking_id' => $r->booking_id,
            'rating' => $r->rating,
            'rating_guide' => $r->rating_guide,
            'rating_vehicle' => $r->rating_vehicle,
            'rating_food' => $r->rating_food,
            'rating_value' => $r->rating_value,
            'comment' => $r->comment,
            // ปุ่มคำรีวิวที่ผู้รีวิวกดเลือก — แสดงเป็นชิปใต้ดาว
            'tags' => $r->tags ?? [],
            'images' => $r->images ?? [],
            'videos' => $r->videos ?? [],
            'admin_reply' => $r->admin_reply,
            'admin_replied_by' => $r->repliedBy?->name,
            'admin_replied_at' => $r->admin_replied_at?->toISOString(),
            'is_approved' => $r->is_approved,
            // รอทีมงานอนุมัติก่อนแสดง — ผู้รีวิวเห็นป้าย "รอตรวจ" บนรีวิวตัวเอง
            'awaiting_approval' => (bool) $r->awaiting_approval,
            'coins_awarded' => (int) $r->coins_awarded,
            'created_at' => $r->created_at?->toISOString(),
        ];
    }
}
