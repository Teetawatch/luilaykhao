<?php

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\TripSchedule;
use App\Support\SiteSettings;
use Carbon\CarbonImmutable;

/**
 * ตอบคำถามที่ห้องแชทถามซ้ำที่สุดให้เองเมื่อลูกค้าพิมพ์ถาม
 *
 * ต่างจากแถบคำตอบในแอป (QuickAskMatcher ฝั่ง Dart) ตรงที่อันนี้ "โพสต์ลงห้อง"
 * ให้ทุกคนเห็น คำถามหนึ่งข้อจึงตอบทั้งห้องทีเดียว ไม่ใช่ตอบทีละคนที่ถาม
 *
 * เพราะมันพูดต่อหน้าคนอื่น ทุกกฎในนี้จึงเอียงไป "เงียบไว้ก่อน":
 * - ตอบเฉพาะคำถามของลูกค้า สตาฟถามกันเองไม่ต้องมีบอทมาแทรก
 * - หน่วง QUIET_MINUTES ก่อน แล้วเงียบทันทีถ้าทีมงานตอบไปแล้วในระหว่างนั้น
 *   — คนตอบดีกว่าบอทตอบเสมอ บอทมีไว้รับตอนไม่มีใครว่าง
 * - ข้อมูลที่ยังไม่รู้ไม่ตอบ ปล่อยให้คนตอบ ("ทีมงานจะยืนยันให้ก่อนเดินทาง"
 *   จากปากบอทอ่านเหมือนปัดคำถามทิ้ง)
 * - ตอบได้วันละครั้งต่อห้องต่อชนิดคำตอบ (กันด้วย system_key ที่ unique
 *   ระดับฐานข้อมูลอยู่แล้ว) สิบคนถามเรื่องเดียวกันจึงได้ข้อความเดียว
 *
 * ⚠️ รายการคำต้องตรงกับ `luilaykhao-app/lib/services/quick_ask_matcher.dart`
 * แก้ที่นี่แล้วต้องไปแก้ที่นั่นด้วย ไม่งั้นแถบในแอปกับบอทในห้องจะจับคนละอย่าง
 * ยกเว้นข้อ "รถถึงไหนแล้ว" (QuickAskTopic.van) ที่มีแต่ในแอปโดยตั้งใจ — ระยะรถ
 * ต่างกันตามจุดรับของแต่ละคน บอทตอบทีเดียวทั้งห้องไม่ได้
 */
class ChatAutoAnswerService
{
    /** รอให้คนตอบก่อนกี่นาที ก่อนที่บอทจะยื่นคำตอบให้ */
    public const QUIET_MINUTES = 3;

    /** คำตอบชนิด "กำหนดการ" กับชนิด "ข้อมูลการเดินทาง" — คนละคีย์กันวันละครั้ง */
    public const KIND_ITINERARY = 'itinerary';

    public const KIND_FACTS = 'facts';

    /** มื้ออาหาร — ตอบจากตารางที่แอดมินระบุบนทริปเท่านั้น */
    public const KIND_MEALS = 'meals';

    /** น้ำดื่ม — ตอบจากจำนวนขวดที่แอดมินระบุ (ของรอบ > ของทริป) เท่านั้น */
    public const KIND_WATER = 'water';

    /** ที่พักรายคืน — ตอบจากชื่อที่แอดมินระบุ (ของรอบ > ของทริป) เท่านั้น */
    public const KIND_LODGING = 'lodging';

