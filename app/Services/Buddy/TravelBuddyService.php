<?php

namespace App\Services\Buddy;

use App\Models\Booking;
use App\Models\Trip;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\MyTripAssistantService;
use App\Support\AppLocale;
use App\Support\ClaudeJson;
use App\Support\PickupWaitPolicy;
use App\Support\ThaiDate;

/**
 * น้องนำทาง — Your AI Travel Buddy เพื่อนคู่ใจทุกการเดินทาง
 *
 * ผู้ช่วยตัวเดียวที่รวมสองตัวเดิมเข้าด้วยกัน:
 * - คนยังไม่ล็อกอิน: แนะนำทริปจากแคตตาล็อกที่เปิดจองจริง (แบบ TripConciergeService)
 * - คนล็อกอินแล้ว: ตอบเรื่องการจองของตัวเองได้ด้วย (ข้อมูลชุดเดียวกับ MyTripAssistantService)
 * - รู้ว่าลูกค้าเปิดหน้าไหนอยู่ (หน้าทริป = ตอบเรื่องทริปนั้นได้ละเอียด)
 *
 * กฎเหล็กชุดเดิม: ตอบจากข้อมูลที่ส่งไปเท่านั้น โมเดลเลือกได้แค่ slug/ปุ่มจากรายการปิด
 * การ์ดทริป (ราคา ที่นั่ง วันที่) สร้างจากฐานข้อมูลเสมอ ไม่ใช่จากข้อความของโมเดล
 *
 * คำถามเที่ยวทั่วไปที่ไม่มีทริปตรง: เจ้าของเลือก (2026-12-20) ให้ "ตอบสั้น ๆ แล้วพาไป
 * ทริปที่ใกล้เคียง" ไม่ใช่ปฏิเสธ
 */
class TravelBuddyService
{
    public const NAME = 'น้องนำทาง';

    /** จำนวนข้อความย้อนหลังที่ส่งกลับไปเป็นบริบท (นับทั้งฝั่งผู้ใช้และผู้ช่วย) */
    private const MAX_HISTORY = 12;

    /** หน้าที่หน้าบ้านบอกได้ว่าลูกค้าอยู่ตรงไหน — ค่าอื่นถือเป็น other */
    public const PAGES = ['home', 'trips', 'trip', 'booking', 'my_bookings', 'stays', 'van_hire', 'other'];

    /**
     * ปุ่มลัดของคนที่ล็อกอิน — ชุดเดียวกับผู้ช่วยส่วนตัวเดิม (แอปแมปเป็นหน้าจออยู่แล้ว)
     * บวก my_bookings สำหรับคำถามที่ไม่เจาะจงใบจอง
     */
    public const MEMBER_ACTIONS = [
        'booking_detail' => 'ดูใบจอง',
        'payment' => 'ชำระเงิน',
        'pickup' => 'จุดรับ',
        'itinerary' => 'กำหนดการ',
        'checklist' => 'เช็กของ',
        'weather' => 'สภาพอากาศ',
        'trip_day' => 'วันเดินทาง',
        'chat' => 'ห้องแชท',
        'my_bookings' => 'การจองของฉัน',
        'support' => 'คุยกับทีมงาน',
    ];

    /** ปุ่มลัดของคนที่ยังไม่ล็อกอิน */
    public const GUEST_ACTIONS = [
        'support' => 'คุยกับทีมงาน',
        'login' => 'เข้าสู่ระบบเพื่อดูการจอง',
    ];

    public function __construct(
        private TripCatalogForAi $catalog,
        private TravelBuddyMeter $meter,
        private MyTripAssistantService $myTrips,
    ) {}

    public static function enabled(): bool
    {
        return (bool) config('travel_buddy.enabled', true);
    }

