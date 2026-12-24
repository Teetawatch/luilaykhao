<?php

namespace App\Services;

use App\Events\ChatMessageSent;
use App\Events\ChatMessageUpdated;
use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\ChatMessage;
use App\Models\ChatReaction;
use App\Models\ChatRead;
use App\Models\ChatRoomPreference;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\Countries;
use App\Support\MediaDisk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatService
{
    /**
     * ข้อความระบบที่มีปุ่มให้กด — แอปวาดปุ่มตาม cta และเปิดหน้าที่ข้อความพูดถึง
     * ได้จากห้องแชทเลย ไม่ต้องออกไปหาเอง แอปรุ่นเก่าที่ไม่รู้จัก cta ไหนก็แค่ไม่วาดปุ่ม
     *
     * - intro / contacts — ชวนแนะนำตัว / แลกคอนแทค
     * - track_van — แผนที่ติดตามรถ (แอปซ่อนปุ่มนอกวันเดินทางและสำหรับทีมงาน)
     * - trip_day — หน้า "วันเดินทาง" ของใบจองฉัน
     * - itinerary — กำหนดการของรอบ
     * - pickup — จุดรับ/เวลาขึ้นรถของฉัน
     * - rooms — ห้องพักของรอบ
     * - review — เขียนรีวิวทริป (ลูกทริปที่ยังไม่ได้รีวิว)
     * - trip_feed — ฟีดรูปของทริป (เก็บรูปไว้ก่อนห้องแชทถูกลบ)
     */
    public const CTA_BY_SYSTEM_KEY = [
        'intro_3d' => 'intro',
        'contacts_end' => 'contacts',
        TripDepartureService::CHAT_KEY => 'track_van',
        'departure_soon' => 'trip_day',
        'itinerary_2d' => 'itinerary',
        'pickup_eve' => 'pickup',
        'trip_end' => 'review',
        'photos_expiring' => 'trip_feed',
    ];

    /** คีย์ที่มีเลขต่อท้าย (ต่อจุดรับ/ต่อวัน/ต่อครั้ง) — จับด้วยคำนำหน้า */
    public const CTA_BY_SYSTEM_KEY_PREFIX = [
        'pickup_arrived_' => 'track_van',
        'pickup_mates_' => 'trip_day',
        TripChatTimelineService::DAY_BRIEF_PREFIX => 'itinerary',
        ScheduleRoomService::CHAT_KEY_PREFIX => 'rooms',
    ];

    /**
     * หมวดของข้อความระบบตามคำนำหน้า system_key — แอปเลือกไอคอน/รูปแบบจากหมวด
     * (people = คนเข้าห้อง วาดเป็นแถวเหตุการณ์กลางจอ, alert = โทนเตือน) ส่งหมวด
     * ออกไปแทน key ดิบ เพราะ key มีเลขการจอง/ผู้ใช้ติดอยู่ เรียงจากเจาะจงไปกว้าง
     * (คำนำหน้าแรกที่ตรงชนะ)
     */
    public const SYSTEM_KIND_BY_PREFIX = [
        'member_joined:' => 'people',
        'member_replaced:' => 'people',
        'seat_handover:' => 'people',
        'staff_joined:' => 'team',
        'crew_contacts' => 'team',
        'sos:' => 'alert',
        'incident:' => 'alert',
        'force_majeure_resumed:' => 'status',
        'force_majeure:' => 'alert',
        'underfilled_notice' => 'status',
        'guaranteed' => 'status',
        'departure_confirmed:' => 'status',
        'sold_out' => 'status',
        TripDepartureService::CHAT_KEY => 'vehicle',
        'vehicle_ready:' => 'vehicle',
        'all_departed' => 'vehicle',
        'departure_soon' => 'vehicle',
        'pickup_arrived_' => 'vehicle',
        'stop_all:' => 'vehicle',
        'pickup_eve' => 'pickup',
        'pickup_mates_' => 'pickup',
        'itinerary_2d' => 'itinerary',
        TripChatTimelineService::DAY_BRIEF_PREFIX => 'itinerary',
        'weather_2d' => 'weather',
        'countdown_7d' => 'countdown',
        'prepare_3d' => 'prepare',
        'intro_3d' => 'people',
        'trip_faq' => 'help',
        'auto_answer_' => 'help',
        'permit_' => 'document',
        'vote_result:' => 'poll',
        'birthday:' => 'celebration',
        'photos_expiring' => 'photos',
        'trip_end' => 'review',
        'contacts_end' => 'people',
        ScheduleRoomService::CHAT_KEY_PREFIX => 'rooms',
    ];

    /** ข้อความต้อนรับของห้อง (ensureWelcome) — แถวเก่าไม่มี system_key จึงจำจากต้นข้อความ */
    private const WELCOME_PREFIX = 'ยินดีต้อนรับเข้าสู่ห้องแชท';

    /** อีโมจิที่อนุญาตให้รีแอกชันได้ */
    public const REACTION_EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🙏'];

    /**
     * การจองที่ยังนับว่า "อยู่ในทริปนี้" สำหรับป้าย "ออกจากทริปแล้ว" — ต่างจาก
     * ACTIVE_BOOKING_STATUSES ตรงที่รวม completed ด้วย ทริปจบแล้วไม่ได้แปลว่าใครออก
     */
    private const STILL_IN_TRIP_STATUSES = ['pending', 'confirmed', 'completed'];

    /** @var array<int, array<int, true>> scheduleId => set ของ user id ที่ยังอยู่ในทริป */
    private array $tripPeopleCache = [];

    /**
     * ผู้ใช้เข้าถึงห้องแชทของรอบเดินทางนี้ได้หรือไม่
     * - มีการจอง active (pending/confirmed) ในรอบนี้, หรือ
     * - เป็นสตาฟที่ถูก assign ในรอบนี้, หรือ
     * - เป็น admin / operator
     */
    public function canAccess(User $user, TripSchedule $schedule): bool
    {
        if ($user->hasAnyRole(['admin', 'operator'])) {
            return true;
        }

        if ($this->isAssignedStaff($user, $schedule)) {
            return true;
        }

        $isOwner = Booking::where('schedule_id', $schedule->id)
            ->where('user_id', $user->id)
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->exists();

        if ($isOwner) {
            return true;
        }

        // เพื่อนที่ถูกเชิญเข้าการจอง (companion) ก็เข้าห้องแชทของรอบนี้ได้
        return BookingMember::where('user_id', $user->id)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->whereHas('booking', fn ($q) => $q
                ->where('schedule_id', $schedule->id)
                ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES))
            ->exists();
    }

    /**
     * บทบาทของผู้ส่งในห้องนี้ — ใช้แสดงป้ายกำกับฝั่ง client
     */
    public function senderRole(User $user, TripSchedule $schedule): string
    {
        if ($this->isAssignedStaff($user, $schedule)) {
            return 'staff';
        }

        if ($user->hasAnyRole(['admin', 'operator'])) {
            return 'admin';
        }

        return 'customer';
    }

    /**
     * user id ของสมาชิกที่ควรได้รับ push เมื่อมีข้อความใหม่
     * = ลูกค้าที่จอง active + สตาฟที่ assign (ไม่รวม admin เพื่อกัน push รั่วทุกทริป)
     */
    public function pushRecipientIds(TripSchedule $schedule): Collection
    {
        $customerIds = Booking::where('schedule_id', $schedule->id)
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->whereNotNull('user_id')
            ->pluck('user_id');

        // เพื่อนที่เข้าร่วมการจอง (companion) ก็ควรได้รับ push ของห้องนี้ด้วย
        $memberIds = BookingMember::where('status', BookingMember::STATUS_ACTIVE)
            ->whereNotNull('user_id')
            ->whereHas('booking', fn ($q) => $q
                ->where('schedule_id', $schedule->id)
                ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES))
            ->pluck('user_id');

        $staffIds = $schedule->staff()->pluck('users.id');

        return $customerIds->merge($memberIds)->merge($staffIds)->unique()->values();
    }

    /**
     * ผู้ชมคนนี้น่าจะเป็นลูกค้าต่างชาติไหม — แอปขึ้นป้าย "ทีมงานพูดไทย" ให้ทำใจ
     * ไว้ก่อนว่าสตาฟสื่อสารภาษาไทยเป็นหลัก และระบบแปลอัตโนมัติใช้เดาภาษาที่อ่าน
     *
     * ไม่ดูภาษาของเครื่อง: คนไทยจำนวนมากตั้งมือถือเป็นภาษาอังกฤษ ดูจากสิ่งที่
     * ลูกค้าบอกเราเอง — ภาษาแอป, สัญชาติในบัญชี, หรือสัญชาติของ "ที่นั่งของเขาเอง"
     * ในใบจองรอบนี้ (TripActivityViewer::seatsOf: สมาชิก = ที่นั่งที่ถือ, เจ้าของ =
     * ที่นั่งที่สมาชิกคนอื่นไม่ได้ถือ) — คนไทยที่จองให้เพื่อนต่างชาติซึ่งรับที่นั่ง
     * ไปแล้วจึงไม่ถูกนับเป็นต่างชาติ เพื่อนที่ไม่ได้สมัครบัญชียังแยกไม่ออก
     */
    public function viewerLikelyForeign(User $user, TripSchedule $schedule): bool
    {
        $locale = strtolower(trim((string) $user->locale));
        if ($locale !== '' && $locale !== 'th') {
            return true;
        }

        $nationality = strtoupper(trim((string) $user->nationality));
        if ($nationality !== '' && $nationality !== Countries::HOME) {
            return true;
        }

        $bookings = Booking::query()
            ->where('schedule_id', $schedule->id)
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->where(fn (Builder $q) => $q
                ->where('user_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m
                    ->where('user_id', $user->id)
                    ->where('status', BookingMember::STATUS_ACTIVE)))
            ->with(['passengers:id,booking_id,nationality', 'members'])
            ->get();

        // สมาชิกที่ยังไม่ได้รับที่นั่ง = น่าจะเป็นหนึ่งในผู้เดินทาง ดูทั้งใบ; เจ้าของที่ทุก
        // ที่นั่งมีคนถือไปแล้ว = ไม่ได้ไปเอง (จองให้คนอื่น) ไม่มีสัญญาณจากใบนี้
        return $bookings->contains(fn (Booking $booking) => TripActivityViewer::seatsOf(
            $booking,
            (int) $user->id,
            fallback: (int) $booking->user_id !== (int) $user->id,
        )
            ->contains(function (BookingPassenger $p) {
                $code = strtoupper(trim((string) $p->nationality));

                return $code !== '' && $code !== Countries::HOME;
            }));
    }

    /**
     * รายชื่อสมาชิกในห้องแชทของรอบนี้ = ลูกค้าที่จอง active + เพื่อนที่ถูกเชิญ
     * (companion) + สตาฟที่ assign แต่ละคนพร้อมบทบาทสำหรับแสดงป้ายกำกับ
     * (admin/operator เข้าถึงได้แต่ไม่นับเป็นสมาชิกประจำรอบ)
     *
     * @return Collection<int, array{user: User, role: string}>
     */
    public function members(TripSchedule $schedule): Collection
    {
        $customerIds = Booking::where('schedule_id', $schedule->id)
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->whereNotNull('user_id')
            ->pluck('user_id');

        $companionIds = BookingMember::where('status', BookingMember::STATUS_ACTIVE)
            ->whereNotNull('user_id')
            ->whereHas('booking', fn ($q) => $q
                ->where('schedule_id', $schedule->id)
                ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES))
            ->pluck('user_id');

        $staffIds = $schedule->staff()->pluck('users.id');

        $allIds = $customerIds->merge($companionIds)->merge($staffIds)->unique()->values();

        if ($allIds->isEmpty()) {
            return collect();
        }

        $users = User::with('loyaltyAccount:id,user_id,tier')
            ->whereIn('id', $allIds)
            ->get(['id', 'name', 'nickname', 'avatar', 'phone']);
        $staffSet = $staffIds->unique();

        // Staff badge wins when a user is both booked and assigned as staff.
        return $users->map(fn (User $u) => [
            'user' => $u,
            'role' => $staffSet->contains($u->id) ? 'staff' : 'customer',
        ])->values();
    }

    /**
     * id ของรอบเดินทางที่ผู้ใช้เป็นสมาชิกห้องแชท (ลูกค้าที่จอง active + เพื่อนที่
     * ถูกเชิญ + สตาฟที่ assign) ใช้สร้างรายการ "แชทของฉัน"
     *
     * @return Collection<int, int>
     */
    public function userScheduleIds(User $user): Collection
    {
        $bookingScheduleIds = Booking::where('user_id', $user->id)
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->pluck('schedule_id');

        $companionScheduleIds = BookingMember::where('user_id', $user->id)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->whereHas('booking', fn ($q) => $q
                ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES))
            ->with('booking:id,schedule_id')
            ->get()
            ->pluck('booking.schedule_id');

        $staffScheduleIds = $user->assignedSchedules()->pluck('trip_schedules.id');

        return $bookingScheduleIds
            ->merge($companionScheduleIds)
            ->merge($staffScheduleIds)
            ->filter()
            ->unique()
            ->values();
    }

    public function markRead(User $user, TripSchedule $schedule, int $messageId): void
    {
        $read = ChatRead::firstOrNew([
            'schedule_id' => $schedule->id,
            'user_id' => $user->id,
        ]);

        if ($messageId > (int) $read->last_read_message_id) {
            $read->last_read_message_id = $messageId;
            $read->save();
        }
    }

    /** ระดับการแจ้งเตือนของผู้ใช้คนนี้ในห้องนี้ (ไม่มีแถว = ทุกข้อความ) */
    public function notifyLevel(User $user, TripSchedule $schedule): string
    {
        return $this->notifyLevels($schedule->id, [$user->id])[$user->id]
            ?? ChatRoomPreference::LEVEL_ALL;
    }

    /**
     * ระดับการแจ้งเตือนของหลายคนในห้องเดียว — คืนเฉพาะคนที่เปลี่ยนจากค่าเริ่มต้น
     *
     * @param  iterable<int>  $userIds
     * @return array<int, string> user_id => notify_level
     */
    public function notifyLevels(int $scheduleId, iterable $userIds): array
    {
        $ids = collect($userIds)->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return ChatRoomPreference::where('schedule_id', $scheduleId)
            ->whereIn('user_id', $ids)
            ->pluck('notify_level', 'user_id')
            ->mapWithKeys(fn ($level, $userId) => [(int) $userId => (string) $level])
            ->all();
    }

    /**
     * ระดับที่มีผลจริงตอนนี้ — "เงียบจนใกล้วันเดินทาง" กลายเป็น "ทุกข้อความ"
     * ตั้งแต่ UNTIL_TRIP_DAYS วันก่อนเดินทาง (นับตามวันที่ไทย)
     */
    public function effectiveLevel(string $level, TripSchedule $schedule): string
    {
        if ($level !== ChatRoomPreference::LEVEL_UNTIL_TRIP) {
            return $level;
        }

        return $this->untilTripActive($schedule)
            ? ChatRoomPreference::LEVEL_IMPORTANT
            : ChatRoomPreference::LEVEL_ALL;
    }

    /** ยังอยู่ในช่วง "เงียบไว้ก่อน" ไหม (ยังเหลือมากกว่า UNTIL_TRIP_DAYS วัน) */
    public function untilTripActive(TripSchedule $schedule): bool
    {
        $departure = $schedule->departure_date?->toDateString();
        if ($departure === null) {
            return false;
        }

        $wakeOn = Carbon::parse($departure, 'Asia/Bangkok')
            ->subDays(ChatRoomPreference::UNTIL_TRIP_DAYS)
            ->toDateString();

        return now('Asia/Bangkok')->toDateString() < $wakeOn;
    }

    /** วันที่ (Y-m-d) ที่ "เงียบไว้ก่อน" จะกลับมาแจ้งทุกข้อความ */
    public function untilTripWakesOn(TripSchedule $schedule): ?string
    {
        $departure = $schedule->departure_date?->toDateString();

        return $departure === null ? null : Carbon::parse($departure, 'Asia/Bangkok')
            ->subDays(ChatRoomPreference::UNTIL_TRIP_DAYS)
            ->toDateString();
    }

    /** ตั้งระดับการแจ้งเตือน — กลับไป "ทุกข้อความ" = ลบแถวทิ้ง */
    public function setNotifyLevel(User $user, TripSchedule $schedule, string $level): void
    {
        $match = ['schedule_id' => $schedule->id, 'user_id' => $user->id];

        if ($level === ChatRoomPreference::LEVEL_ALL) {
            ChatRoomPreference::where($match)->delete();

            return;
        }

        ChatRoomPreference::updateOrCreate($match, ['notify_level' => $level]);
    }

    /**
     * ข้อความที่ผู้ใช้คนนี้ควรเห็น — ตัดข้อความที่ถูกซ่อนจากการรายงาน
     * และข้อความของคนที่บล็อกกันไว้ออก
     *
     * ใช้ผ่าน ->tap() ทุกที่ที่ดึงข้อความในห้อง เพื่อให้เงื่อนไขอยู่ที่เดียว
     * ไม่ต้องไปจำว่าเส้นทางไหนกรองแล้วบ้าง
     *
     * @param  Builder<ChatMessage>  $query
     */
    public function scopeVisibleTo($query, ?User $user)
    {
        $query->whereNull('hidden_at');

        $blocked = app(ModerationService::class)->hiddenAuthorIds($user);

        if ($blocked !== []) {
            $query->where(function ($q) use ($blocked) {
                // ข้อความระบบไม่มีเจ้าของ (user_id เป็น null) ต้องไม่หายไปด้วย
                $q->whereNull('user_id')->orWhereNotIn('user_id', $blocked);
            });
        }

        return $query;
    }

    public function unreadCount(User $user, TripSchedule $schedule): int
    {
        $lastRead = (int) ChatRead::where('schedule_id', $schedule->id)
            ->where('user_id', $user->id)
            ->value('last_read_message_id');

        return ChatMessage::where('schedule_id', $schedule->id)
            ->tap(fn ($q) => $this->scopeVisibleTo($q, $user))
            ->where('id', '>', $lastRead)
            ->when($user->exists, fn ($q) => $q->where(function ($w) use ($user) {
                $w->whereNull('user_id')->orWhere('user_id', '!=', $user->id);
            }))
            ->count();
    }

    /**
     * สิทธิ์ดูแลห้อง (ปักหมุด / ลบข้อความ) = สตาฟที่ assign หรือ admin/operator
     */
    public function canModerate(User $user, TripSchedule $schedule): bool
    {
        return $this->isAssignedStaff($user, $schedule)
            || $user->hasAnyRole(['admin', 'operator']);
    }

    /**
     * โพสต์ข้อความระบบเข้าห้อง (เช่น "คนขับออกเดินทางแล้ว") แล้วกระจายเรียลไทม์
     *
     * $systemKey = คีย์ของข้อความอัตโนมัติตามไทม์ไลน์ (unique ต่อห้อง) ปล่อยว่าง
     * ได้สำหรับข้อความระบบทั่วไปที่โพสต์ซ้ำได้
     *
     * $bodyPhotos = รูปที่แทรกระหว่างบรรทัดของ body [{after_line, caption, images}]
     * (ดู TripFactsService::itineraryChatMessage)
     *
     * @param  array<int, array{after_line: int, caption: string, images: array<int, string>}>|null  $bodyPhotos
     */
    public function postSystem(
        TripSchedule $schedule,
        string $body,
        ?string $systemKey = null,
        ?string $imagePath = null,
        ?array $bodyPhotos = null,
    ): ChatMessage {
        $message = ChatMessage::create([
            'schedule_id' => $schedule->id,
            'user_id' => null,
            'sender_role' => 'system',
            'system_key' => $systemKey,
            'body' => $body,
            'body_photos' => $bodyPhotos !== [] ? $bodyPhotos : null,
            'image_path' => $imagePath,
        ]);

        broadcast(new ChatMessageSent($message));

        return $message;
    }

    /**
     * โพสต์ข้อความต้อนรับครั้งแรกของห้อง — เรียกแบบ lazy ตอนเปิดห้องครั้งแรกที่
     * ยังไม่มีข้อความใดเลย เพื่อให้ทุกห้องเริ่มต้นด้วยการทักทาย idempotent โดย
     * เช็คว่ามีข้อความระบบประเภทต้อนรับอยู่แล้วหรือยัง
     */
    public function ensureWelcome(TripSchedule $schedule): void
    {
        $hasAny = ChatMessage::where('schedule_id', $schedule->id)->exists();
        if ($hasAny) {
            return;
        }

        $title = $schedule->trip?->title ?? 'ทริปนี้';
        $this->postSystem(
            $schedule,
            "ยินดีต้อนรับเข้าสู่ห้องแชท “{$title}” 🎉 ใช้ห้องนี้พูดคุยกับเพื่อนร่วมทริปและทีมงานได้เลย ทีมงานจะคอยดูแลและอัปเดตข่าวสารให้นะครับ 🌿",
        );
    }

    /**
     * แก้ไขเนื้อหาข้อความ (เฉพาะข้อความตัวอักษรของเจ้าของ) แล้วกระจายเรียลไทม์
     */
    public function editMessage(ChatMessage $message, string $body): ChatMessage
    {
        $message->forceFill([
            'body' => $body,
            'edited_at' => now(),
        ])->save();

        $message->load(['user', 'replyTo.user', 'reactions']);
        broadcast(new ChatMessageUpdated($message));

        // เนื้อหาใหม่ต้องแปลใหม่ — คำแปลเก่าไม่ตรง hash แล้วจึงไม่ถูกส่งออกไปอีก
        app(ChatTranslationService::class)->queueFor($message);

        return $message;
    }

    /**
     * ลบข้อความแบบ soft — เก็บแถวไว้เพื่อความต่อเนื่องของเธรด แต่ล้างเนื้อหา
     * ปลดหมุดถ้าถูกปักไว้ แล้วกระจายให้ทุกเครื่องอัปเดตเป็น "ข้อความถูกลบ"
     */
    public function deleteMessage(ChatMessage $message): void
    {
        foreach ([$message->image_path, $message->audio_path] as $path) {
            if ($path) {
                Storage::disk(MediaDisk::name())->delete($path);
            }
        }

        $message->forceFill([
            'is_deleted' => true,
            'body' => null,
            'image_path' => null,
            'audio_path' => null,
            'audio_duration_ms' => null,
            'mentions' => null,
            'pinned_at' => null,
            'pinned_by_id' => null,
        ])->save();

        // คำแปลคือเนื้อหาเดิมอีกภาษา — ลบข้อความแล้วต้องไม่เหลือค้าง
        app(ChatTranslationService::class)->forget($message);

        $message->load(['user', 'replyTo.user', 'reactions']);
        broadcast(new ChatMessageUpdated($message));
    }

    /**
     * คัดเฉพาะ user_id ที่เป็นสมาชิกห้องนี้จริง จากรายการ mention ที่ client ส่งมา
     *
     * @param  array<int|string>  $ids
     * @return array<int, int>
     */
    public function sanitizeMentions(TripSchedule $schedule, array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $memberIds = $this->pushRecipientIds($schedule)
            ->map(fn ($id) => (int) $id)
            ->all();

        return collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => in_array($id, $memberIds, true))
            ->unique()
            ->values()
            ->all();
    }

    /** ปักหมุดได้พร้อมกันกี่ข้อความต่อห้อง — เกินแล้วอันที่ปักนานสุดหลุดเอง */
    public const MAX_PINS = 3;

    /**
     * ปักหมุดข้อความ — ห้องหนึ่งปักได้ MAX_PINS อัน ปักเพิ่มเกินแล้วอันเก่าสุดหลุด
     * (แอป/เว็บรุ่นเก่าที่รู้จักหมุดเดียวยังเห็นอันล่าสุดผ่าน pinned_message)
     */
    public function pinMessage(User $user, ChatMessage $message): ChatMessage
    {
        $message->forceFill([
            'pinned_at' => now(),
            'pinned_by_id' => $user->id,
        ])->save();

        $keep = ChatMessage::where('schedule_id', $message->schedule_id)
            ->whereNotNull('pinned_at')
            ->orderByDesc('pinned_at')
            ->orderByDesc('id')
            ->limit(self::MAX_PINS)
            ->pluck('id');

        ChatMessage::where('schedule_id', $message->schedule_id)
            ->whereNotNull('pinned_at')
            ->whereNotIn('id', $keep)
            ->update(['pinned_at' => null, 'pinned_by_id' => null]);

        return $message;
    }

    public function unpinMessage(ChatMessage $message): void
    {
        $message->forceFill(['pinned_at' => null, 'pinned_by_id' => null])->save();
    }

    public function pinnedMessage(TripSchedule $schedule): ?ChatMessage
    {
        return $this->pinnedMessages($schedule)->first();
    }

    /**
     * หมุดทั้งหมดของห้อง ปักล่าสุดก่อน
     *
     * @return Collection<int, ChatMessage>
     */
    public function pinnedMessages(TripSchedule $schedule): Collection
    {
        return ChatMessage::where('schedule_id', $schedule->id)
            ->whereNull('hidden_at')
            ->where('is_deleted', false)
            ->whereNotNull('pinned_at')
            ->with(['user:id,name,nickname,avatar', 'user.loyaltyAccount:id,user_id,tier', 'pinnedBy:id,name,nickname'])
            ->orderByDesc('pinned_at')
            ->orderByDesc('id')
            ->limit(self::MAX_PINS)
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pinnedPayloads(TripSchedule $schedule): array
    {
        return $this->pinnedMessages($schedule)
            ->map(fn (ChatMessage $m) => $this->pinnedPayload($m))
            ->values()
            ->all();
    }

    /**
     * สลับรีแอกชันของผู้ใช้บนข้อความ (กดซ้ำ = เอาออก) คืนค่ารายการรีแอกชันรวม
     */
    public function toggleReaction(User $user, ChatMessage $message, string $emoji): array
    {
        if (! in_array($emoji, self::REACTION_EMOJIS, true)) {
            $emoji = self::REACTION_EMOJIS[0];
        }

        $existing = ChatReaction::where('message_id', $message->id)
            ->where('user_id', $user->id)
            ->where('emoji', $emoji)
            ->first();

        if ($existing) {
            $existing->delete();
        } else {
            ChatReaction::create([
                'message_id' => $message->id,
                'user_id' => $user->id,
                'emoji' => $emoji,
            ]);
        }

        return $this->aggregateReactions($message->fresh('reactions'));
    }

    /**
     * รวมรีแอกชันของข้อความเป็น [{emoji, count, user_ids}] เรียงตามจำนวน
     *
     * @return array<int, array{emoji: string, count: int, user_ids: array<int>}>
     */
    public function aggregateReactions(ChatMessage $message): array
    {
        $reactions = $message->relationLoaded('reactions')
            ? $message->reactions
            : $message->reactions()->get();

        return $reactions
            ->groupBy('emoji')
            ->map(fn ($group, $emoji) => [
                'emoji' => $emoji,
                'count' => $group->count(),
                'user_ids' => $group->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all(),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * แปลงข้อความเป็น payload สำหรับ API / broadcast (รวม reply, reactions, pin)
     */
    public function presentMessage(ChatMessage $message, ?int $currentUserId = null): array
    {
        $user = $message->user;
        $deleted = (bool) $message->is_deleted;

        return [
            'id' => $message->id,
            // เครื่องผู้ส่งใช้จับคู่กับฟองที่ขึ้นไว้ก่อนได้คำตอบ
            'client_token' => $message->client_token,
            'schedule_id' => $message->schedule_id,
            'body' => $deleted ? null : $message->body,
            // รูปแทรกระหว่างบรรทัด (กำหนดการที่มีรูปของแต่ละจุดแวะ) — after_line ชี้บรรทัดของ body
            'body_photos' => $deleted ? null : ($message->body_photos ?: null),
            'image_url' => $deleted ? null : $message->image_url,
            'audio_url' => $deleted ? null : $message->audio_url,
            'audio_duration_ms' => $deleted ? null : $message->audio_duration_ms,
            // สติกเกอร์ — body ยังเป็นข้อความสำรอง "[สติกเกอร์] …" สำหรับไคลเอนต์ที่ไม่รู้จัก
            'sticker' => app(StickerService::class)->forMessage($message),
            'sender_role' => $message->sender_role,
            // ลูกทริปที่ยกเลิกการจอง/ถูกถอดจากใบจองไปแล้ว — แอปต่อป้ายเทา ๆ
            // "ออกจากทริปแล้ว" ที่ชื่อ ตั้งใจไม่ประกาศในห้องและไม่บอกเหตุผล
            'sender_left' => $this->senderLeft($message),
            'is_mine' => $currentUserId !== null && $message->user_id === $currentUserId,
            'is_deleted' => $deleted,
            'edited_at' => $message->edited_at?->toISOString(),
            'mentions' => $deleted ? [] : array_map('intval', $message->mentions ?? []),
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'nickname' => $user->nickname,
                'avatar_url' => $user->avatar_url,
                ...$user->tierBadge(),
            ] : null,
            'reply_to' => $this->presentReplyExcerpt($message->replyTo),
            'reactions' => $this->aggregateReactions($message),
            'poll' => $this->presentPoll($message, $currentUserId),
            'food_round' => $this->presentFoodRound($message),
            'rest_stop' => $this->presentRestStop($message),
            'collection' => $this->presentCollection($message),
            'lost_item' => $this->presentLostItem($message),
            'trail_check' => $this->presentCard($message, 'trailCheck', fn ($c) => app(ChatTrailService::class)->present($c, viewerId: $currentUserId)),
            'dropoff' => $this->presentCard($message, 'dropoffRound', fn ($c) => app(ChatDropoffService::class)->present($c, viewerId: $currentUserId)),
            'wellness' => $this->presentCard($message, 'wellnessCheck', fn ($c) => app(ChatWellnessService::class)->present($c, viewerId: $currentUserId)),
            'porter' => $this->presentCard($message, 'porterRound', fn ($c) => app(ChatPorterService::class)->present($c, viewerId: $currentUserId)),
            'staff_intro' => app(StaffIntroService::class)->forMessage($message),
            // การ์ดแนะนำตัวของลูกทริป
            'intro' => app(ChatIntroService::class)->forMessage($message),
            // ปุ่มบนข้อความระบบบางตัว (แนะนำตัว, ดูตำแหน่งรถ, กำหนดการ, รีวิว …)
            'cta' => self::ctaFor($message->system_key),
            // หมวดของข้อความระบบ (null = ไม่ใช่ข้อความระบบ) — ดู SYSTEM_KIND_BY_PREFIX
            'system_kind' => self::systemKindFor($message),
            // "รับทราบ" ใต้ประกาศ — null = ไม่ได้ขอ
            'ack' => app(ChatAckService::class)->present($message, $currentUserId),
            'is_pinned' => $message->pinned_at !== null,
            // คำแปลอัตโนมัติที่มีแล้ว {lang: {text, source_lang}} — แอปหยิบภาษาของตัวเอง
            // (เฉพาะเมื่อ eager load มา; ข้อความที่ยังไม่แปลได้ทีหลังทาง chat.message.translated)
            'translations' => app(ChatTranslationService::class)->presentTranslations($message),
            'created_at' => $message->created_at?->toISOString(),
        ];
    }

    /** หมวดของข้อความระบบ — null = ไม่ใช่ข้อความระบบ, general = ไม่รู้จัก key */
    public static function systemKindFor(ChatMessage $message): ?string
    {
        if ($message->sender_role !== 'system') {
            return null;
        }

        $key = (string) $message->system_key;
        if ($key === '') {
            return str_starts_with((string) $message->body, self::WELCOME_PREFIX) ? 'welcome' : 'general';
        }

        foreach (self::SYSTEM_KIND_BY_PREFIX as $prefix => $kind) {
            if (str_starts_with($key, $prefix)) {
                return $kind;
            }
        }

        return 'general';
    }

    /** ปุ่มของข้อความระบบตาม system_key — null = ไม่มีปุ่ม */
    public static function ctaFor(?string $systemKey): ?string
    {
        if ($systemKey === null || $systemKey === '') {
            return null;
        }

        if (isset(self::CTA_BY_SYSTEM_KEY[$systemKey])) {
            return self::CTA_BY_SYSTEM_KEY[$systemKey];
        }

        foreach (self::CTA_BY_SYSTEM_KEY_PREFIX as $prefix => $cta) {
            if (str_starts_with($systemKey, $prefix)) {
                return $cta;
            }
        }

        return null;
    }

    /**
     * คนส่งข้อความนี้ (ลูกทริป) ไม่ได้อยู่ในทริปแล้วหรือยัง — นับเฉพาะลูกทริป
     * ทีมงาน/แอดมินมีทางเข้าออกรอบของตัวเอง (การ์ดแนะนำทีมงานถูกลบตอนถอดออก)
     */
    public function senderLeft(ChatMessage $message): bool
    {
        if ($message->sender_role !== 'customer' || ! $message->user_id) {
            return false;
        }

        return ! isset($this->tripPeopleIds((int) $message->schedule_id)[(int) $message->user_id]);
    }

    /**
     * ลืมรายชื่อที่จำไว้ — เรียกก่อนโหลดหน้าข้อความ เผื่อ instance นี้อยู่นาน
     * (route เก็บ controller ตัวเดิมไว้ใช้ซ้ำ) จะได้ไม่เห็นรายชื่อของคำขอก่อน
     */
    public function forgetTripPeople(int $scheduleId): void
    {
        unset($this->tripPeopleCache[$scheduleId]);
    }

    /**
     * user id ทุกคนที่ยังอยู่ในทริปนี้ (เจ้าของการจอง + เพื่อนที่ผูกใบจอง + ทีมงาน)
     * จำไว้ต่อ instance — หนึ่งหน้าข้อความถามฐานข้อมูลครั้งเดียว ไม่ใช่ทุกข้อความ
     *
     * @return array<int, true>
     */
    private function tripPeopleIds(int $scheduleId): array
    {
        if (isset($this->tripPeopleCache[$scheduleId])) {
            return $this->tripPeopleCache[$scheduleId];
        }

        $ownerIds = Booking::where('schedule_id', $scheduleId)
            ->whereIn('status', self::STILL_IN_TRIP_STATUSES)
            ->whereNotNull('user_id')
            ->pluck('user_id');

        $companionIds = BookingMember::where('status', BookingMember::STATUS_ACTIVE)
            ->whereNotNull('user_id')
            ->whereHas('booking', fn ($q) => $q
                ->where('schedule_id', $scheduleId)
                ->whereIn('status', self::STILL_IN_TRIP_STATUSES))
            ->pluck('user_id');

        $staffIds = TripSchedule::find($scheduleId)?->staff()->pluck('users.id') ?? collect();

        return $this->tripPeopleCache[$scheduleId] = $ownerIds
            ->merge($companionIds)
            ->merge($staffIds)
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }

    /**
     * โพลที่แนบกับข้อความ (ถ้ามี) — ข้อความที่ถูกลบไม่ต้องส่งโพลไปด้วย
     *
     * @return array<string, mixed>|null
     */
    private function presentPoll(ChatMessage $message, ?int $currentUserId): ?array
    {
        if ($message->is_deleted) {
            return null;
        }

        $poll = $message->relationLoaded('poll') ? $message->poll : $message->poll()->first();

        return $poll ? app(ChatPollService::class)->present($poll, $currentUserId) : null;
    }

    /**
     * รอบรับออเดอร์อาหารที่แนบกับข้อความ (ถ้ามี)
     *
     * @return array<string, mixed>|null
     */
    private function presentFoodRound(ChatMessage $message): ?array
    {
        if ($message->is_deleted) {
            return null;
        }

        $round = $message->relationLoaded('foodRound') ? $message->foodRound : $message->foodRound()->first();

        return $round ? app(ChatFoodOrderService::class)->present($round) : null;
    }

    /**
     * จุดพัก (นัดเวลากลับรถ + เช็คชื่อ) ที่แนบกับข้อความ (ถ้ามี)
     *
     * @return array<string, mixed>|null
     */
    private function presentRestStop(ChatMessage $message): ?array
    {
        if ($message->is_deleted) {
            return null;
        }

        $stop = $message->relationLoaded('restStop') ? $message->restStop : $message->restStop()->first();

        return $stop ? app(ChatRestStopService::class)->present($stop) : null;
    }

    /**
     * ของหายที่ประกาศผ่านข้อความ — ส่วนสาธารณะเท่านั้น (ไม่มีชื่อ/เบอร์เจ้าของ)
     *
     * @return array<string, mixed>|null
     */
    private function presentLostItem(ChatMessage $message): ?array
    {
        if ($message->is_deleted) {
            return null;
        }

        $item = $message->relationLoaded('lostItem') ? $message->lostItem : $message->lostItem()->first();

        return $item ? app(LostItemService::class)->present($item) : null;
    }

    /**
     * การเก็บเงินหน้างานที่แนบกับข้อความ (ถ้ามี)
     *
     * @return array<string, mixed>|null
     */
    private function presentCollection(ChatMessage $message): ?array
    {
        if ($message->is_deleted) {
            return null;
        }

        $collection = $message->relationLoaded('collection') ? $message->collection : $message->collection()->first();

        return $collection ? app(ChatCollectionService::class)->present($collection) : null;
    }

    /**
     * การ์ดเครื่องมือหน้างานที่แนบกับข้อความ (ถ้ามี) — ข้อความที่ถูกลบไม่ส่งการ์ด
     * [currentUserId] ของข้อความที่ broadcast เป็น null: การ์ดที่มีส่วน "ของฉัน"
     * (เช็คอาการ จุดลง) จึงไม่มีส่วนนั้นใน broadcast แอปคงค่าเดิมไว้
     *
     * @param  callable(mixed): array<string, mixed>  $present
     * @return array<string, mixed>|null
     */
    private function presentCard(ChatMessage $message, string $relation, callable $present): ?array
    {
        if ($message->is_deleted) {
            return null;
        }

        $card = $message->relationLoaded($relation) ? $message->{$relation} : $message->{$relation}()->first();

        return $card ? $present($card) : null;
    }

    /**
     * ตัวอย่างข้อความที่ถูกตอบกลับ (แสดงในกล่อง quote)
     */
    public function presentReplyExcerpt(?ChatMessage $message): ?array
    {
        if (! $message) {
            return null;
        }

        $author = $message->user?->nickname ?: $message->user?->name;

        return [
            'id' => $message->id,
            'sender_name' => $message->sender_role === 'system' ? 'ระบบ' : ($author ?? 'ผู้ใช้'),
            'sender_role' => $message->sender_role,
            'body' => $message->body ? Str::limit($message->body, 120) : null,
            'has_image' => $message->image_path !== null,
            'has_audio' => $message->audio_path !== null,
            'has_sticker' => $message->sticker_id !== null,
        ];
    }

    /**
     * payload ของข้อความที่ปักหมุด สำหรับห้อง/broadcast (null = ไม่มีหมุด)
     */
    public function pinnedPayload(?ChatMessage $message): ?array
    {
        if (! $message) {
            return null;
        }

        $author = $message->user?->nickname ?: $message->user?->name;
        $pinnedBy = $message->pinnedBy?->nickname ?: $message->pinnedBy?->name;

        return [
            'id' => $message->id,
            // ข้อความเสียงไม่มีตัวหนังสือ — แถบหมุดโชว์ป้ายแทนแถบว่าง
            'body' => $message->body ?? ($message->audio_path ? ChatMessage::audioPreview($message->audio_duration_ms) : null),
            'image_url' => $message->image_url,
            'has_audio' => $message->audio_path !== null,
            'sender_role' => $message->sender_role,
            'sender_name' => $message->sender_role === 'system' ? 'ระบบ' : ($author ?? 'ผู้ใช้'),
            'pinned_by' => $pinnedBy,
            'created_at' => $message->created_at?->toISOString(),
        ];
    }

    private function isAssignedStaff(User $user, TripSchedule $schedule): bool
    {
        return $schedule->staff()->where('users.id', $user->id)->exists();
    }
}