    /** @var array<string, array<int, string>> */
    private const STRONG = [
        'itinerary' => [
            'กำหนดการ', 'ตารางเวลา', 'ตารางทริป', 'ตารางเดินทาง',
            'แผนการเดินทาง', 'โปรแกรมทริป', 'โปรแกรมเดินทาง', 'itinerary',
        ],
        'place' => [
            'จุดรับ', 'จุดนัด', 'จุดขึ้นรถ', 'ขึ้นรถที่ไหน', 'รอที่ไหน',
            'นัดเจอที่ไหน', 'เจอกันที่ไหน', 'ไปขึ้นรถตรงไหน',
        ],
        'time' => [
            'ขึ้นรถกี่โมง', 'รถออกกี่โมง', 'ออกรถกี่โมง', 'ออกเดินทางกี่โมง',
            'นัดกี่โมง', 'เจอกันกี่โมง', 'ถึงจุดรับกี่โมง',
        ],
        'vehicle' => [
            'ทะเบียนรถ', 'ทะเบียนอะไร', 'รถคันไหน', 'รถทะเบียน', 'รถสีอะไร',
            'นั่งรถอะไร',
        ],
        'contact' => [
            'เบอร์โทร', 'เบอร์ติดต่อ', 'เบอร์คนขับ', 'เบอร์สตาฟ', 'ติดต่อใคร',
            'โทรหาใคร', 'โทรเบอร์ไหน',
        ],
        // ทุกคำในกลุ่มนี้เป็นรูปคำถามอยู่แล้ว — "ค่าอาหาร" ลอย ๆ ไม่อยู่ที่นี่เพราะ
        // "โอนค่าอาหารแล้วครับ" ไม่ใช่คำถาม
        'meals' => [
            'กี่มื้อ', 'มีอาหารไหม', 'มีอาหารมั้ย', 'มีอาหารด้วยไหม', 'มีอาหารด้วยมั้ย',
            'รวมอาหารไหม', 'รวมอาหารมั้ย', 'รวมค่าอาหารไหม', 'รวมค่าอาหารมั้ย',
            'อาหารรวมไหม', 'อาหารรวมมั้ย', 'เลี้ยงอาหารไหม', 'มีข้าวกินไหม', 'มีข้าวกินมั้ย',
        ],
        // คนเข้าใจว่าน้ำไม่จำกัด — ทุกคำเป็นรูปคำถามเรื่องน้ำดื่มที่แจกอยู่แล้ว
        'water' => [
            'น้ำกี่ขวด', 'น้ำให้กี่ขวด', 'แจกน้ำกี่ขวด', 'ได้น้ำกี่ขวด', 'น้ำดื่มกี่ขวด',
            'มีน้ำดื่มไหม', 'มีน้ำดื่มมั้ย', 'มีน้ำให้ไหม', 'มีน้ำให้มั้ย', 'แจกน้ำไหม', 'แจกน้ำมั้ย',
            'น้ำไม่อั้นไหม', 'น้ำไม่อั้นมั้ย', 'น้ำไม่จำกัดไหม', 'น้ำไม่จำกัดมั้ย', 'น้ำฟรีไหม', 'น้ำฟรีมั้ย',
            'ต้องเตรียมน้ำไหม', 'ต้องเตรียมน้ำมั้ย', 'ต้องพกน้ำไหม', 'ต้องพกน้ำมั้ย',
            'ต้องเอาน้ำไปไหม', 'ต้องเอาน้ำไปมั้ย', 'เติมน้ำได้ไหม', 'เติมน้ำได้มั้ย',
        ],
        'lodging' => [
            'พักที่ไหน', 'นอนที่ไหน', 'นอนไหน', 'พักโรงแรมอะไร', 'พักโรงแรมไหน', 'โรงแรมอะไร',
            'โรงแรมชื่ออะไร', 'ที่พักชื่ออะไร', 'ชื่อที่พัก', 'ชื่อโรงแรม', 'พักกี่คืน', 'นอนกี่คืน',
        ],
    ];

    /** @var array<string, array<int, string>> */
    private const WEAK = [
        'itinerary' => [
            'ตาราง', 'โปรแกรม', 'แพลน', 'ทำอะไรบ้าง', 'ไปไหนบ้าง',
            'เที่ยวไหนบ้าง', 'ไปที่ไหนบ้าง',
        ],
        'time' => ['กี่โมง'],
        'vehicle' => ['ทะเบียน'],
        'contact' => ['เบอร์'],
        'meals' => [
            'มื้ออาหาร', 'มื้อเช้า', 'มื้อกลางวัน', 'มื้อเที่ยง', 'มื้อเย็น', 'มื้อค่ำ',
            'อาหารเช้า', 'อาหารกลางวัน', 'อาหารเที่ยง', 'อาหารเย็น', 'อาหารค่ำ',
            'ข้าวเช้า', 'ข้าวเที่ยง', 'ข้าวเย็น', 'รวมอาหาร', 'ค่าอาหาร',
        ],
        'water' => ['น้ำดื่ม', 'ขวดน้ำ', 'แจกน้ำ', 'พกน้ำ', 'เตรียมน้ำ', 'เติมน้ำ'],
        'lodging' => ['ที่พัก', 'โรงแรม', 'คืนแรก', 'คืนที่'],
    ];

