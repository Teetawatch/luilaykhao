<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\SchedulePickupPoint;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\ThaiDate;
use App\Support\TransitLines;
use App\Support\TripItinerary;
use Carbon\CarbonImmutable;

/**
 * "ข้อมูลการเดินทางของฉัน" — คำตอบของคำถามที่ลูกค้าถามซ้ำที่สุด
 * (ขึ้นรถกี่โมง / รอที่ไหน / รถทะเบียนอะไร / เบอร์คนขับ-สตาฟ)
 *
 * รวมไว้ที่เดียวเพราะข้อมูลชุดนี้ถูกใช้หลายที่: ปุ่มคำถามด่วนในห้องแชท,
 * ปุ่ม "ส่งสรุปการเดินทาง" ของสตาฟ และข้อความเตือนก่อนเดินทาง
 *
 * ค่าที่ยัง "ไม่รู้" จะไม่ถูกตัดทิ้ง แต่ส่ง null พร้อม pending_note กลับไป
 * ให้ client แสดงว่า "ทีมงานจะยืนยันให้ก่อนเดินทาง" — ความไม่รู้ที่อธิบายได้
 * หยุดคำถามได้พอ ๆ กับตัวคำตอบ
 */
class TripFactsService
{
    public const PENDING_VEHICLE = 'ทีมงานจะยืนยันรถและทะเบียนให้ก่อนเดินทาง 1 วัน';

    public const PENDING_DRIVER = 'ทีมงานจะแจ้งชื่อและเบอร์คนขับให้ก่อนเดินทาง 1 วัน';

    public const PENDING_STAFF = 'ทีมงานจะแจ้งสตาฟประจำรอบให้ก่อนเดินทาง';

    public const PENDING_PICKUP = 'ทีมงานจะยืนยันจุดรับและเวลาให้อีกครั้งก่อนเดินทาง';

    /** ทริปที่แอดมินยังไม่ได้ลงตารางมื้ออาหาร — ชวนถามคน ไม่เดาจาก "รวมในราคา" */
    public const PENDING_MEALS = 'ทริปนี้ยังไม่ได้ระบุมื้ออาหาร ถามทีมงานในห้องแชทได้เลยครับ';

    public const PENDING_LODGING = 'ทริปนี้ยังไม่ได้ระบุที่พัก ถามทีมงานในห้องแชทได้เลยครับ';

    /** ยกกำหนดการมาให้ชีตคำถามด่วนกี่รายการ (ที่เหลือกดดูต่อในหน้ากำหนดการเต็ม) */
    public const ITINERARY_LIMIT = 12;

    /**
     * เพดานความปลอดภัยของ "ตัวกำหนดการ" ในข้อความเดียว นับเป็นไบต์ ไม่ใช่เพดานของการอ่าน
     *
     * กำหนดการลงห้องแชทฉบับเต็มเสมอ (ทุกวัน ทุกรายการ ทุกบรรทัดของรายละเอียด)
     * ตัวเลขนี้มีไว้แค่กันไม่ให้ข้อความยาวเกินคอลัมน์ chat_messages.body — TEXT ของ
     * MySQL รับได้ 65,535 ไบต์ ภาษาไทยตัวละ 3 ไบต์ ≈ สองหมื่นตัวอักษร ซึ่งกำหนดการจริง
     * ไม่เคยไปถึง ถ้าถึงเมื่อไหร่ insert จะพังทั้งข้อความ (ปุ่มสตาฟ 500, ข้อความ D-2
     * ไม่ขึ้นเลย) ตัดที่ขอบวันแล้วบอกว่ายังมีอีกกี่รายการยังดีกว่า
     */
    public const ITINERARY_CHAT_MAX_BYTES = 60000;

    /** ขึ้นต้นข้อความกำหนดการทุกฉบับ — ใช้หาข้อความกำหนดการล่าสุดในห้อง */
    public const ITINERARY_MARK = '🗺️';

    public function __construct(
        private ScheduleItineraryService $itineraryService,
    ) {}

