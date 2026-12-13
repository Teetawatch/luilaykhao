<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\TripPost;
use App\Services\ContentFilterService;
use App\Services\CreatorService;
use App\Services\ModerationService;
use App\Services\TripPostService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * ฟีดรูปหลังทริป — อ่านได้สาธารณะ (ทั้งฟีดรวมและฟีดต่อทริป)
 * โพสต์/ไลก์/คอมเมนต์/รายงาน ต้องล็อกอิน และโพสต์ได้เฉพาะคนที่เคยเดินทาง
 */
class TripPostController extends Controller
{
    use ApiResponse;

    public function __construct(
        private TripPostService $posts,
        private ModerationService $moderation,
        private ContentFilterService $filter,
        private CreatorService $creators,
    ) {}

    /**
     * ฟีดรวมทุกทริป (ใหม่สุดก่อน) — สาธารณะ
     */
    public function index(Request $request): JsonResponse
    {
        return $this->feed($request, null);
    }

    /**
     * ฟีดของทริปเดียว — สาธารณะ + แนบ can_post เมื่อผู้ใช้ล็อกอินมา
     */
    public function tripIndex(Request $request, string $slug): JsonResponse
    {
        $trip = Trip::where('slug', $slug)->firstOrFail();

        return $this->feed($request, $trip);
    }