    /**
     * ข้อความที่มีคำเหล่านี้ไม่ใช่คำถามเรื่องมื้ออาหารของทริป แม้จะมีคำข้างบน —
     * "สั่งอาหารเย็นยังไง" คือรอบสั่งอาหารในห้อง "แพ้อาหารต้องแจ้งไหม" คือเรื่องแพ้อาหาร
     *
     * @var array<string, array<int, string>>
     */
    private const AVOID = [
        'meals' => ['สั่ง', 'แพ้'],
        // "สั่งน้ำดื่มเพิ่ม" คือขอของจากทีมงาน (ChatSupplyRequest) ไม่ใช่ถามว่าแจกกี่ขวด
        'water' => ['สั่ง', 'ขอน้ำ', 'ขอเพิ่ม', 'เพิ่มอีก', 'หมดแล้ว'],
        // แวะพักรถระหว่างทาง ค่าใช้จ่าย หรือรถมารับที่โรงแรม ไม่ใช่ถามว่าคืนนี้นอนที่ไหน
        'lodging' => ['แวะพัก', 'จอดพัก', 'พักรถ', 'พักเที่ยง', 'ค่าที่พัก', 'ค่าโรงแรม', 'จองที่พัก', 'จองโรงแรม', 'รับที่โรงแรม', 'มารับ', 'ถึงที่พัก', 'ถึงโรงแรม'],
    ];

    /** @var array<int, string> */
    private const QUESTION_MARKS = [
        '?', '？', 'ไหม', 'มั้ย', 'มัย', 'หรอ', 'เหรอ', 'อะไร', 'ยังไง',
        'อย่างไร', 'บ้าง', 'กี่', 'ที่ไหน', 'ตรงไหน', 'เมื่อไหร่', 'เมื่อไร',
        'ขอทราบ', 'สอบถาม', 'ขอถาม', 'ใครทราบ',
    ];

    /** @var array<int, string> */
    private const ORDER = ['itinerary', 'meals', 'water', 'lodging', 'place', 'time', 'vehicle', 'contact'];

    public function __construct(
        private TripFactsService $facts,
        private ChatService $chat,
    ) {}

    public static function enabled(): bool
    {
        return SiteSettings::bool('chat_auto_answer_enabled');
    }

    /**
     * ข้อความนี้ถามเรื่องอะไร — null คือไม่ใช่คำถามที่บอทตอบได้ ปล่อยผ่าน
     */
    public function topicFor(?string $body): ?string
    {
        $text = $this->normalize((string) $body);

        if ($text === '') {
            return null;
        }

        foreach (self::ORDER as $topic) {
            if ($this->containsAny($text, self::STRONG[$topic] ?? []) && ! $this->avoided($text, $topic)) {
                return $topic;
            }
        }

        if (! $this->looksLikeQuestion($text)) {
            return null;
        }

        foreach (self::ORDER as $topic) {
            if ($this->containsAny($text, self::WEAK[$topic] ?? []) && ! $this->avoided($text, $topic)) {
                return $topic;
            }
        }

        return null;
    }

    /**
     * คำตอบที่จะโพสต์ลงห้อง — null เมื่อยังไม่มีข้อมูลจริงพอจะตอบ
     *
     * คำถามเรื่องจุดรับ/เวลา/รถ/เบอร์ ตอบด้วย "สรุปข้อมูลการเดินทาง" ชุดเดียว
     * เพราะเป็นข้อความสำหรับทั้งห้อง จุดรับของแต่ละคนไม่เหมือนกันจึงต้องยกมา
     * ทั้งชุดอยู่แล้ว และการตอบครบรวดเดียวยังดักคำถามอีกสามข้อที่จะตามมาด้วย
     *
     * @return array{kind: string, body: string, photos?: array<int, array<string, mixed>>}|null
     */
    public function answerFor(TripSchedule $schedule, string $topic): ?array
    {
        if ($topic === 'itinerary') {
            $itinerary = $this->facts->itineraryChatMessage($schedule);

            return $itinerary === null
                ? null
                : ['kind' => self::KIND_ITINERARY, 'body' => $itinerary['body'], 'photos' => $itinerary['photos']];
        }

        if ($topic === 'meals') {
            $body = $this->facts->mealsSummaryText($schedule);

            return $body === null
                ? null
                : ['kind' => self::KIND_MEALS, 'body' => $body];
        }

        if ($topic === 'water') {
            $body = $this->facts->waterSummaryText($schedule);

            return $body === null
                ? null
                : ['kind' => self::KIND_WATER, 'body' => $body];
        }

        if ($topic === 'lodging') {
            $body = $this->facts->lodgingSummaryText($schedule);

            return $body === null
                ? null
                : ['kind' => self::KIND_LODGING, 'body' => $body];
        }

        if (! $this->hasRealAnswerFor($schedule, $topic)) {
            return null;
        }

        return [
            'kind' => self::KIND_FACTS,
            'body' => $this->facts->roundSummaryText($schedule),
        ];
    }