    /**
     * ข้อมูลการเดินทางของผู้ใช้คนนี้ในรอบนี้
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user, TripSchedule $schedule): array
    {
        $schedule->loadMissing(['trip', 'vehicle.driver', 'pickupPoints']);
        $booking = $this->bookingOf($user, $schedule);

        return [
            'departure_label' => $schedule->departureLabelThai(),
            'departs_at' => $schedule->departs_at?->toISOString(),
            'booking_ref' => $booking?->booking_ref,
            'pickup' => $this->pickup($booking, $schedule),
            'pickup_points' => $schedule->pickupPoints
                ->sortBy('sort_order')
                ->map(fn (SchedulePickupPoint $p) => $this->pickupPayload($p))
                ->values()
                ->all(),
            'vehicle' => $this->vehicle($schedule),
            'driver' => $this->driver($schedule),
            'staff' => $this->staff($schedule),
            'itinerary' => $this->itinerary($schedule),
            // มื้ออาหารของทริป พร้อมวันที่จริงของรอบนี้ (null = แอดมินยังไม่ได้ระบุ)
            'meals' => $schedule->trip?->meals($schedule->departure_date),
            // น้ำดื่มที่แจก (ของรอบ > ของทริป) — null = ยังไม่ระบุ
            'water' => $schedule->water(),
            // ที่พักรายคืน (ของรอบ > ของทริป) — null = ยังไม่ระบุ
            'lodging' => $schedule->lodging(),
            // "รถถึงไหนแล้ว" — สถานะสดชุดเดียวกับการ์ดบนหน้าจอล็อก (null นอกช่วงวันเดินทาง)
            'live' => $this->live($booking),

            // ข้อความ "ยังไม่รู้" เดินทางมากับ payload เพื่อให้ทุก client พูดเหมือนกัน
            // โดยไม่ต้องก๊อปประโยคไทยไปแปะไว้เองทีละที่
            'pending' => [
                'pickup' => self::PENDING_PICKUP,
                'vehicle' => self::PENDING_VEHICLE,
                'driver' => self::PENDING_DRIVER,
                'staff' => self::PENDING_STAFF,
                'meals' => self::PENDING_MEALS,
                'lodging' => self::PENDING_LODGING,
            ],
        ];
    }

    /**
     * กำหนดการของรอบแบบย่อสำหรับชีตคำถามด่วน — null เมื่อรอบนี้ยังไม่มีกำหนดการ
     * (ทั้งของรอบเองและของทริป) ฝั่งแอปใช้ค่านี้ตัดสินว่าจะโชว์ปุ่มถามไหม
     *
     * รูปร่างของ items เหมือนกับ GET schedules/{id}/itinerary ทุกประการ แอปจะได้
     * วาดด้วยโค้ดชุดเดียวกับหน้ากำหนดการเต็ม
     *
     * @return array<string, mixed>|null
     */
    public function itinerary(TripSchedule $schedule): ?array
    {
        $payload = $this->itineraryService->payload($schedule);
        $items = $payload['items'];

        if ($items === []) {
            return null;
        }

        return [
            'source' => $payload['source'],
            'total' => count($items),
            'items' => array_slice($items, 0, self::ITINERARY_LIMIT),
        ];
    }

    /**
     * กำหนดการในรูปข้อความสำหรับโพสต์ลงห้องแชท — ใช้ทั้งข้อความอัตโนมัติ D-2
     * (TripChatTimelineService), ปุ่ม "ส่งกำหนดการ" ของสตาฟ และข้อความแจ้งเมื่อ
     * แอดมินแก้กำหนดการทีหลัง (AnnounceItineraryChangeJob)
     *
     * $updated เปลี่ยน "เฉพาะบรรทัดหัว" เท่านั้น ที่เหลือของข้อความต้องเหมือนกัน
     * เป๊ะ ๆ เพราะ AnnounceItineraryChangeJob ใช้ส่วนที่เหลือเทียบว่ากำหนดการ
     * เปลี่ยนจริงไหม (แอดมินแก้แล้วแก้กลับ = ไม่ต้องกวนห้อง)
     *
     * คืน null เมื่อยังไม่มีกำหนดการ เพื่อให้ผู้เรียกรอข้อมูลของแอดมินได้
     */
    public function itinerarySummaryText(TripSchedule $schedule, bool $updated = false): ?string
    {
        return $this->itineraryChatMessage($schedule, $updated)['body'] ?? null;
    }