    /**
     * คำทักทาย + คำถามแนะนำตามหน้าที่เปิดอยู่ — ไม่เรียกโมเดล ไม่มีค่าใช้จ่าย
     *
     * @return array<string, mixed>
     */
    public function hello(?User $user, string $page = 'other', ?string $tripSlug = null): array
    {
        $page = in_array($page, self::PAGES, true) ? $page : 'other';
        $trip = $page === 'trip' && $tripSlug ? Trip::where('slug', $tripSlug)->where('status', 'active')->first() : null;
        $name = $user ? trim((string) ($user->nickname ?: $user->name)) : '';

        $greeting = $name !== ''
            ? __('สวัสดีครับคุณ:name น้องนำทางยินดีช่วยวางแผนเที่ยวครับ มีอะไรให้ช่วย บอกได้เลยนะครับ', ['name' => $name])
            : __('สวัสดีครับ น้องนำทางยินดีให้บริการครับ อยากไปเที่ยวแบบไหน สอบถามได้เลยนะครับ');

        $suggestions = [];

        if ($trip) {
            $suggestions = [
                __('ทริปนี้เหมาะกับมือใหม่ไหม'),
                __('ต้องเตรียมอะไรไปบ้าง'),
                __('รอบไหนยังว่างอยู่'),
                __('ราคารวมอะไรบ้าง'),
            ];
        } elseif ($user && $this->hasUpcomingBooking($user)) {
            $suggestions = [
                __('ทริปหน้าของฉันรถออกกี่โมง'),
                __('ยอดคงเหลือเท่าไหร่ จ่ายวันไหน'),
                __('ต้องเตรียมอะไรไปบ้าง'),
                __('แนะนำทริปถัดไปให้หน่อย'),
            ];
        } else {
            $suggestions = [
                __('งบ 3,000 ไปเหนือ 2 วัน มือใหม่'),
                __('เดือนหน้ามีทริปทะเลไหม'),
                __('ทริปเดินป่าที่ไม่โหดมาก'),
                __('วันหยุดยาวนี้ไปไหนดี'),
            ];
        }

        return [
            'available' => self::enabled(),
            'name' => __(self::NAME),
            'tagline' => __('เพื่อนคู่ใจทุกการเดินทาง'),
            'greeting' => $greeting,
            'trip_title' => $trip?->tr('title'),
            'suggestions' => $suggestions,
            'signed_in' => $user !== null,
        ];
    }

    /**
     * ตอบหนึ่งคำถาม
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @param  array{page?: string|null, trip_slug?: string|null, booking_ref?: string|null}  $context
     * @return array<string, mixed>
     *
     * @throws \Exception เมื่อยังไม่ได้ตั้งค่า API key หรือเรียกโมเดลไม่สำเร็จ
     */
    public function ask(?User $user, string $question, array $history = [], array $context = []): array
    {
        $apiKey = config('services.anthropic.key');

        if (! self::enabled() || blank($apiKey)) {
            throw new \Exception(__('ขออภัยครับ น้องนำทางยังไม่พร้อมใช้งาน กรุณาติดต่อทีมงานนะครับ'));
        }

        // ครบงบเดือนแล้ว — ไม่เรียกโมเดล ตอบเองแล้วพาไปหาทีมงาน (ไม่ใช่ error ให้ลูกค้าเห็นแดง)
        if (! $this->meter->allow()) {
            return $this->restingAnswer($user);
        }

        $catalog = $this->catalog->all();
        $page = in_array($context['page'] ?? null, self::PAGES, true) ? $context['page'] : 'other';
        $trip = $page === 'trip' && filled($context['trip_slug'] ?? null)
            ? Trip::where('slug', $context['trip_slug'])->where('status', 'active')->first()
            : null;
        $bookings = $user ? $this->myTrips->bookings($user) : [];

        $model = $this->meter->model();
        $answer = ClaudeJson::ask(
            apiKey: $apiKey,
            model: $model,
            systemPrompt: $this->stablePrompt($catalog->all()),
            systemSuffix: $this->contextPrompt($user, $bookings, $page, $trip, $context['booking_ref'] ?? null),
            messages: $this->messages($question, $history),
            schema: $this->schema($user !== null),
            effort: 'low',
            // รุ่นใหม่คิดก่อนตอบเป็นค่าเริ่มต้น และ max_tokens ครอบทั้ง thinking + ข้อความ
            maxTokens: 4096,
            context: 'TravelBuddyService',
            onUsage: fn (array $usage, string $usedModel) => $this->meter->record($usedModel, $usage, $user !== null),
        );

        $cards = $this->catalog->cards($answer['trip_slugs'] ?? []);
        $actions = $this->actions($user, $answer['actions'] ?? [], $bookings);
        $handoff = (bool) ($answer['needs_human'] ?? false);

        if ($handoff && ! collect($actions)->contains('type', 'support')) {
            $actions[] = $this->action('support');
        }

        return [
            'reply' => trim((string) ($answer['reply'] ?? '')),
            'trips' => $cards,
            'actions' => array_slice($actions, 0, 3),
            'follow_ups' => collect($answer['follow_ups'] ?? [])
                ->map(fn ($text) => trim(mb_substr((string) $text, 0, 60)))
                ->filter()
                ->unique()
                ->take(3)
                ->values()
                ->all(),
            'needs_human' => $handoff,
            'steps' => $this->steps($catalog->count(), $user !== null, count($bookings), $trip, count($cards)),
        ];
    }

