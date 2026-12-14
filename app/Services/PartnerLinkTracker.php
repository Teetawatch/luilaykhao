<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerLink;
use App\Models\PartnerLinkEvent;
use App\Models\Trip;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ติดตามลิงก์พาร์ทเนอร์ — ตอบสามคำถามของเจ้าของ:
 *
 * 1. แชร์ไปจริงไหม — share = พาร์ทเนอร์กดปุ่มแชร์ (ตั้งใจแชร์) · preview = เซิร์ฟเวอร์ของ
 *    LINE/Facebook/X/Telegram มาดึงพรีวิวลิงก์ = ลิงก์ถูกวางในแชทหรือโพสต์จริง (บันทึกฝั่ง
 *    เซิร์ฟเวอร์ใน route หน้าเว็บ เพราะบอทพวกนี้ไม่รัน JavaScript)
 * 2. มีคนกดจริงไหม — click หนึ่งแถวต่อ "คน" (เครื่อง) ต่อวันต่อลิงก์ เปิดซ้ำนับเป็น hits
 *    ไม่นับ: บอท, พาร์ทเนอร์กดเอง (self), IP เดียวกันเปิดหลายเครื่องผิดปกติ (suspect)
 *    แพลตฟอร์มดูจาก in-app browser (LINE/Facebook/IG/TikTok) แล้วจึง referrer
 * 3. จองจากลิงก์จริงไหม — ใบจองที่ผูก partner_id (+ partner_link_id ถ้ามาจากลิงก์ติดตาม)
 *
 * พาร์ทเนอร์เห็นแค่ตัวเลขรวม ไม่เห็นว่าใครกด · ไม่เก็บ IP ตรง ๆ (hash พร้อม app key)
 */
class PartnerLinkTracker
{
    public const PERIODS = [7, 30, 90];

    /** คนละเครื่องแต่ IP เดียวกันเปิดลิงก์ของพาร์ทเนอร์คนเดียวกันเกินนี้ในวันเดียว = ปั๊มคลิก
     *  (ตั้งสูงไว้เพราะเน็ตมือถือไทยใช้ IP ร่วมกันเยอะ) */
    public const SUSPECT_VISITORS_PER_IP = 10;

    public const MAX_LINKS = 200;

    private const TOKEN_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    private const TZ = 'Asia/Bangkok';

    /** ช่องทางให้เลือกในตัวสร้างลิงก์ → utm_source = key, utm_medium = medium */
    public const LINK_CHANNELS = [
        'facebook' => ['label' => 'Facebook', 'medium' => 'social'],
        'line' => ['label' => 'LINE', 'medium' => 'chat'],
        'tiktok' => ['label' => 'TikTok', 'medium' => 'social'],
        'instagram' => ['label' => 'Instagram', 'medium' => 'social'],
        'youtube' => ['label' => 'YouTube', 'medium' => 'video'],
        'x' => ['label' => 'X', 'medium' => 'social'],
        'blog' => ['label' => 'บล็อก/เว็บไซต์', 'medium' => 'referral'],
        'other' => ['label' => 'อื่น ๆ', 'medium' => 'referral'],
    ];