    /**
     * โพสต์เข้าฟีดของทริป (multipart)
     * - kind=moment (ค่าเริ่มต้น): images[] 1-6 รูป + caption
     * - kind=story: images[] 1-20 รูป + title + blocks (JSON string) + cover_index
     * ทั้งสองแบบแนบ place_name ได้
     */
    public function store(Request $request, string $slug): JsonResponse
    {
        $isStory = $request->input('kind') === TripPost::KIND_STORY;

        $request->validate([
            'kind' => ['nullable', 'in:'.implode(',', TripPost::KINDS)],
            'images' => ['required', 'array', 'min:1', 'max:'.($isStory ? TripPostService::MAX_STORY_PHOTOS : TripPostService::MAX_PHOTOS)],
            'images.*' => ['image', 'max:8192'],
            'caption' => ['nullable', 'string', 'max:1000'],
            'title' => [$isStory ? 'required' : 'nullable', 'string', 'max:'.TripPostService::TITLE_MAX_CHARS],
            // multipart ส่ง array ซ้อนไม่สะดวก แอปจึงส่ง blocks เป็น JSON string
            'blocks' => [$isStory ? 'required' : 'nullable', 'string', 'max:200000'],
            'cover_index' => ['nullable', 'integer', 'min:0'],
            'place_name' => ['nullable', 'string', 'max:'.TripPostService::PLACE_MAX_CHARS],
        ]);

        $blocks = [];
        if ($isStory) {
            $decoded = json_decode((string) $request->input('blocks'), true);
            if (! is_array($decoded)) {
                return $this->error('รูปแบบเนื้อหาเรื่องเล่าไม่ถูกต้อง', 422);
            }
            $blocks = array_values($decoded);
        }

        $texts = [
            $request->input('caption'),
            $request->input('title'),
            $request->input('place_name'),
            ...collect($blocks)->map(fn ($b) => is_array($b) ? ($b['text'] ?? $b['caption'] ?? null) : null)->all(),
        ];
        foreach ($texts as $text) {
            if ($blocked = $this->filter->check(is_string($text) ? $text : null)) {
                return $this->error($blocked, 422);
            }
        }

        $trip = Trip::where('slug', $slug)->firstOrFail();

        try {
            $post = $isStory
                ? $this->posts->createStory(
                    $request->user(),
                    $trip,
                    $request->file('images', []),
                    (string) $request->input('title'),
                    $blocks,
                    $request->filled('cover_index') ? (int) $request->input('cover_index') : null,
                    $request->input('place_name'),
                )
                : $this->posts->create(
                    $request->user(),
                    $trip,
                    $request->file('images', []),
                    $request->input('caption'),
                    null,
                    $request->input('place_name'),
                );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $post->load(['user:id,name,nickname,avatar', 'trip:id,slug,title,province']);

        return $this->success(
            $this->posts->present($post, $request->user()->id, true),
            $isStory ? 'เผยแพร่เรื่องเล่าแล้ว' : 'โพสต์รูปขึ้นฟีดแล้ว',
            201,
        );
    }

    /**
     * ทริปที่ผู้ใช้โพสต์ลงฟีดได้ — ปุ่ม "+" บนฟีดรวม (เว็บ/แอป) เลือกทริปจากรายการนี้
     * ว่าง = ยังไม่เคยเดินทางกับเรา (โพสต์ได้หลังกลับจากทริป)
     */
    public function postableTrips(Request $request): JsonResponse
    {
        return $this->success($this->posts->postableTrips($request->user()));
    }

    /**
     * โพสต์เดียว (หน้าเรื่องเล่า / ลิงก์ที่แชร์) — สาธารณะ
     * เจ้าของยังเปิดโพสต์ตัวเองที่ถูกซ่อนได้ คนอื่นเห็นเฉพาะที่เผยแพร่อยู่
     */
    public function show(Request $request, int $postId): JsonResponse
    {
        $viewer = auth('sanctum')->user();

        $post = TripPost::query()
            ->with(['user:id,name,nickname,avatar', 'user.loyaltyAccount:id,user_id,tier', 'user.partner:id,user_id,kind,code,status', 'trip:id,slug,title,province'])
            ->when($viewer, fn ($q) => $q->with(['likes' => fn ($l) => $l->where('user_id', $viewer->id)]))
            ->findOrFail($postId);

        $isMine = $viewer !== null && $post->user_id === $viewer->id;
        if (! $post->isPublished() && ! $isMine) {
            return $this->error('ไม่พบโพสต์นี้', 404);
        }

        // บล็อกกันแล้ว = มองไม่เห็นกันทั้งสองทาง เหมือนในฟีด
        if (in_array($post->user_id, $this->moderation->hiddenAuthorIds($viewer), true)) {
            return $this->error('ไม่พบโพสต์นี้', 404);
        }

        if (! $isMine && $post->isPublished()) {
            $this->countOnce($post, 'views_count', $request, $viewer?->id);
        }

        return $this->success($this->posts->present($post, $viewer?->id, true));
    }

    /**
     * คนอ่านกด "ดูทริปนี้" จากโพสต์ — สถิติให้ผู้เขียน/ทีมงานรู้ว่าโพสต์ไหนพาคนไปดูทริป
     * สาธารณะ (คนไม่ล็อกอินก็กดได้) นับซ้ำคนเดิมไม่เกิน 1 ครั้งต่อ 30 นาที
     */
    public function tripClick(Request $request, int $postId): JsonResponse
    {
        $post = TripPost::published()->findOrFail($postId);
        $viewer = auth('sanctum')->user();

        if ($viewer?->id !== $post->user_id) {
            $this->countOnce($post, 'trip_clicks_count', $request, $viewer?->id);
        }

        return $this->success(null);
    }

    /** คนเดิม (บัญชี หรือ IP+เบราว์เซอร์) นับครั้งเดียวต่อ 30 นาที — รีเฟรชไม่ทำให้เลขพอง */
    private function countOnce(TripPost $post, string $column, Request $request, ?int $viewerId): void
    {
        $who = $viewerId ? 'u'.$viewerId : sha1($request->ip().'|'.$request->userAgent());

        if (Cache::add("post_{$column}:{$post->id}:{$who}", true, now()->addMinutes(30))) {
            // query builder — ไม่ยิง event ของโมเดล (ไม่ต้องล้างแคช/ไม่แตะ updated_at)
            TripPost::whereKey($post->id)->increment($column);
        }
    }

    /**
     * เจ้าของโพสต์ลบโพสต์ตัวเอง (แอดมินลบผ่านเส้นทาง admin)
     */
    public function destroy(Request $request, int $postId): JsonResponse
    {
        $post = TripPost::findOrFail($postId);

        if ($post->user_id !== $request->user()->id) {
            return $this->error('คุณไม่มีสิทธิ์ลบโพสต์นี้', 403);
        }

        $post->delete();

        return $this->success(null, 'ลบโพสต์แล้ว');
    }

    /**
     * กดไลก์/เลิกไลก์
     */
    public function like(Request $request, int $postId): JsonResponse
    {
        $post = TripPost::published()->findOrFail($postId);

        $liked = $this->posts->toggleLike($request->user(), $post);
        $post->refresh();

        return $this->success([
            'liked' => $liked,
            'likes_count' => $post->likes_count,
        ], $liked ? 'ถูกใจโพสต์แล้ว' : 'เลิกถูกใจแล้ว');
    }

    /**
     * รายการคอมเมนต์ของโพสต์ — สาธารณะ
     */
    public function comments(Request $request, int $postId): JsonResponse
    {
        $post = TripPost::published()->findOrFail($postId);
        $viewerId = auth('sanctum')->id();

        $blocked = $this->moderation->hiddenAuthorIds(auth('sanctum')->user());

        $comments = $post->comments()
            ->with(['user:id,name,nickname,avatar', 'user.loyaltyAccount:id,user_id,tier'])
            ->when($blocked, fn ($q) => $q->whereNotIn('user_id', $blocked))
            ->paginate(min((int) $request->input('per_page', 30), 50));

        $comments->getCollection()->transform(
            fn ($c) => $this->posts->presentComment($c, $viewerId, $post),
        );

        return $this->paginated($comments);
    }

    /**
     * คอมเมนต์ใต้โพสต์
     */
    public function storeComment(Request $request, int $postId): JsonResponse
    {
        $request->validate([
            'body' => ['required', 'string', 'max:500'],
        ]);

        if ($blocked = $this->filter->check($request->input('body'))) {
            return $this->error($blocked, 422);
        }

        $post = TripPost::published()->findOrFail($postId);

        try {
            $comment = $this->posts->addComment(
                $request->user(),
                $post,
                $request->input('body'),
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        $comment->load('user:id,name,nickname,avatar');

        return $this->success(
            $this->posts->presentComment($comment, $request->user()->id, $post),
            'คอมเมนต์แล้ว',
            201,
        );
    }

    public function destroyComment(Request $request, int $postId, int $commentId): JsonResponse
    {
        $post = TripPost::findOrFail($postId);

        try {
            $this->posts->deleteComment($request->user(), $post, $commentId);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'ลบคอมเมนต์แล้ว');
    }

    /**
     * รายงานโพสต์ไม่เหมาะสม
     */
    public function report(Request $request, int $postId): JsonResponse
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        $post = TripPost::findOrFail($postId);

        try {
            $this->posts->report($request->user(), $post, $request->input('reason'));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'ขอบคุณสำหรับการรายงาน ทีมงานจะตรวจสอบโดยเร็ว');
    }

    // ── Admin (role:admin|operator ผ่าน route middleware) ────────

    /**
     * แอดมินดูโพสต์ทั้งหมด (รวมที่ถูกซ่อน) — กรอง status / เฉพาะที่ถูกรายงาน
     * แนบตัวเลขสรุป (ทั้งหมด/ถูกรายงาน/ซ่อนอยู่) ไว้ใน meta สำหรับ badge
     */
    public function adminIndex(Request $request): JsonResponse
    {
        $query = TripPost::query()
            ->with(['user:id,name,nickname,avatar', 'user.loyaltyAccount:id,user_id,tier', 'user.partner:id,user_id,kind,code,status', 'trip:id,slug,title,province'])
            ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status));

        // โฟกัสงาน moderation: เฉพาะที่ถูกรายงาน เรียงตามจำนวนรายงานมากสุดก่อน
        if ($request->boolean('reported')) {
            $query->where('reports_count', '>', 0)->orderByDesc('reports_count');
        }

        if ($request->boolean('featured')) {
            $query->whereNotNull('featured_at');
        }

        $query->with(['bonuses:id,trip_post_id,status,amount,payout_id']);

        $posts = $query->latest('id')
            ->paginate(min((int) $request->input('per_page', 20), 50));

        $posts->getCollection()->transform(function (TripPost $post) {
            $row = $this->posts->present($post);
            $row['reports_count'] = $post->reports_count;
            $row['hidden_at'] = $post->hidden_at?->toISOString();
            $row['featured_at'] = $post->featured_at?->toISOString();
            $row['stats'] = [
                'views' => (int) $post->views_count,
                'trip_clicks' => (int) $post->trip_clicks_count,
            ];
            $bonus = $post->bonuses->first();
            $row['bonus'] = $bonus ? [
                'status' => $bonus->status,
                'amount' => (float) $bonus->amount,
                'paid' => $bonus->payout_id !== null,
            ] : null;

            return $row;
        });

        $response = $this->paginated($posts);
        $data = $response->getData(true);
        $data['meta']['counts'] = [
            'total' => TripPost::count(),
            'reported' => TripPost::where('reports_count', '>', 0)->count(),
            'hidden' => TripPost::where('status', TripPost::STATUS_HIDDEN)->count(),
            'featured' => TripPost::whereNotNull('featured_at')->count(),
        ];
        $data['meta']['creator_terms'] = $this->creators->terms();

        return response()->json($data);
    }