    /**
     * กำหนดการสำหรับโพสต์ลงห้อง พร้อมรูปของแต่ละจุดแวะ — body คือข้อความเดียวกับ
     * itinerarySummaryText() ทุกตัวอักษร ส่วน photos บอกว่ารูปชุดไหนต่อท้ายบรรทัด
     * ที่เท่าไหร่ของ body (after_line นับจาก 0) แอป/เว็บจะได้วาดรูปเล็ก ๆ ใต้เวลา
     * นั้นพอดี ส่วนที่ไม่รู้จัก photos (แจ้งเตือน, ไคลเอนต์เก่า) ก็ยังอ่าน body ได้
     *
     * @return array{body: string, photos: array<int, array{after_line: int, caption: string, images: array<int, string>}>}|null
     */
    public function itineraryChatMessage(TripSchedule $schedule, bool $updated = false): ?array
    {
        $payload = $this->itineraryService->payload($schedule);
        $items = $payload['items'];

        if ($items === []) {
            return null;
        }

        $title = trim((string) ($schedule->trip?->title ?? ''));

        $heading = $updated ? 'กำหนดการมีการปรับ' : 'กำหนดการเดินทาง';

        $lines = [self::ITINERARY_MARK.' '.$heading.($title !== '' ? " — {$title}" : '')];
        $lines[] = 'ออกเดินทาง '.$schedule->departureLabelThai();

        // หน้ากำหนดการในแอปติดหมายเหตุนี้ไว้อยู่แล้วเมื่อแผนมาจากทริป ไม่ใช่ของรอบ
        // ข้อความในห้องต้องบอกเหมือนกัน ไม่งั้นลูกค้าจะอ่านแผนกลาง ๆ เป็นเวลาที่
        // ทีมงานยืนยันแล้ว แล้วมาถามทีหลังว่าทำไมหน้างานไม่ตรง
        if (($payload['source'] ?? '') === 'trip') {
            $lines[] = 'นี่คือแผนของทริปนี้ ทีมงานยังไม่ได้ลงกำหนดการเฉพาะรอบครับ';
        }

        // ส่งฉบับเต็ม — ลูกค้าที่อ่านจากห้องแชทไม่ควรต้องกดไปหน้าอื่นเพื่ออ่านส่วนที่เหลือ
        // (ตัดที่ขอบวันเฉพาะเมื่อชนเพดานของคอลัมน์ ซึ่งกำหนดการจริงไปไม่ถึง)
        [$plan, $shownCount, $planPhotos] = $this->packItineraryBlocks($this->itineraryBlocks($items));

        $photos = [];
        foreach ($planPhotos as $photo) {
            $photo['after_line'] += count($lines);
            $photos[] = $photo;
        }

        $lines = array_merge($lines, $plan);
        $lines[] = '';

        // ปุ่ม "กำหนดการ" เหนือช่องพิมพ์มีทั้งในแอปและบนเว็บแล้ว จึงชี้ไปที่ปุ่มตรง ๆ
        // ได้ — เดิมต้องบอกว่า "ในแอป" เพราะห้องแชทบนเว็บยังไม่มีทางลัดชุดนี้
        $more = count($items) - $shownCount;
        if ($more > 0) {
            $lines[] = "ยังมีอีก {$more} รายการ — กดปุ่ม \"กำหนดการ\" เหนือช่องพิมพ์ ดูฉบับเต็มได้ครับ";
        } else {
            $lines[] = 'ดูย้อนหลังได้ตลอด ที่ปุ่ม "กำหนดการ" เหนือช่องพิมพ์ครับ';
        }

        $lines[] = 'เวลาอาจขยับได้ตามหน้างานและสภาพอากาศ ทีมงานจะแจ้งในห้องนี้ทุกครั้งครับ 🌿';

        return ['body' => implode("\n", $lines), 'photos' => $photos];
    }