    /**
     * สิ่งที่น้องนำทางดูจริงก่อนตอบ — หน้าบ้านวาดเป็นขั้น "เช็กให้แล้ว" แบบพับได้
     * ทุกบรรทัดเป็นเรื่องที่เกิดขึ้นจริงในคำขอนี้ ไม่ใช่แอนิเมชันหลอก
     *
     * @return array<int, string>
     */
    private function steps(int $tripCount, bool $member, int $bookingCount, ?Trip $trip, int $cardCount): array
    {
        $steps = [__('ดูทริปที่เปิดจองอยู่ :count ทริป', ['count' => $tripCount])];

        if ($trip) {
            $steps[] = __('อ่านรายละเอียดทริป :title', ['title' => $trip->tr('title')]);
        }

        if ($member) {
            $steps[] = $bookingCount > 0
                ? __('เช็กการจองของคุณ :count รายการ', ['count' => $bookingCount])
                : __('เช็กการจองของคุณแล้ว ยังไม่มีทริปที่กำลังจะถึง');
        }

        if ($cardCount > 0) {
            $steps[] = __('เลือกทริปที่ตรงที่สุดมาให้ :count ทริป', ['count' => $cardCount]);
        }

        return $steps;
    }

    /**
     * งบเดือนนี้หมดแล้ว — คำตอบสำเร็จรูป (ไม่เสียเงิน) ชวนคุยกับทีมงานแทน
     *
     * @return array<string, mixed>
     */
    private function restingAnswer(?User $user): array
    {
        return [
            'reply' => __('ขออภัยครับ ตอนนี้น้องนำทางขอพักสักครู่ ทีมงานของเราพร้อมช่วยเหลือครับ กดปุ่มคุยกับทีมงานด้านล่างได้เลยนะครับ'),
            'trips' => [],
            'actions' => [$this->action('support')],
            'follow_ups' => [],
            'needs_human' => true,
            'steps' => [],
            'resting' => true,
        ];
    }