    public function adminHide(Request $request, int $postId): JsonResponse
    {
        $post = TripPost::findOrFail($postId);
        $this->posts->hide($post, $request->user()->id);

        return $this->success(null, 'ซ่อนโพสต์แล้ว');
    }

    public function adminUnhide(int $postId): JsonResponse
    {
        $post = TripPost::findOrFail($postId);
        $this->posts->unhide($post);

        return $this->success(null, 'แสดงโพสต์อีกครั้งแล้ว');
    }

    /**
     * คัดเลือกโพสต์ — ขึ้นป้ายในฟีด + โบนัสให้ผู้เขียน (ถ้าเป็นครีเอเตอร์แล้ว)
     */
    public function adminFeature(Request $request, int $postId): JsonResponse
    {
        $post = TripPost::findOrFail($postId);

        try {
            $bonus = $this->creators->feature($post, $request->user());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'featured_at' => $post->fresh()->featured_at?->toISOString(),
            'bonus' => $bonus ? ['status' => $bonus->status, 'amount' => (float) $bonus->amount, 'paid' => false] : null,
        ], $bonus ? 'คัดเลือกแล้ว · โบนัส ฿'.number_format((float) $bonus->amount).' รอโอน' : 'คัดเลือกโพสต์แล้ว');
    }

    public function adminUnfeature(int $postId): JsonResponse
    {
        $this->creators->unfeature(TripPost::findOrFail($postId));

        return $this->success(null, 'ยกเลิกการคัดเลือกแล้ว · โบนัสที่ยังไม่โอนถูกตัด');
    }

    public function adminDestroy(int $postId): JsonResponse
    {
        TripPost::findOrFail($postId)->delete();

        return $this->success(null, 'ลบโพสต์แล้ว');
    }

    /**
     * ฟีดที่ published — แนบสถานะไลก์ของผู้ดู (ถ้าล็อกอินด้วย token)
     */
    private function feed(Request $request, ?Trip $trip): JsonResponse
    {
        // เส้นทางอ่านเป็นสาธารณะ แต่ถ้าแนบ Bearer token มาก็รู้ว่าใครดู
        $viewer = auth('sanctum')->user();

        $blocked = $this->moderation->hiddenAuthorIds($viewer);

        $query = TripPost::published()
            ->with(['user:id,name,nickname,avatar', 'user.loyaltyAccount:id,user_id,tier', 'user.partner:id,user_id,kind,code,status', 'trip:id,slug,title,province'])
            ->when($trip, fn ($q) => $q->where('trip_id', $trip->id))
            ->when($blocked, fn ($q) => $q->whereNotIn('user_id', $blocked))
            ->when(
                in_array($request->input('kind'), TripPost::KINDS, true),
                fn ($q) => $q->where('kind', $request->input('kind')),
            )
            ->when(
                is_string($request->input('province')) && $request->input('province') !== '',
                fn ($q) => $q->whereHas('trip', fn ($t) => $t->where('province', $request->input('province'))),
            )
            // หน้าโพสต์เดี่ยวโชว์ "เรื่องอื่นจากทริปนี้" — ไม่เอาตัวเองซ้ำ
            ->when($request->integer('exclude') > 0, fn ($q) => $q->whereKeyNot($request->integer('exclude')))
            ->latest('id');

        if ($viewer) {
            $query->with(['likes' => fn ($q) => $q->where('user_id', $viewer->id)]);
        }

        $posts = $query->paginate(min((int) $request->input('per_page', 15), 30));

        $posts->getCollection()->transform(
            fn (TripPost $post) => $this->posts->present($post, $viewer?->id),
        );

        $response = $this->paginated($posts);

        // ฟีดต่อทริป + มีผู้ใช้ล็อกอิน → บอกด้วยว่าโพสต์ได้ไหม (ไว้โชว์ปุ่มโพสต์)
        if ($trip && $viewer) {
            $data = $response->getData(true);
            $data['meta']['can_post'] = $this->posts->canPost($viewer, $trip);

            return response()->json($data);
        }

        return $response;
    }
}