    /**
     * รู้คำตอบของข้อที่ถามจริงหรือยัง — ยังไม่รู้แล้วตอบไปก็เท่ากับบอทตอบว่า
     * "ยังไม่รู้" ซึ่งคนถามพิมพ์ถามเพราะอยากรู้ ไม่ได้อยากได้คำปลอบ
     */
    private function hasRealAnswerFor(TripSchedule $schedule, string $topic): bool
    {
        $schedule->loadMissing(['vehicle.driver', 'pickupPoints']);

        return match ($topic) {
            'place', 'time' => $schedule->pickupPoints->isNotEmpty(),
            'vehicle' => trim((string) ($schedule->vehicle?->license_plate ?? '')) !== '',
            'contact' => $this->facts->driver($schedule) !== null
                || collect($this->facts->staff($schedule))
                    ->contains(fn (array $s) => trim((string) ($s['phone'] ?? '')) !== ''),
            default => false,
        };
    }

    /**
     * คีย์กันซ้ำ — วันละครั้งต่อห้องต่อชนิดคำตอบ (unique กับ schedule_id ใน DB)
     */
    public function dedupeKey(string $kind, CarbonImmutable $now): string
    {
        return 'auto_answer_'.$kind.'_'.$now->format('Ymd');
    }

    /**
     * ตอบไปแล้วหรือมีคนตอบแล้ว — เงียบไว้ดีกว่าพูดซ้ำ
     */
    public function alreadyHandled(
        ChatMessage $question,
        string $kind,
        string $key,
    ): bool {
        $room = ChatMessage::where('schedule_id', $question->schedule_id);

        if ((clone $room)->where('system_key', $key)->exists()) {
            return true;
        }

        // ทีมงานตอบไปแล้วหลังคำถามนี้ — คนตอบดีกว่าบอทตอบ
        $answeredByHuman = (clone $room)
            ->whereIn('sender_role', ['staff', 'admin'])
            ->where('id', '>', $question->id)
            ->exists();

        if ($answeredByHuman) {
            return true;
        }

        // กำหนดการเพิ่งลงห้องไปเอง (ข้อความ D-2 หรือฉบับแก้ไข) ไม่ต้องซ้ำ
        return $kind === self::KIND_ITINERARY
            && (clone $room)
                ->where('sender_role', 'system')
                ->where('body', 'like', TripFactsService::ITINERARY_MARK.'%')
                ->where('created_at', '>=', now()->subDay())
                ->exists();
    }

    /**
     * รอบนี้ยังอยู่ในช่วงที่ตอบแล้วมีประโยชน์ไหม
     */
    public function roundIsLive(TripSchedule $schedule): bool
    {
        if ($schedule->status === 'cancelled') {
            return false;
        }

        $end = $schedule->return_date ?? $schedule->departure_date;

        return $end === null || CarbonImmutable::now(TripChatTimelineService::TIMEZONE)->lte(
            CarbonImmutable::parse($end->toDateString(), TripChatTimelineService::TIMEZONE)->endOfDay(),
        );
    }

    /**
     * @param  array<int, array{after_line: int, caption: string, images: array<int, string>}>|null  $photos
     */
    public function post(TripSchedule $schedule, string $body, string $key, ?array $photos = null): ChatMessage
    {
        return $this->chat->postSystem($schedule, $body, $key, bodyPhotos: $photos);
    }

    /** ตัดช่องว่างทิ้ง เพราะคนไทยเว้นวรรคกลางคำได้ตามใจ */
    private function normalize(string $text): string
    {
        return (string) preg_replace('/\s+/u', '', mb_strtolower(trim($text)));
    }

    private function avoided(string $text, string $topic): bool
    {
        return $this->containsAny($text, self::AVOID[$topic] ?? []);
    }

    private function looksLikeQuestion(string $text): bool
    {
        return $this->containsAny($text, self::QUESTION_MARKS);
    }

    /**
     * @param  array<int, string>  $needles
     */
    private function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (mb_strpos($text, $needle) !== false) {
                return true;
            }
        }

        return false;
    }
}