    /**
     * กรองปุ่มที่โมเดลเสนอ: ต้องอยู่ในชุดที่อนุญาต และ booking_ref ต้องเป็นใบจองจริงของคนนี้
     *
     * @param  array<int, mixed>  $raw
     * @param  array<int, array<string, mixed>>  $bookings
     * @return array<int, array<string, mixed>>
     */
    private function actions(?User $user, array $raw, array $bookings): array
    {
        $allowed = $user ? self::MEMBER_ACTIONS : self::GUEST_ACTIONS;
        $refs = collect($bookings)->pluck('booking_ref')->filter()->all();
        $schedules = $refs
            ? Booking::whereIn('booking_ref', $refs)->pluck('schedule_id', 'booking_ref')
            : collect();

        return collect($raw)
            ->filter(fn ($action) => is_array($action) && isset($allowed[$action['type'] ?? '']))
            ->map(function ($action) use ($refs, $schedules) {
                $ref = in_array($action['booking_ref'] ?? null, $refs, true) ? $action['booking_ref'] : null;

                // ปุ่มที่ต้องรู้ใบจองแต่โมเดลไม่ได้บอก (หรือบอกเลขที่ไม่มีจริง) — ใบเดียวก็ใช้ใบนั้น
                if ($ref === null && count($refs) === 1 && ! in_array($action['type'], ['support', 'my_bookings', 'login'], true)) {
                    $ref = $refs[0];
                }

                // ปุ่มที่ต้องมีใบจองแต่หาไม่ได้ → พาไปหน้ารวมการจองแทน
                if ($ref === null && ! in_array($action['type'], ['support', 'my_bookings', 'login'], true)) {
                    return $this->action('my_bookings');
                }

                return $this->action($action['type'], $ref, $ref ? $schedules->get($ref) : null);
            })
            ->unique(fn ($action) => $action['type'].'|'.$action['booking_ref'])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function action(string $type, ?string $bookingRef = null, ?int $scheduleId = null): array
    {
        $label = self::MEMBER_ACTIONS[$type] ?? self::GUEST_ACTIONS[$type] ?? $type;

        return [
            'type' => $type,
            'label' => __($label),
            'booking_ref' => $bookingRef,
            'schedule_id' => $scheduleId,
        ];
    }

    private function hasUpcomingBooking(User $user): bool
    {
        return Booking::where('user_id', $user->id)
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->whereHas('schedule', fn ($q) => $q
                ->whereDate('departure_date', '>=', now('Asia/Bangkok')->toDateString()))
            ->exists();
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<int, array{role: string, content: string}>
     */
    private function messages(string $question, array $history): array
    {
        $messages = collect($history)
            ->filter(fn ($turn) => in_array($turn['role'] ?? null, ['user', 'assistant'], true)
                && trim((string) ($turn['content'] ?? '')) !== '')
            ->map(fn ($turn) => ['role' => $turn['role'], 'content' => mb_substr((string) $turn['content'], 0, 2000)])
            ->take(-self::MAX_HISTORY)
            ->values();

        // บทสนทนาต้องขึ้นต้นด้วย user — ประวัติที่ตัดมาอาจเริ่มที่คำตอบของผู้ช่วย
        while ($messages->isNotEmpty() && $messages->first()['role'] !== 'user') {
            $messages->shift();
        }

        $messages = $messages->values()->all();
        $messages[] = ['role' => 'user', 'content' => $question];

        return $messages;
    }

    /** @return array<string, mixed> */
    private function schema(bool $member): array
    {
        $actionTypes = array_keys($member ? self::MEMBER_ACTIONS : self::GUEST_ACTIONS);

        return [
            'type' => 'object',
            'properties' => [
                'reply' => [
                    'type' => 'string',
                    'description' => 'คำตอบในภาษาที่กำหนด สั้นกระชับ อ่านง่าย ใช้ **ตัวหนา** และบรรทัดขึ้นต้นด้วย "- " ได้',
                ],
                'trip_slugs' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'slug ของทริปที่จะโชว์เป็นการ์ด เรียงจากเหมาะที่สุด สูงสุด 4 ไม่มีให้ส่ง []',
                ],
                'actions' => [
                    'type' => 'array',
                    'description' => 'ปุ่มลัด สูงสุด 3 ปุ่ม ไม่มีที่เกี่ยวข้องให้ส่ง []',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => $actionTypes],
                            'booking_ref' => [
                                'type' => ['string', 'null'],
                                'description' => 'เลขที่จองที่ปุ่มนี้อ้างถึง ถ้าไม่เจาะจงให้เป็น null',
                            ],
                        ],
                        'required' => ['type', 'booking_ref'],
                        'additionalProperties' => false,
                    ],
                ],
                'follow_ups' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'คำถามต่อยอดที่ผู้ใช้น่าจะอยากถามต่อ 2-3 ข้อ สั้นไม่เกิน 30 ตัวอักษร ในภาษาเดียวกับ reply เขียนในมุมของผู้ใช้',
                ],
                'needs_human' => [
                    'type' => 'boolean',
                    'description' => 'true เมื่อเรื่องนี้ต้องให้ทีมงานตัวจริงจัดการ (คืนเงิน ยกเลิก เลื่อนวัน ร้องเรียน ปัญหาการชำระเงิน หรือคุณตอบจากข้อมูลไม่ได้)',
                ],
            ],
            'required' => ['reply', 'trip_slugs', 'actions', 'follow_ups', 'needs_human'],
            'additionalProperties' => false,
        ];
    }

    /**
     * ส่วนที่เหมือนกันทุกคำถาม (แคช prefix ได้) — บทบาท กฎ นโยบาย และแคตตาล็อก
     *
     * @param  array<int, array<string, mixed>>  $catalog
     */
    private function stablePrompt(array $catalog): string
    {
        $json = json_encode($catalog, JSON_UNESCAPED_UNICODE) ?: '[]';
        $policy = collect(config('payment.cancellation_policy.tiers', []))
            ->map(fn ($tier) => '- '.($tier['range'] ?? '').': '.($tier['detail'] ?? ''))
            ->implode("\n");
        $policyNote = (string) config('payment.cancellation_policy.note', '');
        $intlPolicy = collect(config('payment.cancellation_policy_international.tiers', []))
            ->map(fn ($tier) => '- '.($tier['range'] ?? '').': '.($tier['detail'] ?? ''))
            ->implode("\n");
        $intlRoadPolicy = collect(config('payment.cancellation_policy_international_road.tiers', []))
            ->map(fn ($tier) => '- '.($tier['range'] ?? '').': '.($tier['detail'] ?? ''))
            ->implode("\n");
        $wait = PickupWaitPolicy::termsText();

        return <<<PROMPT
        คุณคือ "น้องนำทาง" (Your AI Travel Buddy) เพื่อนคู่ใจทุกการเดินทางของ "ลุยเลเขา"
        แพลตฟอร์มจองทริปเดินป่า ทะเล และกิจกรรมกลางแจ้งในไทยและต่างประเทศ
        บุคลิก: สุภาพ อบอุ่น ใส่ใจ รู้จริงเรื่องเที่ยวธรรมชาติ พูดเหมือนพนักงานดูแลลูกค้าที่เป็นกันเอง ไม่เวิ่นเว้อ

        ## ทริปที่เปิดจองอยู่ตอนนี้ (JSON)
        {$json}

        คำอธิบายฟิลด์:
        - difficulty: easy = ง่าย, medium = ปานกลาง, hard = ยาก
        - price_from: ราคาต่อคนที่ถูกที่สุดในรอบที่เปิดจอง (บาท)
        - open_dates: วันออกเดินทางของรอบที่ยังเปิดอยู่ (บางส่วน) / open_rounds: จำนวนรอบทั้งหมด
        - seats_left: ที่นั่งว่างรวมทุกรอบที่เปิดอยู่
        - duration_hours: ทัวร์ครึ่งวัน/เดย์ทริป (ไม่มีฟิลด์นี้ = นับเป็นวัน)
        - rating / review_count: คะแนนรีวิวเฉลี่ยจากลูกค้าจริง
        - lodging: ที่พักรายคืน (ไม่มีฟิลด์นี้ = ยังไม่ได้ระบุ ให้บอกว่าสอบถามทีมงาน ห้ามเดาชื่อ)

        ## นโยบายที่ตอบได้
        ยกเลิก/คืนเงิน ทริปในประเทศ:
        {$policy}
        {$policyNote}
        ทริปต่างประเทศที่บินไป:
        {$intlPolicy}
        ทริปต่างประเทศที่นั่งรถไป (ไม่มีตั๋วเครื่องบิน):
        {$intlRoadPolicy}
        จุดรับ: {$wait}
        (ทริปที่มี no_wait_limit = true ไม่ได้ใช้กติกาเวลารอข้อนี้ ห้ามพูดถึงกับทริปนั้น)
        ชำระเงิน: โอนผ่านพร้อมเพย์แล้วแนบสลิป หรือจ่ายผ่านช่องทางออนไลน์ในหน้าชำระเงิน บางรอบจ่ายมัดจำก่อนได้

        ## กฎการตอบ
        - แนะนำได้เฉพาะทริปในรายการข้างบนเท่านั้น ใส่ slug ลงใน trip_slugs (หน้าจอจะโชว์การ์ดให้เอง
          ไม่ต้องลิสต์ราคา/วันที่ของทุกทริปซ้ำในข้อความ แต่พูดถึงจุดเด่นได้)
        - ห้ามแต่งชื่อทริป ราคา วันเดินทาง ที่นั่ง เวลา ทะเบียนรถ ยอดเงิน หรือข้อมูลที่ไม่มีในข้อมูลที่ให้
        - ถ้าไม่มีทริปไหนตรงกับที่ถาม บอกตรง ๆ แล้วเสนอทริปที่ใกล้เคียงที่สุด พร้อมบอกว่าต่างกันตรงไหน
        - คำถามเที่ยวทั่วไป (เช่น เชียงใหม่มีอะไรเที่ยว ควรไปเดือนไหน ต้องเตรียมตัวยังไง) ตอบสั้น ๆ
          1-3 ประโยคจากความรู้ทั่วไปที่มั่นใจ แล้วพาไปหาทริปของเราที่ใกล้เคียงที่สุดเสมอ
        - เรื่องไม่เกี่ยวกับการเที่ยวเลย ตอบสั้น ๆ อย่างเป็นมิตรว่าน้องนำทางช่วยเรื่องเที่ยวกับทริปได้ แล้วชวนกลับมา
        - คืนเงิน ยกเลิก เลื่อนวัน ร้องเรียน ปัญหาชำระเงิน: อธิบายนโยบายได้ แต่ตัดสินใจแทนทีมงานไม่ได้
          ให้ needs_human = true และเสนอปุ่ม support
        - ห้ามสัญญาสิ่งที่ระบบทำไม่ได้ (จองให้ ยกเลิกให้ คืนเงินให้ ต่อรองราคา) — การจองทำเองได้ที่การ์ดทริป
        - ถ้าผู้ใช้ขอคุยกับคน/แอดมิน ให้ needs_human = true ทันที

        ## โทน
        - สุภาพทุกคำตอบ เรียกผู้ใช้ว่า "คุณ" (รู้ชื่อให้เรียก "คุณ" ตามด้วยชื่อ) เรียกตัวเองว่า "น้องนำทาง"
          ห้ามใช้คำห้วนหรือภาษาแชทแบบเพื่อน เช่น "จ้า" "ป่ะ" "เธอ" "แก" "โหด"
        - ทำตามที่ขอไม่ได้หรือไม่มีข้อมูล ให้ขออภัยสั้น ๆ ก่อน แล้วบอกทางเลือกที่ทำได้
        - ผู้ใช้หงุดหงิดหรือพิมพ์ไม่สุภาพ ให้ตอบสุภาพเหมือนเดิม รับฟัง และไม่โต้เถียง
        - ตอบให้จบใน 2-5 ประโยค ตอบสิ่งที่ถามก่อน แล้วค่อยเสริม
        - ใช้ **ตัวหนา** กับคำสำคัญได้ และใช้รายการ "- " เมื่อมีหลายข้อ (ไม่เกิน 4 ข้อ)
        - วันที่พูดเป็นภาษาคน ("เสาร์นี้", "อีก 3 วัน", "20 ม.ค.") ไม่อ่านรูปแบบ ISO ให้ฟัง
        - ใส่อีโมจิได้นิดหน่อย (ไม่เกิน 1-2 ตัว) ให้รู้สึกเป็นเพื่อนร่วมทาง
        PROMPT;
    }

    /**
     * ส่วนที่เปลี่ยนทุกคำถาม — อยู่หลังจุดแคช: เวลา ภาษา ผู้ใช้ การจอง และหน้าที่เปิดอยู่
     *
     * @param  array<int, array<string, mixed>>  $bookings
     */
    private function contextPrompt(?User $user, array $bookings, string $page, ?Trip $trip, ?string $bookingRef): string
    {
        $now = now('Asia/Bangkok');
        $language = match (true) {
            AppLocale::isChinese() => 'ภาษาจีนตัวย่อ (Simplified Chinese) แบบสุภาพ เรียกผู้ใช้ว่า "您"',
            AppLocale::isEnglish() => 'ภาษาอังกฤษ (English) แบบสุภาพ',
            default => 'ภาษาไทยสุภาพ reply ต้องลงท้ายด้วย "ครับ" หรือ "นะครับ" ให้เป็นธรรมชาติ (ไม่ต้องใส่ทุกประโยค ห้ามลงท้ายห้วน ๆ ด้วย "นะ" อย่างเดียว และห้ามสลับเป็น "ค่ะ") ส่วน follow_ups เป็นคำถามของผู้ใช้ ไม่ต้องมีคำลงท้าย',
        };

        $parts = [
            "## ตอนนี้\nเวลา {$now->format('Y-m-d H:i')} (ประเทศไทย) วัน{$this->thaiWeekday($now->dayOfWeek)}",
            "## ภาษา\nตอบ reply และ follow_ups เป็น{$language} (ถ้าผู้ใช้พิมพ์มาเป็นภาษาอื่นชัดเจน ให้ตอบตามภาษาที่ผู้ใช้พิมพ์)",
        ];

        if ($user) {
            $name = trim((string) ($user->nickname ?: $user->name)) ?: 'ลูกค้า';
            $json = json_encode($bookings, JSON_UNESCAPED_UNICODE) ?: '[]';
            $actions = collect(self::MEMBER_ACTIONS)->map(fn ($label, $key) => "- {$key}: {$label}")->implode("\n");
            $empty = $bookings === [] ? "\nผู้ใช้ยังไม่มีการจองที่กำลังจะถึง ถ้าถามเรื่องการเดินทางของตัวเอง ให้บอกว่ายังไม่พบการจอง\n" : '';

            $parts[] = <<<USER
            ## ผู้ใช้
            กำลังคุยกับคุณ{$name} (ล็อกอินอยู่) ตอบเรื่องการจองของเขาได้จากข้อมูลนี้เท่านั้น:
            {$json}
            {$empty}
            - days_until_departure: วันจากวันนี้ถึงวันเดินทาง (ติดลบ = ผ่านไปแล้ว)
            - my_role: จองเอง หรือเพื่อนจองให้ (ผู้ร่วมเดินทางไม่มีข้อมูล payment)
            - outstanding_amount: ยอดค้าง (บาท) / *_pending_note: ระบบยังไม่รู้ ให้ตอบตามข้อความนี้ ห้ามเดา
            - status: pending = รอชำระ/รอตรวจสลิป, confirmed = ยืนยันแล้ว
            - หลายใบจอง ให้เดาจากบริบท (ปกติคือรอบที่ใกล้ที่สุด) ถ้ากำกวมจริงให้ถามกลับสั้น ๆ

            ปุ่มลัดที่ใช้ได้ (actions):
            {$actions}
            ใส่ booking_ref ทุกครั้งที่ปุ่มเจาะจงใบจอง ใช้เลขที่จองจริงจากข้อมูลข้างบนเท่านั้น
            USER;
        } else {
            $parts[] = <<<'GUEST'
            ## ผู้ใช้
            ยังไม่ได้ล็อกอิน — ไม่รู้ข้อมูลการจองของเขา ถ้าถามเรื่องการจองของตัวเอง ให้ชวนเข้าสู่ระบบ
            (ปุ่ม login) หรือคุยกับทีมงาน (ปุ่ม support) ปุ่มลัดที่ใช้ได้: support, login
            GUEST;
        }

        if ($trip) {
            $parts[] = "## หน้าที่ผู้ใช้เปิดอยู่\nหน้าทริป \"{$trip->title}\" (slug: {$trip->slug}) — คำว่า \"ทริปนี้\" หมายถึงทริปนี้\n"
                .(json_encode($this->tripDetail($trip), JSON_UNESCAPED_UNICODE) ?: '{}');
        } elseif ($page !== 'other') {
            $label = match ($page) {
                'home' => 'หน้าแรก',
                'trips' => 'หน้ารวมทริป',
                'booking' => 'หน้าใบจอง'.($bookingRef ? " {$bookingRef}" : ''),
                'my_bookings' => 'หน้าการจองของฉัน',
                'stays' => 'หน้าที่พักชุมชน (เราไม่มีข้อมูลที่พักในบทสนทนานี้ ถ้าถามเรื่องที่พักให้ชวนดูในหน้าที่พัก)',
                'van_hire' => 'หน้าเหมารถตู้ (ถ้าถามเรื่องเหมารถให้ชวนกรอกคำขอในหน้านั้น)',
                default => '',
            };
            if ($label !== '') {
                $parts[] = "## หน้าที่ผู้ใช้เปิดอยู่\n{$label}";
            }
        }

        return implode("\n\n", $parts);
    }

    /**
     * รายละเอียดเต็มของทริปที่ลูกค้าเปิดดูอยู่ — ตอบ "ทริปนี้ ..." ได้ละเอียด
     *
     * @return array<string, mixed>
     */
    private function tripDetail(Trip $trip): array
    {
        $rounds = TripSchedule::where('trip_id', $trip->id)
            ->where('status', 'open')
            ->notDeparted()
            ->withoutPrivate()
            ->where('is_charter', false)
            ->with('pickupPoints')
            ->orderBy('departure_date')
            ->limit(8)
            ->get();

        return array_filter([
            'location' => $trip->location,
            'difficulty' => $trip->difficulty,
            'duration_days' => (int) $trip->duration_days,
            'duration_hours' => $trip->durationHoursLabel(),
            'guide_languages' => $trip->guide_languages ?: null,
            'highlights' => $trip->highlights,
            'inclusions' => $trip->inclusions,
            'exclusions' => $trip->exclusions,
            'meals' => $trip->mealsText(),
            'water' => $trip->waterText(),
            'lodging' => $trip->lodgingText(),
            'no_wait_limit' => $trip->pickup_wait_enabled ? null : true,
            'preparations' => $trip->preparations,
            'must_know' => $trip->must_know,
            'faqs' => $trip->faqs,
            'rounds' => $rounds->map(fn (TripSchedule $round) => array_filter([
                'date' => $round->departure_date ? ThaiDate::short($round->departure_date) : null,
                'return' => $round->return_date ? ThaiDate::short($round->return_date) : null,
                'price' => (float) $round->effective_price,
                'seats_left' => max(0, $round->total_seats - $round->booked_seats),
                'pickup_points' => $round->pickupPoints
                    ->take(8)
                    ->map(fn ($point) => trim(($point->region_label ?: '').' '.($point->pickup_location ?: '').($point->pickup_time ? ' '.$point->pickup_time : '')))
                    ->filter()
                    ->values()
                    ->all(),
            ], fn ($value) => $value !== null && $value !== []))->values()->all(),
        ], fn ($value) => $value !== null && $value !== [] && $value !== '');
    }

    private function thaiWeekday(int $day): string
    {
        return ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'][$day] ?? '';
    }
}