    /**
     * แปลงกำหนดการทั้งชุดเป็น "บล็อกต่อวัน" ที่พร้อมโพสต์ — หนึ่งบล็อกคือหัวกลุ่ม
     * (📅 วันแรก) กับรายการใต้มัน เก็บแยกเป็น entry ละรายการเพื่อให้ขั้นตอนแพ็ค
     * รู้ว่าตัดตรงไหนได้บ้างโดยไม่ทำให้เหลือหัววันลอย ๆ ไม่มีรายการ
     *
     * entry หนึ่งรายการ = บรรทัดของมัน + รูปของจุดนั้น (ถ้ามี) และคำบรรยายรูป
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array{heading: array<int, string>, entries: array<int, array{lines: array<int, string>, images: array<int, string>, caption: string}>}>
     */
    private function itineraryBlocks(array $items): array
    {
        // ทริปข้ามวัน หัวกลุ่มอย่าง "วันแรก" ไม่ได้บอกว่าวันไหน — เติมวันที่จริงให้
        // ส่วนทริปวันเดียวไม่ต้อง บรรทัด "ออกเดินทาง ..." ด้านบนบอกไปแล้ว
        $dates = array_unique(array_filter(array_map(
            fn ($item) => trim((string) ($item['item_date'] ?? '')),
            $items,
        )));
        $datedGroups = count($dates) > 1;

        $blocks = [];
        $currentGroup = null;
        $eveGroups = [];

        foreach ($items as $item) {
            $group = $this->itineraryGroupLabel($item, $datedGroups);

            // คืนก่อนวันเดินทางคร่อมเที่ยงคืน (21:30 วันก่อน → 04:00 วันทริป) แต่เป็น
            // คืนเดียวกัน — ทั้งคืนอยู่ใต้หัวข้อเดียว ลงวันที่ของคืนที่เริ่ม
            if (($item['source'] ?? null) === 'trip' && ($item['day'] ?? null) === TripItinerary::EVE_DAY) {
                $group = $eveGroups[(string) ($item['group'] ?? '')] ??= $group;
            }

            if ($blocks === [] || ($group !== null && $group !== $currentGroup)) {
                $currentGroup = $group;
                $blocks[] = [
                    'heading' => $group !== null ? ['', "📅 {$group}"] : [''],
                    'entries' => [],
                ];
            }

            $time = trim((string) ($item['time'] ?? ''));
            $title = trim((string) $item['title']);

            $detail = $this->itineraryDetailLines((string) ($item['detail'] ?? ''));

            // รูปของจุดแวะ (Trip.itinerary stops) — กำหนดการของรอบเองยังไม่มีรูป
            $images = array_values(array_filter(
                array_map(fn ($url) => is_scalar($url) ? trim((string) $url) : '', (array) ($item['images'] ?? [])),
                fn (string $url) => $url !== '',
            ));
            $caption = trim(($time !== '' ? "{$time} น. " : '').$title);

            // หัวข้อที่ซ้ำกับหัวกลุ่มเป๊ะ ๆ ("📅 วันเดินทาง" แล้วต่อด้วย "• วันเดินทาง")
            // ไม่ได้บอกอะไรเพิ่ม — ยกรายละเอียดขึ้นมาเป็นบรรทัดหลักแทน
            if ($detail !== [] && $time === '' && $group !== null && $title === $group) {
                $blocks[array_key_last($blocks)]['entries'][] = [
                    'lines' => array_map(fn (string $line) => '• '.$line, $detail),
                    'images' => $images,
                    'caption' => $caption,
                ];

                continue;
            }

            $blocks[array_key_last($blocks)]['entries'][] = [
                'lines' => array_merge(
                    ['• '.($time !== '' ? "{$time} น. " : '').$title],
                    array_map(fn (string $line) => '  '.$line, $detail),
                ),
                'images' => $images,
                'caption' => $caption,
            ];
        }

        return $blocks;
    }