    /**
     * ทริปที่เลือกทำลิงก์ได้ — ค้นจากชื่อ/จังหวัด ไม่ค้น = ทริปยอดนิยม
     *
     * @return list<array<string, mixed>>
     */
    public function linkTripOptions(?string $q = null): array
    {
        $term = trim((string) $q);

        return Trip::where('status', 'active')
            ->when($term !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('title', 'like', '%'.$term.'%')
                ->orWhere('province', 'like', '%'.$term.'%')
                ->orWhere('location', 'like', '%'.$term.'%')))
            ->orderByDesc('views_count')
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'title', 'slug', 'province', 'location', 'thumbnail_image', 'cover_image', 'card_image', 'card_image_source'])
            ->map(fn (Trip $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'slug' => $t->slug,
                'place' => $t->province ?: $t->location,
                'image' => $t->cardImageUrl() ?: $t->cardImageSource(),
            ])
            ->values()
            ->all();
    }

    /** @return list<array{key: string, label: string}> */
    public static function linkChannelOptions(): array
    {
        return collect(self::LINK_CHANNELS)
            ->map(fn ($c, $key) => ['key' => $key, 'label' => $c['label']])
            ->values()
            ->all();
    }

    /** ชื่อแพลตฟอร์มที่พาร์ทเนอร์/ทีมงานเห็น */
    public const PLATFORM_LABELS = [
        'line' => 'LINE',
        'facebook' => 'Facebook',
        'messenger' => 'Messenger',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'threads' => 'Threads',
        'x' => 'X (Twitter)',
        'youtube' => 'YouTube',
        'telegram' => 'Telegram',
        'whatsapp' => 'WhatsApp',
        'discord' => 'Discord',
        'pantip' => 'Pantip',
        'google' => 'Google',
        'web' => 'เว็บไซต์อื่น',
        'app' => 'แอปลุยเลเขา',
        'copy' => 'คัดลอกลิงก์',
        'direct' => 'เปิดตรง / ไม่ทราบที่มา',
        'other' => 'อื่น ๆ',
    ];

    /** ปุ่มแชร์ที่หน้าพาร์ทเนอร์ส่งมาได้ */
    public const SHARE_PLATFORMS = ['line', 'facebook', 'messenger', 'x', 'copy', 'other'];

    // ── บันทึก ─────────────────────────────────────────────────────

    /**
     * คนเปิดลิงก์ (เว็บส่งมาจาก router / แอปส่งมาตอนเปิด deep link)
     *
     * @param  array{visitor_id?: ?string, ip?: ?string, user_agent?: ?string, referrer?: ?string, client?: ?string, user?: ?User}  $context
     */
    public function recordClick(?string $code, ?string $linkToken, array $context): ?PartnerLinkEvent
    {
        $partner = Partner::findByCode($code);
        if (! $partner) {
            return null;
        }

        $ua = (string) ($context['user_agent'] ?? '');

        // บอทพรีวิวที่หลุดมาทางนี้ (แทบไม่เกิด — บอทไม่รัน JS) ยังเป็นหลักฐานการแชร์
        if ($platform = self::previewPlatform($ua)) {
            return $this->recordPreview($partner, $this->linkFor($partner, $linkToken), $platform);
        }
        if (self::isBot($ua)) {
            return null;
        }

        $link = $this->linkFor($partner, $linkToken);
        $day = self::today();
        $ip = (string) ($context['ip'] ?? '');
        $visitorId = self::cleanVisitorId($context['visitor_id'] ?? null);
        $visitorHash = self::hash($visitorId !== null ? 'v:'.$visitorId : 'ip:'.$ip.'|'.$ua);
        $ipHash = $ip !== '' ? self::hash('ip:'.$ip) : null;
        $user = $context['user'] ?? null;
        $client = in_array($context['client'] ?? null, ['web', 'app', 'liff'], true) ? $context['client'] : 'web';

        $existing = PartnerLinkEvent::where('partner_id', $partner->id)
            ->where('kind', PartnerLinkEvent::KIND_CLICK)
            ->where('visitor_hash', $visitorHash)
            ->whereDate('day', $day)
            ->when($link, fn ($q) => $q->where('partner_link_id', $link->id), fn ($q) => $q->whereNull('partner_link_id'))
            ->first();

        if ($user) {
            // บัญชีที่ล็อกอินอยู่ — จองจากเครื่อง/แอปอื่นภายหลังยังผูกกับคลิกล่าสุดนี้ได้
            app(PartnerRewardService::class)->rememberAttribution($user, $partner, $link?->id);
        }

        if ($existing) {
            $existing->increment('hits');

            return $existing;
        }

        $referrerHost = self::referrerHost($context['referrer'] ?? null);

        return PartnerLinkEvent::create([
            'partner_id' => $partner->id,
            'partner_link_id' => $link?->id,
            'kind' => PartnerLinkEvent::KIND_CLICK,
            'day' => $day,
            'platform' => self::platformOf($ua, $referrerHost, $client),
            'visitor_hash' => $visitorHash,
            'ip_hash' => $ipHash,
            'ua_hash' => $ua !== '' ? self::hash('ua:'.$ua) : null,
            'trip_id' => $link?->trip_id,
            'referrer_host' => $referrerHost,
            'client' => $client,
            'user_id' => $user?->id,
            'flag' => $this->flagFor($partner, $user, $visitorHash, $ipHash, $day),
        ]);
    }

    /**
     * หน้าเว็บถูกเปิดด้วย ?partner= — ถ้าเป็นบอทพรีวิวของแอปแชท/โซเชียล จดว่าลิงก์ถูกวางที่นั่น
     * เรียกจาก route หน้าเว็บทุกหน้า จึงต้องถูกและไม่โยนข้อผิดพลาดเด็ดขาด
     */
    public function capturePreview(Request $request): void
    {
        $code = $request->query('partner');
        if (! is_string($code) || $code === '') {
            return;
        }

        $platform = self::previewPlatform($request->userAgent());
        if (! $platform) {
            return;
        }

        try {
            $partner = Partner::findByCode($code);
            if ($partner) {
                $token = $request->query('pl');
                $this->recordPreview($partner, $this->linkFor($partner, is_string($token) ? $token : null), $platform);
            }
        } catch (\Throwable $e) {
            Log::warning('Partner preview capture failed', ['message' => $e->getMessage()]);
        }
    }

    /** หนึ่งแถวต่อแพลตฟอร์มต่อลิงก์ต่อวัน — ดึงซ้ำในวันเดียวกันนับ hits */
    public function recordPreview(Partner $partner, ?PartnerLink $link, string $platform): PartnerLinkEvent
    {
        $day = self::today();

        $existing = PartnerLinkEvent::where('partner_id', $partner->id)
            ->where('kind', PartnerLinkEvent::KIND_PREVIEW)
            ->where('platform', $platform)
            ->whereDate('day', $day)
            ->when($link, fn ($q) => $q->where('partner_link_id', $link->id), fn ($q) => $q->whereNull('partner_link_id'))
            ->first();

        if ($existing) {
            $existing->increment('hits');

            return $existing;
        }

        return PartnerLinkEvent::create([
            'partner_id' => $partner->id,
            'partner_link_id' => $link?->id,
            'kind' => PartnerLinkEvent::KIND_PREVIEW,
            'day' => $day,
            'platform' => $platform,
        ]);
    }

    /** พาร์ทเนอร์กดปุ่มแชร์/คัดลอกในหน้าของตัวเอง */
    public function recordShare(Partner $partner, ?PartnerLink $link, ?string $platform, ?string $client = null): PartnerLinkEvent
    {
        return PartnerLinkEvent::create([
            'partner_id' => $partner->id,
            'partner_link_id' => $link?->id,
            'kind' => PartnerLinkEvent::KIND_SHARE,
            'day' => self::today(),
            'platform' => in_array($platform, self::SHARE_PLATFORMS, true) ? $platform : 'other',
            'client' => in_array($client, ['web', 'app'], true) ? $client : null,
            'user_id' => $partner->user_id,
        ]);
    }

    private function flagFor(Partner $partner, ?User $user, string $visitorHash, ?string $ipHash, string $day): ?string
    {
        if ($user && $user->id === $partner->user_id) {
            return PartnerLinkEvent::FLAG_SELF;
        }

        // เครื่องนี้เคยถูกจับได้ว่าเป็นของพาร์ทเนอร์ (ตอนล็อกอินอยู่) — ออกจากระบบแล้วกดก็ยังเป็นตัวเอง
        $knownSelf = PartnerLinkEvent::where('partner_id', $partner->id)
            ->where('visitor_hash', $visitorHash)
            ->where('flag', PartnerLinkEvent::FLAG_SELF)
            ->exists();
        if ($knownSelf) {
            return PartnerLinkEvent::FLAG_SELF;
        }

        if ($ipHash) {
            $sameIp = PartnerLinkEvent::where('partner_id', $partner->id)
                ->where('kind', PartnerLinkEvent::KIND_CLICK)
                ->where('ip_hash', $ipHash)
                ->whereDate('day', $day)
                ->distinct()
                ->count('visitor_hash');

            if ($sameIp >= self::SUSPECT_VISITORS_PER_IP) {
                return PartnerLinkEvent::FLAG_SUSPECT;
            }
        }

        return null;
    }

    // ── ลิงก์ติดตาม ────────────────────────────────────────────────

    public function linkFor(Partner $partner, ?string $token): ?PartnerLink
    {
        $token = Str::lower(preg_replace('/[^A-Za-z0-9]/', '', (string) $token));

        return $token === '' ? null : PartnerLink::where('partner_id', $partner->id)->where('token', $token)->first();
    }

    /**
     * ทำลิงก์ติดตามใหม่ — url = ลิงก์หน้าไหนก็ได้ในเว็บของเรา (ว่าง = หน้าแรก)
     *
     * @param  array{url?: ?string, label?: ?string, utm_source?: ?string, utm_medium?: ?string, utm_campaign?: ?string, utm_content?: ?string}  $data
     */
    public function createLink(Partner $partner, array $data): PartnerLink
    {
        if (PartnerLink::where('partner_id', $partner->id)->whereNull('archived_at')->count() >= self::MAX_LINKS) {
            throw new \Exception('มีลิงก์ติดตามครบ '.self::MAX_LINKS.' ลิงก์แล้ว ลบลิงก์ที่ไม่ใช้ก่อน');
        }

        // ตัวสร้างลิงก์ (เฟส 2): เลือกทริปจากรายการ แทนการวาง URL เอง
        if (filled($data['trip_id'] ?? null)) {
            $trip = Trip::where('status', 'active')->find((int) $data['trip_id'], ['id', 'title', 'slug']);
            if (! $trip) {
                throw new \Exception('ไม่พบทริปนี้ หรือทริปปิดขายแล้ว');
            }
            $path = '/trips/'.$trip->slug;
        } else {
            $path = $this->pathFromUrl($data['url'] ?? null);
            $trip = $this->tripForPath($path);
        }

        // ช่องทางที่จะโพสต์ → เติม utm_source/utm_medium ให้ (ที่พาร์ทเนอร์พิมพ์เองชนะ)
        $channel = self::LINK_CHANNELS[$data['channel'] ?? ''] ?? null;
        if ($channel) {
            $data['utm_source'] = filled($data['utm_source'] ?? null) ? $data['utm_source'] : $data['channel'];
            $data['utm_medium'] = filled($data['utm_medium'] ?? null) ? $data['utm_medium'] : $channel['medium'];
            $data['label'] = filled($data['label'] ?? null) ? $data['label'] : $channel['label'].($trip ? ' · '.$trip->title : '');
        }

        return PartnerLink::create([
            'partner_id' => $partner->id,
            'token' => $this->generateToken(),
            'path' => $path,
            'trip_id' => $trip?->id,
            'label' => filled($data['label'] ?? null) ? Str::limit(trim($data['label']), 80, '') : null,
        ] + self::cleanUtm($data));
    }

    /**
     * UTM ที่พาร์ทเนอร์ตั้งให้ลิงก์ (ไว้แยกผลตามช่องทางในเครื่องมือวิเคราะห์) — ตัวอักษรปลอดภัยเท่านั้น
     *
     * @return array<string, ?string>
     */
    public static function cleanUtm(array $data): array
    {
        $out = [];
        foreach (PartnerLink::UTM_FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $value = Str::limit(trim(preg_replace('/[^\p{L}\p{N}_.\-]+/u', '_', (string) $data[$field]), '_'), 60, '');
            $out[$field] = $value === '' ? null : Str::lower($value);
        }

        return $out;
    }

    /** ตัดเหลือแค่ path ในเว็บของเรา (ไม่รับลิงก์เว็บอื่น) */
    public function pathFromUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '/';
        }

        if (str_starts_with($url, '/')) {
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
        } else {
            $parts = parse_url(preg_match('#^https?://#i', $url) ? $url : 'https://'.$url);
            $host = self::bareHost($parts['host'] ?? '');
            if ($host === '' || ! in_array($host, self::ownHosts(), true)) {
                throw new \Exception('ใช้ได้เฉพาะลิงก์ในเว็บของเรา');
            }
            $path = $parts['path'] ?? '/';
        }

        $path = '/'.ltrim(preg_replace('#/+#', '/', $path), '/');

        return Str::limit($path, 255, '');
    }

    private function tripForPath(string $path): ?Trip
    {
        if (! preg_match('#^(?:/(?:en|zh))?/trips/([^/?\#]+)#', $path, $m)) {
            return null;
        }

        return Trip::where('slug', urldecode($m[1]))->first(['id', 'title', 'slug']);
    }

    private function generateToken(): string
    {
        do {
            $token = '';
            for ($i = 0; $i < 8; $i++) {
                $token .= self::TOKEN_ALPHABET[random_int(0, strlen(self::TOKEN_ALPHABET) - 1)];
            }
        } while (PartnerLink::where('token', $token)->exists());

        return $token;
    }

    // ── ตัวเลข ─────────────────────────────────────────────────────

    /**
     * ผลของลิงก์ในช่วง N วันล่าสุด (นับวันไทย รวมวันนี้)
     *
     * @return array<string, mixed>
     */
    public function stats(Partner $partner, int $days, bool $forAdmin = false): array
    {
        $days = in_array($days, self::PERIODS, true) ? $days : 30;
        $today = Carbon::now(self::TZ)->startOfDay();
        $from = $today->copy()->subDays($days - 1);
        $fromUtc = $from->copy()->setTimezone(config('app.timezone'));

        $events = PartnerLinkEvent::where('partner_id', $partner->id)
            ->whereDate('day', '>=', $from->toDateString())
            ->get(['id', 'partner_link_id', 'kind', 'day', 'platform', 'flag', 'hits', 'quality', 'created_at']);

        $clicks = $events->where('kind', PartnerLinkEvent::KIND_CLICK);
        $counted = $clicks->whereNull('flag');
        $shares = $events->where('kind', PartnerLinkEvent::KIND_SHARE);
        $previews = $events->where('kind', PartnerLinkEvent::KIND_PREVIEW);

        $bookings = Booking::where('partner_id', $partner->id)
            ->where('created_at', '>=', $fromUtc)
            ->withCount('passengers')
            ->with('schedule:id,trip_id,departure_date', 'schedule.trip:id,title')
            ->get(['id', 'booking_ref', 'status', 'partner_source', 'partner_link_id', 'schedule_id', 'created_at']);

        $sold = fn (Collection $rows) => $rows->whereIn('status', PartnerService::EARNING_STATUSES);
        $commission = (float) PartnerCommission::whereIn('booking_id', $bookings->pluck('id'))
            ->where('type', PartnerCommission::TYPE_COMMISSION)
            ->where('status', '!=', PartnerCommission::STATUS_VOID)
            ->sum('amount');

        $clickCount = $counted->count();
        $bookingCount = $bookings->count();
        // อัตราจองคิดเฉพาะใบที่มาจากการกดลิงก์ (ไม่รวมพิมพ์โค้ดเอง/ทีมงานผูก)
        $fromLinks = $bookings->whereIn('partner_source', ['link', 'post'])->count();

        $result = [
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $today->toDateString(),
            'funnel' => [
                'shares' => $shares->count(),
                // วันที่ × แพลตฟอร์ม × ลิงก์ ที่บอทพรีวิวมาดึง = จำนวนครั้งที่พบว่าลิงก์ถูกวาง
                'previews' => $previews->count(),
                'clicks' => $clickCount,
                'bookings' => $bookingCount,
                'confirmed' => $sold($bookings)->count(),
                'seats' => (int) $sold($bookings)->sum('passengers_count'),
                'commission' => round($commission, 2),
                // คนที่จองต่อคนที่กด (%)
                'conversion' => $clickCount > 0 ? round(min($fromLinks, $clickCount) / $clickCount * 100, 1) : null,
            ],
            'clicks_detail' => [
                'people' => $clickCount,
                'opens' => (int) $counted->sum('hits'),
                'self' => $clicks->where('flag', PartnerLinkEvent::FLAG_SELF)->count(),
                'suspect' => $clicks->where('flag', PartnerLinkEvent::FLAG_SUSPECT)->count(),
                // ขั้นของคลิก (QualifiedClickService) — raw = ทุกการเปิด รวมที่ไม่นับ
                'raw' => (int) $clicks->sum('hits'),
                'unique' => $clickCount,
                'pending' => $counted->whereNull('quality')->count(),
                'qualified' => $clicks->whereIn('quality', [
                    PartnerLinkEvent::QUALITY_QUALIFIED, PartnerLinkEvent::QUALITY_REWARDED, PartnerLinkEvent::QUALITY_REVIEW,
                ])->count(),
                'rewarded' => $clicks->whereIn('quality', [PartnerLinkEvent::QUALITY_REWARDED, PartnerLinkEvent::QUALITY_REVIEW])->count(),
                'rejected' => $clicks->where('quality', PartnerLinkEvent::QUALITY_REJECTED)->count(),
            ],
            'bookings_detail' => [
                'pending' => $bookings->where('status', 'pending')->count(),
                'confirmed' => $sold($bookings)->count(),
                'cancelled' => $bookings->whereIn('status', PartnerService::ENDED_STATUSES)->count(),
                'by_source' => collect(PartnerService::SOURCES)
                    ->mapWithKeys(fn ($s) => [$s => $bookings->where('partner_source', $s)->count()])
                    ->all(),
            ],
            'platforms' => $this->platformRows($shares, $previews, $counted),
            // หลักฐานว่าลิงก์ไปโผล่ที่ไหนบ้าง — ครั้งแรก/ล่าสุดที่บอทพรีวิวมาดึง
            'seen_in' => $previews->groupBy('platform')->map(fn (Collection $rows, $platform) => [
                'platform' => $platform,
                'label' => self::PLATFORM_LABELS[$platform] ?? $platform,
                'first_at' => $rows->min('created_at')?->toISOString(),
                'last_at' => $rows->max('created_at')?->toISOString(),
            ])->sortBy('first_at')->values()->all(),
            'daily' => $this->dailyRows($from, $days, $counted, $bookings),
            'links' => $this->linkRows($partner, $events, $bookings, $sold),
        ];

        if ($forAdmin) {
            $linkLabels = PartnerLink::whereIn('id', $bookings->pluck('partner_link_id')->filter()->unique())
                ->pluck('label', 'id');
            $result['bookings'] = $bookings->sortByDesc('created_at')->take(100)->map(fn (Booking $b) => [
                'booking_ref' => $b->booking_ref,
                'status' => $b->status,
                'source' => $b->partner_source,
                'seats' => (int) $b->passengers_count,
                'trip_title' => $b->schedule?->trip?->title,
                'departure_date' => $b->schedule?->departure_date?->toDateString(),
                'link_id' => $b->partner_link_id,
                'link_label' => $b->partner_link_id ? ($linkLabels[$b->partner_link_id] ?? 'ลิงก์ติดตาม') : null,
                'created_at' => $b->created_at?->toISOString(),
            ])->values()->all();
        }

        return $result;
    }

    private function platformRows(Collection $shares, Collection $previews, Collection $clicks): array
    {
        $keys = $shares->pluck('platform')->merge($previews->pluck('platform'))->merge($clicks->pluck('platform'))
            ->filter()->unique();

        return $keys->map(fn ($p) => [
            'platform' => $p,
            'label' => self::PLATFORM_LABELS[$p] ?? $p,
            'shares' => $shares->where('platform', $p)->count(),
            'previews' => $previews->where('platform', $p)->count(),
            'clicks' => $clicks->where('platform', $p)->count(),
        ])->sortByDesc(fn ($r) => $r['clicks'] * 1000 + $r['previews'] * 10 + $r['shares'])->values()->all();
    }

    private function dailyRows(Carbon $from, int $days, Collection $clicks, Collection $bookings): array
    {
        $clicksByDay = $clicks->groupBy(fn ($e) => Carbon::parse($e->day)->toDateString())->map->count();
        $bookingsByDay = $bookings->groupBy(fn ($b) => $b->created_at->copy()->setTimezone(self::TZ)->toDateString())->map->count();

        $rows = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $from->copy()->addDays($i)->toDateString();
            $rows[] = ['date' => $date, 'clicks' => (int) ($clicksByDay[$date] ?? 0), 'bookings' => (int) ($bookingsByDay[$date] ?? 0)];
        }

        return $rows;
    }

    private function linkRows(Partner $partner, Collection $events, Collection $bookings, \Closure $sold): array
    {
        $links = PartnerLink::where('partner_id', $partner->id)
            ->where(fn ($q) => $q->whereNull('archived_at')->orWhereIn('id', $events->pluck('partner_link_id')->filter()->unique()))
            ->with('trip:id,title')
            ->latest('id')
            ->get();

        $row = function (?PartnerLink $link) use ($partner, $events, $bookings, $sold) {
            $id = $link?->id;
            $mine = $events->where('partner_link_id', $id);
            $clicks = $mine->where('kind', PartnerLinkEvent::KIND_CLICK)->whereNull('flag');
            // ลิงก์หลักรวมใบที่มาจากลิงก์ธรรมดา/โพสต์ แต่ไม่รวมใบที่พิมพ์โค้ดหรือทีมงานผูก
            $mineBookings = $link
                ? $bookings->where('partner_link_id', $id)
                : $bookings->whereNull('partner_link_id')->whereIn('partner_source', ['link', 'post']);

            return [
                'id' => $id,
                'label' => $link?->label,
                'url' => $link ? $link->url($partner) : $partner->shareUrl(),
                'short_url' => $link?->shortUrl(),
                'channel' => $link?->utm_source,
                'qualified' => $mine->where('kind', PartnerLinkEvent::KIND_CLICK)->whereIn('quality', [
                    PartnerLinkEvent::QUALITY_QUALIFIED, PartnerLinkEvent::QUALITY_REWARDED, PartnerLinkEvent::QUALITY_REVIEW,
                ])->count(),
                'path' => $link?->path ?? '/',
                'trip_title' => $link?->trip?->title,
                'archived' => (bool) $link?->archived_at,
                'shares' => $mine->where('kind', PartnerLinkEvent::KIND_SHARE)->count(),
                'previews' => $mine->where('kind', PartnerLinkEvent::KIND_PREVIEW)->count(),
                'clicks' => $clicks->count(),
                'bookings' => $mineBookings->count(),
                'confirmed' => $sold($mineBookings)->count(),
                'last_click_at' => $clicks->max('created_at')?->toISOString(),
                'created_at' => $link?->created_at?->toISOString(),
            ];
        };

        return collect([$row(null)])->merge($links->map(fn (PartnerLink $l) => $row($l)))->values()->all();
    }

    // ── ตรวจจับ ────────────────────────────────────────────────────

    /** บอทที่ดึงพรีวิวลิงก์เมื่อมีคนวางลิงก์ในแชท/โพสต์ — คืนแพลตฟอร์ม (null = ไม่ใช่) */
    public static function previewPlatform(?string $ua): ?string
    {
        $ua = (string) $ua;
        if ($ua === '') {
            return null;
        }

        return match (true) {
            // LINE ดึงพรีวิวด้วย UA ของ Facebook ต่อท้าย line-poker — ต้องเช็คก่อน Facebook
            (bool) preg_match('/line-poker|Linespider/i', $ua) => 'line',
            (bool) preg_match('/facebookexternalhit|Facebot|meta-externalagent/i', $ua) => 'facebook',
            (bool) preg_match('/Twitterbot/i', $ua) => 'x',
            (bool) preg_match('/TelegramBot/i', $ua) => 'telegram',
            (bool) preg_match('/WhatsApp/i', $ua) => 'whatsapp',
            (bool) preg_match('/Discordbot/i', $ua) => 'discord',
            default => null,
        };
    }

    /** บอท/สคริปต์อื่น (search engine, curl, headless) — ไม่นับเป็นคน */
    public static function isBot(?string $ua): bool
    {
        $ua = trim((string) $ua);

        return $ua === ''
            || (bool) preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|wget|python|httpclient|okhttp|go-http|java\/|headless|phantom|lighthouse|scrapy|axios|node-fetch|guzzle/i', $ua);
    }

    /** คนกดมาจากไหน — in-app browser ก่อน (แม่นกว่า) แล้วจึง referrer */
    public static function platformOf(?string $ua, ?string $referrerHost, ?string $client = null): string
    {
        $ua = (string) $ua;

        $fromUa = match (true) {
            (bool) preg_match('/\bLine\//i', $ua) => 'line',
            (bool) preg_match('/FBAN\/Messenger|FB_IAB\/MESSENGER|MessengerForiOS|MessengerLite|Orca-Android/i', $ua) => 'messenger',
            (bool) preg_match('/FBAN|FBAV|FB_IAB|FBIOS/i', $ua) => 'facebook',
            (bool) preg_match('/Instagram/i', $ua) => 'instagram',
            (bool) preg_match('/Barcelona|Threads/i', $ua) => 'threads',
            (bool) preg_match('/musical_ly|BytedanceWebview|TikTok|trill_/i', $ua) => 'tiktok',
            (bool) preg_match('/\bTwitter/i', $ua) => 'x',
            default => null,
        };
        if ($fromUa) {
            return $fromUa;
        }

        if ($client === 'liff') {
            return 'line';
        }

        $host = (string) $referrerHost;
        if ($host !== '') {
            return match (true) {
                (bool) preg_match('/(^|\.)(facebook\.com|fb\.com|fb\.me)$/', $host) => 'facebook',
                (bool) preg_match('/(^|\.)messenger\.com$/', $host) => 'messenger',
                (bool) preg_match('/(^|\.)instagram\.com$/', $host) => 'instagram',
                (bool) preg_match('/(^|\.)threads\.(net|com)$/', $host) => 'threads',
                (bool) preg_match('/(^|\.)(tiktok\.com)$/', $host) => 'tiktok',
                (bool) preg_match('/(^|\.)(t\.co|twitter\.com|x\.com)$/', $host) => 'x',
                (bool) preg_match('/(^|\.)(line\.me|line-apps\.com|lin\.ee)$/', $host) => 'line',
                (bool) preg_match('/(^|\.)(youtube\.com|youtu\.be)$/', $host) => 'youtube',
                (bool) preg_match('/(^|\.)pantip\.com$/', $host) => 'pantip',
                (bool) preg_match('/(^|\.)google\.[a-z.]+$/', $host) => 'google',
                default => 'web',
            };
        }

        return $client === 'app' ? 'app' : 'direct';
    }

    /** host ของ referrer ที่ไม่ใช่เว็บเราเอง (null = ไม่มี/เป็นเว็บเรา) */
    public static function referrerHost(?string $referrer): ?string
    {
        $host = self::bareHost((string) parse_url(trim((string) $referrer), PHP_URL_HOST));

        if ($host === '' || in_array($host, self::ownHosts(), true)) {
            return null;
        }

        return Str::limit($host, 100, '');
    }

    private static function bareHost(string $host): string
    {
        $host = Str::lower(trim($host));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /** @return list<string> */
    private static function ownHosts(): array
    {
        return array_values(array_unique(array_filter([
            self::bareHost((string) parse_url((string) config('app.frontend_url'), PHP_URL_HOST)),
            self::bareHost((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
        ])));
    }

    private static function cleanVisitorId(mixed $id): ?string
    {
        $id = is_string($id) ? trim($id) : '';

        return preg_match('/^[A-Za-z0-9_-]{8,64}$/', $id) ? $id : null;
    }

    private static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private static function today(): string
    {
        return Carbon::now(self::TZ)->toDateString();
    }
}
