<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerLink;
use App\Models\PartnerLinkEvent;
use App\Models\PartnerPayout;
use App\Models\PartnerWithdrawalRequest;
use App\Services\PartnerCampaignService;
use App\Services\PartnerEarningsService;
use App\Services\PartnerLinkTracker;
use App\Services\PartnerRewardService;
use App\Services\PartnerService;
use App\Services\PartnerDocumentService;
use App\Services\PartnerWithdrawalService;
use App\Support\PartnerTerms;
use App\Services\QualifiedClickService;
use App\Support\ClientChannel;
use App\Support\PartnerRewardSettings;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * หน้าของพาร์ทเนอร์เอง — โค้ด ลิงก์ ยอดคอม และประวัติการโอน
 *
 * พาร์ทเนอร์เห็นแค่ใบจองที่ตัวเองขายได้ในระดับ "ทริปไหน วันไหน กี่ที่นั่ง" ไม่มีชื่อ
 * เบอร์โทร หรือข้อมูลผู้เดินทาง — ลูกค้าเป็นของบริษัท
 */
class PartnerController extends Controller
{
    use ApiResponse;

    public function __construct(
        private PartnerService $partners,
        private PartnerLinkTracker $tracker,
        private PartnerRewardService $rewards,
        private QualifiedClickService $qualified,
        private PartnerWithdrawalService $withdrawals,
        private PartnerEarningsService $earnings,
    ) {}

    /** ข้อมูลพาร์ทเนอร์ของบัญชีนี้ (null = ไม่ใช่พาร์ทเนอร์) */
    public function show(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;

        if (! $partner) {
            return $this->success(null);
        }

        return $this->success([
            'id' => $partner->id,
            'kind' => $partner->kind,
            'code' => $partner->code,
            'display_name' => $partner->display_name,
            'status' => $partner->status,
            'commission_type' => $partner->commission_type,
            'commission_rate' => (float) $partner->commission_rate,
            'rate_label' => $partner->rateLabel(),
            'share_url' => $partner->shareUrl(),
            'liff_url' => $partner->liffUrl(),
            'payout_account' => self::maskedAccount($partner),
            // บัตรประชาชน + หน้าสมุดบัญชี (พาร์ทเนอร์ต้องมีครบก่อนขอถอนเงินเอง) + กติกาฉบับที่ยอมรับ
            'documents' => PartnerDocumentService::statusFor($partner),
            'terms' => PartnerTerms::current(),
            'summary' => $this->partners->summary($partner),
            // ค่าคลิกคุณภาพ/หัวใจ/เริ่มจอง — เพดานวันนี้เหลือเท่าไร งบเดือนนี้หมดหรือยัง
            'activity_rewards' => $this->rewards->partnerSummary($partner),
            // ปุ่มขอถอนเงิน (เฟส 2) — ยอดถอนได้ ขั้นต่ำ คำขอที่รออยู่
            'withdrawal' => $this->withdrawals->state($partner),
            // แคมเปญที่ใช้กับพาร์ทเนอร์คนนี้ตอนนี้ (เฟส 3) — ค่าคลิกคูณ / โบนัสต่อการจอง
            'campaigns' => app(PartnerCampaignService::class)->forPartner($partner),
            'recent_commissions' => $partner->commissions()->latest('id')->limit(10)->get()
                ->map(fn (PartnerCommission $c) => self::commissionRow($c))->values(),
            'rules' => $partner->isCreator() ? self::creatorRules($this->partners->minimumPayout($partner)) : [
                'ลูกค้าจ่ายเงินเข้าบริษัทโดยตรงเสมอ คุณไม่ต้องรับเงินแทน',
                'คอมมิชชันคิดจากค่าทริปหลังส่วนลด ไม่รวมค่าบริการเสริมและค่าเช่าอุปกรณ์',
                'คอมมิชชันอนุมัติหลังวันเดินทางกลับ เมื่อลูกค้าชำระครบแล้ว แล้วโอนรวมเป็นรอบ',
                'ใบจองที่ยกเลิกหรือคืนเงินไม่มีคอมมิชชัน · จองให้ตัวเองไม่นับคอมมิชชัน',
            ],
        ]);
    }