    /**
     * ยกบล็อกลงข้อความทั้งหมด — จะหยุดก่อนก็ต่อเมื่อชน ITINERARY_CHAT_MAX_BYTES และ
     * ถือ "ทั้งวัน" เป็นหน่วยที่ตัดไม่ได้ วันที่โผล่มาครึ่งเดียวทำให้ลูกค้าเข้าใจว่า
     * ทริปจบตรงนั้น ยอมตัดกลางวันเฉพาะเมื่อวันแรกวันเดียวก็ล้นเพดานแล้ว
     *
     * คืน [บรรทัด, จำนวนรายการที่ยกลง, รูปของรายการที่ยกลง] — after_line ของรูป
     * นับจากบรรทัดแรกของส่วนกำหนดการ ผู้เรียกบวกจำนวนบรรทัดหัวข้อความเอง
     *
     * @param  array<int, array{heading: array<int, string>, entries: array<int, array{lines: array<int, string>, images: array<int, string>, caption: string}>}>  $blocks
     * @return array{0: array<int, string>, 1: int, 2: array<int, array{after_line: int, caption: string, images: array<int, string>}>}
     */
    private function packItineraryBlocks(array $blocks): array
    {
        $lines = [];
        $photos = [];
        $shown = 0;
        $budget = self::ITINERARY_CHAT_MAX_BYTES;

        $append = function (array $entry) use (&$lines, &$photos): void {
            $lines = array_merge($lines, $entry['lines']);

            if ($entry['images'] !== []) {
                $photos[] = [
                    'after_line' => count($lines) - 1,
                    'caption' => $entry['caption'],
                    'images' => $entry['images'],
                ];
            }
        };

        foreach ($blocks as $block) {
            $cost = $this->linesLength($block['heading']);
            foreach ($block['entries'] as $entry) {
                $cost += $this->linesLength($entry['lines']);
            }

            if ($cost <= $budget) {
                $lines = array_merge($lines, $block['heading']);
                foreach ($block['entries'] as $entry) {
                    $append($entry);
                }
                $shown += count($block['entries']);
                $budget -= $cost;

                continue;
            }

            if ($lines !== []) {
                break;
            }

            // วันแรกใหญ่เกินงบ — ยกเข้าไปเท่าที่ไหว ดีกว่าไม่เหลือกำหนดการสักบรรทัด
            $lines = $block['heading'];
            $budget -= $this->linesLength($block['heading']);

            foreach ($block['entries'] as $entry) {
                $entryCost = $this->linesLength($entry['lines']);

                if ($entryCost > $budget && $shown > 0) {
                    break;
                }

                $append($entry);
                $budget -= $entryCost;
                $shown++;
            }

            break;
        }

        return [$lines, $shown, $photos];
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function linesLength(array $lines): int
    {
        // นับเป็นไบต์ เพราะสิ่งที่ถูกจำกัดคือคอลัมน์ในฐานข้อมูล (+1 ต่อบรรทัดคือ \n)
        return array_sum(array_map(fn (string $line) => strlen($line) + 1, $lines));
    }

    /**
     * รายละเอียดของรายการกำหนดการในรูปบรรทัดพร้อมโพสต์ — ครบทุกบรรทัด และคงการ
     * ขึ้นบรรทัดใหม่ที่แอดมินตั้งใจเขียนไว้ (กำหนดการมักเขียนเป็นเวลาบรรทัดละช่วง)
     * ตัดแค่บรรทัดว่างกับช่องว่างซ้ำ
     *
     * @return array<int, string>
     */
    private function itineraryDetailLines(string $detail): array
    {
        $source = [];

        foreach (preg_split('/\r\n|\r|\n/u', trim($detail)) ?: [] as $line) {
            $line = trim((string) preg_replace('/[ \t]+/u', ' ', $line));

            if ($line !== '') {
                $source[] = $line;
            }
        }

        return $source;
    }

    /**
     * หัวข้อกลุ่มของรายการกำหนดการ — กำหนดการของรอบจัดกลุ่มด้วยวันที่จริง
     * ส่วนกำหนดการระดับทริปมาพร้อมชื่อภาค/"วันที่ N" อยู่แล้ว
     *
     * @param  array<string, mixed>  $item
     */
    private function itineraryGroupLabel(array $item, bool $withDate = false): ?string
    {
        $date = trim((string) ($item['item_date'] ?? ''));
        $dateLabel = $date !== '' ? ThaiDate::short(CarbonImmutable::parse($date)) : null;

        // กำหนดการระดับทริปมากับกลุ่มของมันเอง (ชื่อภาค หรือ "วันที่ N") — ใช้ตามนั้น
        // ทั้งชุด จะได้ไม่ปนกันระหว่างหัวข้อวันที่จริงกับ "วันที่ N" ในข้อความเดียว
        $group = trim((string) ($item['group'] ?? ''));

        if ($group !== '') {
            return $withDate && $dateLabel !== null && ! str_contains($group, $dateLabel)
                ? "{$group} · {$dateLabel}"
                : $group;
        }

        return $dateLabel;
    }

    /**
     * มื้ออาหารของรอบในรูปข้อความสำหรับโพสต์ลงห้องแชท — null เมื่อทริปยังไม่ได้
     * ระบุ (บอทต้องเงียบ ปล่อยให้ทีมงานตอบ ไม่ใช่เดาจาก "รวมในราคา")
     */
    public function mealsSummaryText(TripSchedule $schedule): ?string
    {
        $schedule->loadMissing('trip');

        return $schedule->trip?->mealsText($schedule->departure_date);
    }

    /**
     * น้ำดื่มของรอบในรูปข้อความสำหรับโพสต์ลงห้องแชท — null เมื่อยังไม่ได้ระบุ
     * (บอทเงียบ ปล่อยให้ทีมงานตอบ)
     */
    public function waterSummaryText(TripSchedule $schedule): ?string
    {
        $schedule->loadMissing('trip');

        return $schedule->waterText();
    }

    /**
     * ที่พักรายคืนในรูปข้อความสำหรับโพสต์ลงห้องแชท — null เมื่อยังไม่ได้ระบุ
     * (บอทเงียบ ปล่อยให้ทีมงานตอบ)
     */
    public function lodgingSummaryText(TripSchedule $schedule): ?string
    {
        $schedule->loadMissing('trip');

        return $schedule->lodgingText();
    }

    /**
     * ข้อความสรุปการเดินทางของทั้งรอบ — ใช้กับปุ่ม "ส่งสรุปการเดินทาง" ของสตาฟ
     * (โพสต์เข้าห้องแชทให้ทุกคนเห็นพร้อมกัน แทนการพิมพ์ตอบทีละคน)
     */
    public function roundSummaryText(TripSchedule $schedule): string
    {
        $schedule->loadMissing(['trip', 'vehicle.driver', 'pickupPoints', 'staff']);

        $lines = ['📋 สรุปข้อมูลการเดินทาง'];
        $lines[] = 'ออกเดินทาง '.$schedule->departureLabelThai();

        $points = $schedule->pickupPoints->sortBy('sort_order');
        if ($points->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '🚩 จุดรับและเวลา';
            foreach ($points as $point) {
                $lines[] = '• '.$this->pickupLine($point);
            }
        }

        $vehicle = $schedule->vehicle;
        $lines[] = '';
        if ($vehicle) {
            $plate = trim((string) $vehicle->license_plate);
            $color = trim((string) $vehicle->color);
            $detail = collect([
                trim((string) $vehicle->name) ?: trim((string) $vehicle->type),
                $plate !== '' ? "ทะเบียน {$plate}" : null,
                $color !== '' ? "สี{$color}" : null,
            ])->filter()->implode(' · ');
            $lines[] = '🚐 รถ: '.($detail !== '' ? $detail : 'ทีมงานจะยืนยันอีกครั้ง');
        } else {
            $lines[] = '🚐 รถ: '.self::PENDING_VEHICLE;
        }

        $driverName = trim((string) ($vehicle?->driver_name ?? ''));
        $driverPhone = trim((string) ($vehicle?->driver_phone ?? ''));
        $lines[] = '👤 คนขับ: '.($driverName !== '' || $driverPhone !== ''
            ? trim($driverName.' '.($driverPhone !== '' ? "โทร {$driverPhone}" : ''))
            : self::PENDING_DRIVER);

        $staff = $this->staff($schedule);
        if ($staff !== []) {
            $lines[] = '🎽 สตาฟประจำรอบ:';
            foreach ($staff as $member) {
                $phone = $member['phone'] ? " โทร {$member['phone']}" : '';
                $lines[] = '• '.$member['name'].$phone;
            }
        } else {
            $lines[] = '🎽 สตาฟประจำรอบ: '.self::PENDING_STAFF;
        }

        $lines[] = '';
        $lines[] = 'ข้อมูลนี้ดูได้ตลอดในแอป ที่ใบจองของคุณ หรือกดปุ่มคำถามด่วนในห้องแชทได้เลยครับ 🌿';

        return implode("\n", $lines);
    }

    /**
     * สรุปสั้นสำหรับ push เตือนก่อนเดินทาง — จุดรับ/เวลา + ทะเบียน (ถ้ารู้แล้ว)
     * ให้ลูกค้าอ่านจบใน notification โดยไม่ต้องเปิดแอป
     */
    public function reminderLine(Booking $booking): string
    {
        $schedule = $booking->schedule;
        if (! $schedule) {
            return '';
        }

        $parts = [];

        $pickup = $this->pickup($booking, $schedule);
        if ($pickup && $pickup['location']) {
            $where = $pickup['time']
                ? "{$pickup['time']} น. ที่ {$pickup['location']}"
                : "จุดรับ {$pickup['location']}";
            $parts[] = $where;
        }

        $vehicle = $schedule->vehicle;
        $plate = trim((string) ($vehicle?->license_plate ?? ''));
        if ($plate !== '') {
            $parts[] = "รถทะเบียน {$plate}";
        }

        $driverPhone = trim((string) ($vehicle?->driver_phone ?? ''));
        if ($driverPhone !== '') {
            $parts[] = "คนขับ {$driverPhone}";
        }

        return implode(' · ', $parts);
    }

    /**
     * การจอง active ของผู้ใช้ในรอบนี้ (เจ้าของก่อน แล้วค่อยดูว่าเป็นเพื่อนร่วมจองไหม)
     */
    /**
     * สถานะรถตอนนี้ของใบจองนี้ — คำจาก TripActivityService ตรงกับการ์ดบนหน้าจอล็อก
     * คนดูแชทกับคนดูหน้าจอล็อกจะได้ไม่เห็นตัวเลขคนละชุด
     *
     * @return array<string, mixed>|null
     */
    public function live(?Booking $booking): ?array
    {
        if (! $booking) {
            return null;
        }

        $state = app(TripActivityService::class)->stateFor($booking);

        return $state === null ? null : [
            'stage' => $state['stage'],
            'headline' => $state['headline'],
            'detail' => $state['detail'],
            'eta_minutes' => $state['eta_minutes'],
            'updated_at' => $state['updated_at'],
            // ติดตามบนแผนที่ได้เฉพาะรอบที่มีรถพร้อม GPS (รอบบินไม่มี)
            'can_track' => ! $booking->schedule->isFlight() && $booking->schedule->vehicle_id !== null,
        ];
    }

    private function bookingOf(User $user, TripSchedule $schedule): ?Booking
    {
        $booking = Booking::where('schedule_id', $schedule->id)
            ->where('user_id', $user->id)
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->with('pickupPoint')
            ->latest('id')
            ->first();

        if ($booking) {
            return $booking;
        }

        $memberBookingId = BookingMember::where('user_id', $user->id)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->whereHas('booking', fn ($q) => $q
                ->where('schedule_id', $schedule->id)
                ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES))
            ->value('booking_id');

        return $memberBookingId
            ? Booking::with('pickupPoint')->find($memberBookingId)
            : null;
    }

    /**
     * จุดรับของการจองนี้ — จุดที่เลือกไว้, จุดรับแบบปักหมุดเอง หรือ null เมื่อยังไม่ระบุ
     *
     * @return array<string, mixed>|null
     */
    private function pickup(?Booking $booking, TripSchedule $schedule): ?array
    {
        if (! $booking) {
            return null;
        }

        // จุดรับแบบปักหมุดเองที่แอดมินอนุมัติแล้ว มาก่อนจุดรับมาตรฐาน
        if ($booking->custom_pickup_status === 'approved' && $booking->custom_pickup_label) {
            return [
                'label' => 'จุดรับที่คุณปักหมุด',
                'location' => $booking->custom_pickup_label,
                'time' => null,
                'map_url' => ($booking->custom_pickup_lat && $booking->custom_pickup_lng)
                    ? 'https://www.google.com/maps/search/?api=1&query='
                        .$booking->custom_pickup_lat.','.$booking->custom_pickup_lng
                    : null,
                'notes' => $booking->custom_pickup_note,
                'transit' => [],
                'is_custom' => true,
            ];
        }

        $point = $booking->pickupPoint;

        // การจองเก่าที่เก็บแค่ภูมิภาค — จับคู่กับจุดรับของรอบให้
        if (! $point && $booking->pickup_region) {
            $point = $schedule->pickupPoints
                ->firstWhere('region', $booking->pickup_region);
        }

        return $point ? $this->pickupPayload($point) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function pickupPayload(SchedulePickupPoint $point): array
    {
        return [
            'label' => trim((string) $point->region_label) ?: trim((string) $point->pickup_location),
            'location' => trim((string) $point->pickup_location),
            'time' => trim((string) $point->pickup_time) ?: null,
            'map_url' => trim((string) $point->map_url) ?: null,
            'notes' => trim((string) $point->notes) ?: null,
            // รถไฟฟ้าใกล้จุดรับ (สถานี + ทางออก) — ว่าง = ไม่มี/ยังไม่กรอก
            'transit' => $point->transitForCustomer(),
            'is_custom' => false,
        ];
    }

    private function pickupLine(SchedulePickupPoint $point): string
    {
        $where = trim((string) $point->region_label) ?: trim((string) $point->pickup_location);
        $detail = trim((string) $point->pickup_location);
        $time = trim((string) $point->pickup_time);

        $line = $where;
        if ($detail !== '' && $detail !== $where) {
            $line .= " — {$detail}";
        }
        if ($time !== '') {
            $line .= " เวลา {$time} น.";
        }
        // จุดยืนจริงตามคู่มือ "รอตรงไหน" — คำถามที่ตามมาทันทีหลังรู้ชื่อจุด
        $spot = trim((string) $point->meeting_spot);
        if ($spot !== '') {
            $line .= "\n   รอตรง: {$spot}";
        }
        // นั่งรถไฟฟ้ามา — ลงสถานีไหน ทางออกไหน
        foreach (TransitLines::presentList($point->transit) as $station) {
            $line .= "\n   {$station['system']} {$station['line_name']}: สถานี{$station['station']}"
                .($station['exit'] !== null ? " ทางออก {$station['exit']}" : '')
                .($station['walk_minutes'] !== null ? " เดินราว {$station['walk_minutes']} นาที" : '');
        }

        return $line;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function vehicle(TripSchedule $schedule): ?array
    {
        $vehicle = $schedule->vehicle;
        if (! $vehicle) {
            return null;
        }

        return [
            'name' => trim((string) $vehicle->name) ?: trim((string) $vehicle->type),
            'license_plate' => trim((string) $vehicle->license_plate) ?: null,
            'color' => trim((string) $vehicle->color) ?: null,
        ];
    }

    /**
     * ชื่อ-เบอร์คนขับของรอบ (อ่านจากสำเนาบนคันรถ ซึ่ง VehicleDriverService มิเรอร์
     * มาจากทะเบียนคนขับให้แล้ว) — สาธารณะเพราะข้อความสรุปทีมงานในห้องแชท
     * (TripChatTimelineService) ต้องใช้ชุดเดียวกับที่แอปแสดง
     *
     * @return array<string, mixed>|null
     */
    public function driver(TripSchedule $schedule): ?array
    {
        $vehicle = $schedule->vehicle;
        $name = trim((string) ($vehicle?->driver_name ?? ''));
        $phone = trim((string) ($vehicle?->driver_phone ?? ''));

        if ($name === '' && $phone === '') {
            return null;
        }

        return [
            'name' => $name !== '' ? $name : 'คนขับ',
            'phone' => $phone !== '' ? $phone : null,
            'photo' => $vehicle?->driver_photo ?: $vehicle?->driver?->photo,
        ];
    }

    /**
     * สตาฟที่ยังประจำรอบอยู่ (ที่ถูกปลดหลังจบทริปแล้วไม่นับ)
     *
     * สาธารณะด้วยเหตุผลเดียวกับ [driver()] — ห้องแชทสรุปรายชื่อทีมงานให้ลูกค้า
     * ก่อนเดินทาง และต้องเป็นรายชื่อชุดเดียวกับหน้าใบจอง
     *
     * @return array<int, array<string, mixed>>
     */
    public function staff(TripSchedule $schedule): array
    {
        return $schedule->activeStaff()
            ->get(['users.id', 'users.name', 'users.nickname', 'users.phone', 'users.avatar'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => trim((string) $u->nickname) ?: $u->name,
                'phone' => trim((string) $u->phone) ?: null,
                'avatar_url' => $u->avatar_url,
            ])
            ->values()
            ->all();
    }
}