    public function commissions(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,approved,paid,void'],
        ]);

        $page = $partner->commissions()
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate(20);

        return $this->paginated($page->through(fn (PartnerCommission $c) => self::commissionRow($c)));
    }

    public function payouts(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $page = $partner->payouts()->latest('paid_at')->paginate(20);

        return $this->paginated($page->through(fn (PartnerPayout $p) => [
            'id' => $p->id,
            'amount' => (float) $p->amount,
            'commission_count' => $p->commission_count,
            'paid_at' => $p->paid_at?->toISOString(),
            'reference' => $p->reference,
        ]));
    }

    // ── แดชบอร์ดรายได้ + ถอนเงิน (Creator Partner เฟส 2) ─────────────

    /** รายได้รายวัน (ค่าคลิก + คอมจากการขาย) และยอดสะสมแยกตามที่มา */
    public function earnings(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $data = $request->validate(['days' => ['nullable', 'integer', 'in:'.implode(',', PartnerEarningsService::PERIODS)]]);

        return $this->success($this->earnings->forPartner($partner, (int) ($data['days'] ?? 30)));
    }

    /** ค่าคลิกทีละรายการ — สถานะรอตรวจ/เข้ายอดแล้ว/ไม่นับ */
    public function activity(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        return $this->success($this->earnings->activity($partner, (int) $request->integer('page', 1)));
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $page = $partner->withdrawalRequests()->latest('id')->paginate(20);

        return $this->paginated($page->through(fn (PartnerWithdrawalRequest $r) => PartnerWithdrawalService::row($r)));
    }

    public function requestWithdrawal(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);

        try {
            $this->withdrawals->request($partner, $data['note'] ?? null);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            $this->withdrawals->state($partner),
            'ส่งคำขอถอนเงินแล้ว ทีมงานจะโอนเข้าบัญชีของคุณและแจ้งให้ทราบ',
        );
    }

    public function cancelWithdrawal(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        try {
            $this->withdrawals->cancel($partner);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($this->withdrawals->state($partner), 'ยกเลิกคำขอถอนเงินแล้ว');
    }

    /** ตัวสร้างลิงก์: ทริปให้เลือก + ช่องทางที่จะโพสต์ */
    public function linkOptions(Request $request): JsonResponse
    {
        abort_unless($request->user()->partner, 404);

        $data = $request->validate(['q' => ['nullable', 'string', 'max:80']]);

        return $this->success([
            'trips' => $this->tracker->linkTripOptions($data['q'] ?? null),
            'channels' => PartnerLinkTracker::linkChannelOptions(),
        ]);
    }

    public function updatePayoutAccount(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $data = $request->validate([
            'bank' => ['required', 'string', 'max:60'],
            'number' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:100'],
        ]);

        // พาร์ทเนอร์ช่วยขาย: บัญชีต้องตรงหน้าสมุดบัญชีที่แนบไว้ — เปลี่ยนบัญชีผ่าน POST partner/documents พร้อมรูปใหม่
        if (PartnerDocumentService::required($partner) && self::accountChanged($partner, $data)) {
            return $this->error('เปลี่ยนบัญชีรับเงินต้องแนบรูปหน้าสมุดบัญชีใหม่ — ไปที่ "เอกสารรับเงิน" ในหน้าพาร์ทเนอร์', 422);
        }

        $partner = $this->partners->updatePayoutAccount($partner, $data);

        return $this->success(['payout_account' => self::maskedAccount($partner)], 'บันทึกบัญชีรับเงินแล้ว');
    }

    /**
     * ส่ง/เปลี่ยนเอกสารรับเงิน: บัญชี + รูปบัตรประชาชน + รูปหน้าสมุดบัญชี + ยอมรับกติกาฉบับปัจจุบัน
     * (multipart — แนบเฉพาะรูปที่ยังไม่มีหรืออยากเปลี่ยน · เปลี่ยนบัญชี = ต้องแนบหน้าสมุดบัญชีใหม่)
     */
    public function submitDocuments(Request $request, PartnerDocumentService $documents): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $image = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:10240'];
        $data = $request->validate([
            'bank' => ['required', 'string', 'max:60'],
            'number' => ['required', 'string', 'max:30', 'regex:/^[0-9\-\s]{6,30}$/'],
            'name' => ['required', 'string', 'max:100'],
            'id_card_image' => $image,
            'bank_book_image' => $image,
            'accept_terms' => ['accepted'],
            'terms_version' => ['nullable', 'string', 'max:20'],
        ], [
            'number.regex' => 'เลขบัญชีไม่ถูกต้อง',
            'name.required' => 'กรอกชื่อบัญชี (ชื่อเดียวกับบัตรประชาชน)',
            'accept_terms.accepted' => 'กรุณายอมรับกติกาพาร์ทเนอร์',
            'id_card_image.max' => 'ไฟล์ใหญ่เกิน 10MB',
            'bank_book_image.max' => 'ไฟล์ใหญ่เกิน 10MB',
        ]);

        if (filled($data['terms_version'] ?? null) && $data['terms_version'] !== PartnerTerms::version()) {
            return $this->error('กติกาพาร์ทเนอร์เพิ่งปรับปรุง กรุณาอ่านกติกาฉบับล่าสุดแล้วกดยอมรับอีกครั้ง', 422);
        }

        try {
            $partner = $documents->submitForPartner(
                $partner,
                $data,
                $request->file('id_card_image'),
                $request->file('bank_book_image'),
            );
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'payout_account' => self::maskedAccount($partner),
            'documents' => PartnerDocumentService::statusFor($partner),
            'withdrawal' => $this->withdrawals->state($partner),
        ], 'บันทึกเอกสารรับเงินแล้ว');
    }

    private static function accountChanged(Partner $partner, array $account): bool
    {
        $current = is_array($partner->payout_account) ? $partner->payout_account : [];
        $digits = fn ($v) => preg_replace('/\D/', '', (string) $v);

        return $digits($current['number'] ?? '') !== $digits($account['number'] ?? '')
            || trim((string) ($current['name'] ?? '')) !== trim((string) ($account['name'] ?? ''));
    }

    // ── ติดตามลิงก์ (PartnerLinkTracker) ────────────────────────────

    /** แชร์ → ลิงก์ถูกวาง → คนกด → จอง ในช่วง 7/30/90 วัน */
    public function stats(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $data = $request->validate(['days' => ['nullable', 'integer', 'in:'.implode(',', PartnerLinkTracker::PERIODS)]]);

        return $this->success($this->tracker->stats($partner, (int) ($data['days'] ?? 30)));
    }

    /** ทำลิงก์ติดตามแยกตามที่โพสต์ (ทริปไหน + ตั้งชื่อว่าโพสต์ไว้ที่ไหน) */
    public function createLink(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $data = $request->validate([
            'url' => ['nullable', 'string', 'max:500'],
            'trip_id' => ['nullable', 'integer'],
            'channel' => ['nullable', 'string', 'in:'.implode(',', array_keys(PartnerLinkTracker::LINK_CHANNELS))],
            'label' => ['nullable', 'string', 'max:80'],
            ...self::utmRules(),
        ]);

        try {
            $link = $this->tracker->createLink($partner, $data);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(self::linkRow($link->load('trip:id,title'), $partner), 'สร้างลิงก์แล้ว', 201);
    }

    public function updateLink(Request $request, int $link): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);
        $model = PartnerLink::where('partner_id', $partner->id)->findOrFail($link);

        $data = $request->validate(['label' => ['nullable', 'string', 'max:80'], ...self::utmRules()]);
        $model->update([
            'label' => filled($data['label'] ?? null) ? trim($data['label']) : null,
        ] + PartnerLinkTracker::cleanUtm($data));

        return $this->success(self::linkRow($model->load('trip:id,title'), $partner), 'บันทึกแล้ว');
    }

    /** เก็บลิงก์ออกจากรายการ — คนที่กดลิงก์เก่ายังจองแล้วได้คอมตามเดิม */
    public function archiveLink(Request $request, int $link): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);
        $model = PartnerLink::where('partner_id', $partner->id)->findOrFail($link);
        $model->update(['archived_at' => now()]);

        return $this->success(null, 'เอาลิงก์ออกจากรายการแล้ว คนที่กดลิงก์นี้ยังจองแล้วได้คอมมิชชันตามปกติ');
    }

    /** พาร์ทเนอร์กดแชร์/คัดลอก — จดไว้เป็นหลักฐานว่าตั้งใจแชร์ */
    public function share(Request $request): JsonResponse
    {
        $partner = $request->user()->partner;
        abort_unless($partner, 404);

        $data = $request->validate([
            'link_id' => ['nullable', 'integer'],
            'platform' => ['nullable', 'string', 'max:16'],
        ]);
        $link = filled($data['link_id'] ?? null)
            ? PartnerLink::where('partner_id', $partner->id)->findOrFail($data['link_id'])
            : null;

        $this->tracker->recordShare($partner, $link, $data['platform'] ?? null, ClientChannel::fromRequest($request));

        return $this->success(null);
    }

    /**
     * มีคนเปิดลิงก์พาร์ทเนอร์ (เว็บ/แอป) — ไม่ต้องล็อกอิน ตอบสำเร็จเสมอ ไม่บอกว่าโค้ดมีจริงไหม
     */
    public function click(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'link' => ['nullable', 'string', 'max:20'],
            'visitor_id' => ['nullable', 'string', 'max:64'],
            'referrer' => ['nullable', 'string', 'max:500'],
            'client' => ['nullable', 'string', 'in:web,app,liff'],
        ]);

        $clickId = null;

        try {
            $event = $this->tracker->recordClick($data['code'], $data['link'] ?? null, [
                'visitor_id' => $data['visitor_id'] ?? null,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'referrer' => $data['referrer'] ?? null,
                'client' => $data['client'] ?? 'web',
                'user' => auth('sanctum')->user(),
            ]);

            // คนจริง (ไม่ใช่บอทพรีวิว) — ออก click_id ให้หน้าทริปส่งสัญญาณ "ดูจริง" กลับมา
            if ($event && $event->kind === PartnerLinkEvent::KIND_CLICK) {
                $clickId = $this->qualified->issue($event, filled($data['visitor_id'] ?? null));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        // ตอบรูปเดียวกันเสมอ ไม่บอกว่าโค้ดมีจริงไหม (click_id = null ก็ได้)
        return $this->success([
            'click_id' => $clickId,
            'engage_after' => PartnerRewardSettings::int('click_min_seconds'),
        ]);
    }

    /**
     * หน้าทริปบอกว่าคนที่เปิดลิงก์ดูหน้าจริง (อยู่ครบเวลาตอนหน้าเปิดอยู่ + เลื่อน/แตะ)
     * ไม่ต้องล็อกอิน — เซิร์ฟเวอร์ตัดสินเองทั้งหมด (QualifiedClickService)
     */
    public function engage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'click_id' => ['required', 'string', 'max:64'],
            'trip' => ['required', 'string', 'max:255'],
            'active_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'interactions' => ['required', 'integer', 'min:0', 'max:100000'],
            'webdriver' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $this->qualified->engage($data['click_id'], $data, [
                'user' => auth('sanctum')->user(),
                'user_agent' => $request->userAgent(),
            ]);
        } catch (\Throwable $e) {
            report($e);
            $result = ['status' => 'pending', 'note' => 'error'];
        }

        // ผู้เข้าชมไม่ต้องรู้ว่าได้เงินไหม — บอกแค่ว่าส่งต่อได้อีกหรือจบแล้ว
        return $this->success(['done' => $result['status'] !== 'pending']);
    }

    /**
     * ลิงก์สั้น /go/{token} ที่เปิดในแอป — แปลงเป็นโค้ด + หน้าปลายทาง (แอปจัดการต่อเหมือน ?partner=)
     */
    public function resolveShortLink(string $token): JsonResponse
    {
        $link = PartnerLink::with(['partner', 'trip:id,slug'])
            ->where('token', Str::lower(preg_replace('/[^A-Za-z0-9]/', '', $token)))
            ->first();

        if (! $link || ! $link->partner) {
            return $this->error('ไม่พบลิงก์นี้', 404);
        }

        return $this->success([
            'code' => $link->partner->code,
            'link' => $link->token,
            'path' => $link->path ?: '/',
            'trip_slug' => $link->trip?->slug,
            'url' => $link->url($link->partner),
        ]);
    }

    /** @return array<string, list<string>> */
    private static function utmRules(): array
    {
        return collect(PartnerLink::UTM_FIELDS)
            ->mapWithKeys(fn ($f) => [$f => ['nullable', 'string', 'max:60']])
            ->all();
    }

    public static function linkRow(PartnerLink $link, Partner $partner): array
    {
        return [
            'id' => $link->id,
            'label' => $link->label,
            'url' => $link->url($partner),
            'short_url' => $link->shortUrl(),
            'channel' => $link->utm_source,
            'qualified' => 0,
            'path' => $link->path,
            'utm_source' => $link->utm_source,
            'utm_medium' => $link->utm_medium,
            'utm_campaign' => $link->utm_campaign,
            'utm_content' => $link->utm_content,
            'trip_title' => $link->trip?->title,
            'archived' => (bool) $link->archived_at,
            'shares' => 0,
            'previews' => 0,
            'clicks' => 0,
            'bookings' => 0,
            'confirmed' => 0,
            'last_click_at' => null,
            'created_at' => $link->created_at?->toISOString(),
        ];
    }

    /** หน้าจองเช็คโค้ดก่อนส่ง — บอกชื่อพาร์ทเนอร์ให้ลูกค้ามั่นใจว่าพิมพ์ถูก */
    /**
     * ช่อง "รหัสผู้แนะนำ" ในหน้าจอง — ใบจองนี้จะนับให้พาร์ทเนอร์คนไหน
     *
     * ส่ง code = โค้ดที่จำจากลิงก์/ลูกค้าพิมพ์ · ไม่ส่ง code + ล็อกอินอยู่ = ดูว่าบัญชีนี้เคยกดลิงก์พาร์ทเนอร์ไว้ไหม
     * (partner_attributions — เปิดลิงก์ในเว็บ/LINE แล้วมาจองในแอป เซิร์ฟเวอร์ผูกให้เองตอนจองอยู่แล้ว)
     * source: code = จากโค้ดที่ส่งมา · account = จากบัญชี — หน้าจองโชว์ "แนะนำโดย …" แทนช่องให้กรอกรหัสซ้ำ
     * โค้ดของตัวเองไม่นับ (จองให้ตัวเองไม่ได้คอม) — ตอบ valid false เหมือนโค้ดที่ไม่มี
     */
    public function check(Request $request, PartnerRewardService $rewards): JsonResponse
    {
        $data = $request->validate(['code' => ['nullable', 'string', 'max:30']]);
        $user = auth('sanctum')->user();

        if (filled($data['code'] ?? null)) {
            $partner = Partner::findByCode($data['code']);
            if ($partner && $partner->isActive() && $partner->user_id !== $user?->id) {
                return $this->success([
                    'valid' => true,
                    'code' => $partner->code,
                    'display_name' => $partner->display_name,
                    'source' => 'code',
                ]);
            }
        }

        $attribution = $user ? $rewards->attributionFor($user) : null;
        if ($attribution) {
            return $this->success([
                'valid' => true,
                'code' => $attribution->partner->code,
                'display_name' => $attribution->partner->display_name,
                'source' => 'account',
            ]);
        }

        return $this->success(['valid' => false, 'code' => Partner::normalizeCode((string) ($data['code'] ?? ''))]);
    }

    /** @return list<string> */
    public static function creatorRules(float $minPayout): array
    {
        return [
            'โบนัสได้เมื่อทีมงานคัดเลือกโพสต์ของคุณ · โพสต์ที่ถูกซ่อนหรือลบก่อนโอนจะไม่ได้โบนัส',
            'คอมมิชชันได้เมื่อมีคนกด "ดูทริปนี้" จากโพสต์ของคุณแล้วจองและเดินทางจริง',
            'คอมมิชชันอนุมัติหลังวันเดินทางกลับ เมื่อลูกค้าชำระครบแล้ว · ยกเลิกหรือคืนเงินไม่มีคอมมิชชัน',
            $minPayout > 0
                ? 'โอนเมื่อยอดรอโอนครบ ฿'.number_format($minPayout).' ขึ้นไป · ยอดที่ยังไม่ครบสะสมไว้รอบถัดไป'
                : 'โอนรวมเป็นรอบ',
        ];
    }

    public static function commissionRow(PartnerCommission $c): array
    {
        return [
            'id' => $c->id,
            'trip_post_id' => $c->trip_post_id,
            'booking_ref' => $c->booking_ref,
            'trip_title' => $c->trip_title,
            'departure_date' => $c->departure_date?->toDateString(),
            'type' => $c->type,
            'status' => $c->status,
            'seats' => $c->seats,
            'base_amount' => (float) $c->base_amount,
            'rate_label' => in_array($c->type, PartnerCommission::ACTIVITY_TYPES, true)
                ? number_format($c->seats).' รายการ'
                : ($c->type === PartnerCommission::TYPE_CAMPAIGN_BONUS
                ? 'โบนัสแคมเปญ'
                : ($c->rate_type === PartnerCommission::RATE_FIXED
                ? 'โบนัส'
                : Partner::formatRate($c->rate_type, (float) $c->rate).($c->rate_cap !== null ? ' (สูงสุด ฿'.number_format((float) $c->rate_cap).')' : ''))),
            'amount' => (float) $c->amount,
            'approved_at' => $c->approved_at?->toISOString(),
            'void_reason' => $c->void_reason,
            'payout_id' => $c->payout_id,
            'created_at' => $c->created_at?->toISOString(),
        ];
    }

    public static function maskedAccount(Partner $partner): ?array
    {
        $account = $partner->payout_account;

        if (! is_array($account) || blank($account['number'] ?? null)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', (string) $account['number']);

        return [
            'bank' => $account['bank'] ?? '',
            'number_masked' => 'xxx-'.substr($digits, -4),
            'name' => $account['name'] ?? '',
        ];
    }
}
