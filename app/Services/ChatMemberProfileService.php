<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingMember;
use App\Models\BookingPassenger;
use App\Models\ChatMemberIntro;
use App\Models\Trip;
use App\Models\TripMedal;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\Countries;
use App\Support\LoyaltyTier;
use App\Support\MediaDisk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * โปรไฟล์เพื่อนร่วมทริป — หน้าที่เปิดจากรูปคนในห้องแชท (รายชื่อสมาชิก / บับเบิล)
 *
 * คนดูต้องอยู่ในห้องแชทของรอบนั้น และเจ้าของโปรไฟล์ต้องเป็นสมาชิกห้องเดียวกัน
 * — คนนอกห้องถามไม่ได้ เดาไอดีไล่ดูประวัติใครก็ไม่ได้ ข้อมูลที่ให้เป็นของที่
 * "เพื่อนร่วมทริปควรรู้": ระดับ สถิติการเดิน ป่าที่เคยไป (ปีเท่านั้น ไม่บอกวัน)
 * ตราสะสม เหรียญพิชิต และทริปที่เคยไปด้วยกัน — ไม่มีเบอร์ อีเมล หรือรายละเอียดการจอง
 *
 * บล็อกกันอยู่ (ฝั่งไหนก็ได้) = เห็นแค่ชื่อกับรูปเหมือนในรายชื่อ ไม่มีประวัติ
 */
class ChatMemberProfileService
{
    /** ป่า/ทริปที่เคยเดินที่โชว์ (ไม่ซ้ำทริป ล่าสุดก่อน) */
    private const MAX_PLACES = 12;

    /** ตราสะสมที่ปลดแล้วที่โชว์ */
    private const MAX_BADGES = 8;

    /** เหรียญพิชิตที่โชว์บนชั้น */
    private const MAX_MEDALS = 6;

    public function __construct(
        private ChatService $chat,
        private PassportService $passport,
        private MedalService $medals,
        private ModerationService $moderation,
        private TripContactService $contacts,
        private StaffTrustService $staffTrust,
    ) {}

    /**
     * null = คนนี้ไม่ได้อยู่ในห้องนี้ (ตอบแบบเดียวกับไม่มีผู้ใช้ เพื่อไม่ให้ไล่เดาได้)
     *
     * @return array<string, mixed>|null
     */
    public function forViewer(User $viewer, TripSchedule $schedule, int $userId): ?array
    {
        $member = $this->chat->members($schedule)
            ->first(fn (array $m) => (int) $m['user']->id === $userId);

        if (! $member) {
            return null;
        }

        // รายชื่อห้องโหลดผู้ใช้มาแค่บางคอลัมน์ — หน้านี้ต้องใช้รูปปกกับปีที่สมัครด้วย
        $user = User::with('loyaltyAccount:id,user_id,tier')->findOrFail($userId);
        $role = (string) $member['role'];
        $isMe = (int) $viewer->id === $userId;
        $blocked = ! $isMe && $this->moderation->hasBlockBetween($viewer, $userId);
        $tier = $user->tierBadge();

        $profile = [
            'id' => $user->id,
            'name' => $user->nickname ?: $user->name,
            'avatar_url' => $user->avatar_url,
            'role' => $role,
            'is_me' => $isMe,
            'is_blocked' => $blocked,
            ...$tier,
            'tier_level' => LoyaltyTier::level($tier['tier']),
            'tier_levels' => LoyaltyTier::count(),
            // ปีที่สมัคร — "สมาชิกตั้งแต่ 2024" (ไม่บอกวันที่)
            'member_since' => $user->created_at?->year,
            // ห้องนี้ปิดประวัติไว้เพราะบล็อกกันอยู่ — แอปโชว์แค่หัวโปรไฟล์
            'limited' => $blocked,
            // ทีมงานของรอบดูลูกทริป: เบอร์ จุดรับ สถานะขึ้นรถ — ลูกทริปด้วยกันไม่ได้ (null)
            'team' => ! $isMe && $role === 'customer' && $this->chat->canModerate($viewer, $schedule)
                ? $this->teamView($schedule, $user)
                : null,
        ];

        if ($blocked) {
            return $profile;
        }

        $passport = $this->passport->forUser($user->id);
        $trips = $this->passport->completedTripsFor($user->id);
        $earned = collect($passport['badges'])->where('earned', true)->values();

        // ทีมงาน: ระดับสมาชิกไม่ใช่ตัวบอกประสบการณ์ — นับรอบที่ทำงานจบแล้ว + คะแนนรีวิว
        $staff = null;
        if ($role === 'staff') {
            $status = $this->staffTrust->status($user);
            $staff = [
                'completed_jobs' => $status['completed_jobs'],
                'rating_avg' => $status['rating_count'] > 0 ? $status['rating_avg'] : null,
                'rating_count' => $status['rating_count'],
            ];
        }

        return [
            ...$profile,
            // รูปปกที่เจ้าตัวตั้งเอง — null = แอปใช้รูปทริปล่าสุดใน places แทน
            'cover_url' => $user->coverPhotoUrl(),
            'intro' => $this->intro($schedule, $user->id),
            'stats' => [
                'trips_count' => $passport['stats']['trips_count'],
                'total_distance_km' => $passport['stats']['total_distance_km'],
                'total_elevation_gain_m' => $passport['stats']['total_elevation_gain_m'],
                'total_days' => $passport['stats']['total_days'],
                'regions_count' => $passport['stats']['regions_count'],
                'countries_count' => $passport['stats']['countries_count'],
                'countries' => $passport['stats']['countries'],
                'inthanon_multiple' => $passport['highlights']['inthanon_multiple'],
            ],
            'hardest_difficulty' => $this->hardest($trips),
            'places' => $this->places($trips),
            'places_total' => $trips->pluck('trip.id')->unique()->count(),
            'badges' => $earned->take(self::MAX_BADGES)->map(fn (array $b) => [
                'key' => $b['key'],
                'title' => $b['title'],
                'description' => $b['description'],
                'emoji' => $b['emoji'],
                'earned' => true,
                'earned_at' => $b['earned_at'],
                'progress' => $b['progress'],
            ])->all(),
            'badges_earned_count' => $earned->count(),
            'badges_total' => count($passport['badges']),
            'medals' => $this->medals->shelfFor($user->id, self::MAX_MEDALS),
            'medals_total' => TripMedal::where('user_id', $user->id)->count(),
            'together' => $isMe ? [] : $this->together($viewer, $trips, $schedule),
            'staff' => $staff,
            'contact' => $isMe ? null : $this->contact($viewer, $schedule, $userId),
        ];
    }

    /** @return array<string, mixed>|null */
    private function intro(TripSchedule $schedule, int $userId): ?array
    {
        $intro = ChatMemberIntro::where('schedule_id', $schedule->id)->where('user_id', $userId)->first();
        if (! $intro) {
            return null;
        }

        return [
            'hometown' => $intro->hometown,
            'experience' => $intro->experience,
            'note' => $intro->note,
        ];
    }

    /**
     * ป่า/ทริปที่เคยเดินจบ — ไม่ซ้ำทริป บอกจำนวนครั้งกับปีล่าสุด (ไม่บอกวันเดินทาง)
     *
     * @param  Collection<int, array{schedule_id: int, trip: Trip, departure: Carbon, month: int}>  $trips
     * @return array<int, array<string, mixed>>
     */
    private function places(Collection $trips): array
    {
        return $trips
            ->groupBy(fn (array $t) => $t['trip']->id)
            ->map(function (Collection $group) {
                $latest = $group->sortByDesc(fn (array $t) => $t['departure']->timestamp)->first();
                $trip = $latest['trip'];

                return [
                    'trip_id' => $trip->id,
                    'title' => $trip->tr('title'),
                    'slug' => $trip->slug,
                    'location' => $trip->tr('location'),
                    'region' => $trip->region,
                    'difficulty' => $trip->difficulty,
                    'distance_km' => $trip->distance_km !== null ? (float) $trip->distance_km : null,
                    'elevation_gain_m' => $trip->elevation_gain_m,
                    'country_flag' => $trip->isInternational() ? Countries::flag($trip->country_code) : null,
                    'image' => $trip->cardImageUrl()
                        ?? MediaDisk::url($trip->thumbnail_image ?: $trip->cover_image),
                    'times' => $group->count(),
                    'last_year' => (int) $latest['departure']->year,
                    '_sort' => $latest['departure']->timestamp,
                ];
            })
            ->sortByDesc('_sort')
            ->take(self::MAX_PLACES)
            ->map(fn (array $p) => collect($p)->except('_sort')->all())
            ->values()
            ->all();
    }

    /** ความยากสูงสุดที่เคยเดินจบ — easy < medium < hard < extreme */
    private function hardest(Collection $trips): ?string
    {
        $rank = ['easy' => 1, 'medium' => 2, 'moderate' => 2, 'hard' => 3, 'difficult' => 3, 'extreme' => 4];

        return $trips
            ->map(fn (array $t) => strtolower((string) $t['trip']->difficulty))
            ->filter(fn (string $d) => isset($rank[$d]))
            ->sortByDesc(fn (string $d) => $rank[$d])
            ->first();
    }

    /**
     * ทริปที่จบแล้วที่ทั้งคนดูและเจ้าของโปรไฟล์ไปรอบเดียวกัน (ไม่นับรอบที่คุยอยู่)
     *
     * @return array<int, array<string, mixed>>
     */
    private function together(User $viewer, Collection $theirTrips, TripSchedule $current): array
    {
        $mine = $this->passport->completedTripsFor($viewer->id)->pluck('schedule_id')->flip();

        return $theirTrips
            ->filter(fn (array $t) => $t['schedule_id'] !== (int) $current->id && $mine->has($t['schedule_id']))
            ->sortByDesc(fn (array $t) => $t['departure']->timestamp)
            ->map(fn (array $t) => [
                'title' => $t['trip']->tr('title'),
                'year' => (int) $t['departure']->year,
            ])
            ->values()
            ->all();
    }

    /**
     * ข้อมูลสำหรับทีมงาน — ข้อมูลชุดเดียวกับใบรายชื่อจุดรับที่สตาฟมีอยู่แล้ว ไม่ได้เปิดอะไรใหม่
     *
     * ที่นั่งของคนนี้ใช้กติกาเดียวกับการ์ดวันเดินทาง (TripActivityViewer::seatsOf): สมาชิก =
     * ที่นั่งที่ตัวเองถือ, เจ้าของใบ = ที่นั่งที่สมาชิกคนอื่นไม่ได้ถือ (อาจรวมเพื่อนที่ไม่มีแอป)
     * เบอร์: สมาชิกใช้เบอร์ที่กรอกให้ที่นั่งตอนจองก่อน (เบอร์ที่ใช้ในทริปนี้) — เจ้าของใบที่จอง
     * ให้หลายคนแยกไม่ออกว่าที่นั่งไหนเป็นของตัวเอง จึงใช้เบอร์บัญชีก่อน
     *
     * @return array<string, mixed>
     */
    private function teamView(TripSchedule $schedule, User $user): array
    {
        $memberBookingIds = BookingMember::where('user_id', $user->id)
            ->where('status', BookingMember::STATUS_ACTIVE)
            ->pluck('booking_id');

        $bookings = Booking::where('schedule_id', $schedule->id)
            ->whereIn('status', TripSchedule::ACTIVE_BOOKING_STATUSES)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhereIn('id', $memberBookingIds))
            ->with(['passengers.pickupPoint', 'members', 'pickupPoint'])
            ->orderBy('id')
            ->get();

        $accountPhone = $this->digits($user->phone);
        $seats = collect();
        $self = null;
        $isOwner = false;

        foreach ($bookings as $booking) {
            $owner = (int) $booking->user_id === (int) $user->id;
            $isOwner = $isOwner || $owner;
            $mine = TripActivityViewer::seatsOf($booking, $user->id, fallback: false);

            foreach ($mine as $passenger) {
                $seats->push([$booking, $passenger]);
            }

            if ($self === null) {
                $self = $owner
                    // เจ้าของใบ: ที่นั่งที่เบอร์ตรงกับบัญชี ไม่งั้นถ้ามีที่นั่งเดียวก็คือที่นั่งนั้น
                    ? ($mine->first(fn (BookingPassenger $p) => $accountPhone !== '' && $this->digits($p->phone) === $accountPhone)
                        ?? ($mine->count() === 1 ? $mine->first() : null))
                    : $mine->first();
            }
        }

        $seatPhone = filled($self?->phone) ? (string) $self->phone : null;
        $account = filled($user->phone) ? (string) $user->phone : null;

        return [
            'phone' => $isOwner ? ($account ?? $seatPhone) : ($seatPhone ?? $account),
            'emergency_contact' => $self?->emergency_contact ?: null,
            'emergency_phone' => $self?->emergency_phone ?: null,
            'booking_refs' => $bookings->pluck('booking_ref')->values()->all(),
            'seats' => $seats->map(function (array $pair) use ($self) {
                /** @var Booking $booking */
                /** @var BookingPassenger $passenger */
                [$booking, $passenger] = $pair;
                $point = $passenger->pickupPoint ?? $booking->pickupPoint;

                return [
                    'id' => $passenger->id,
                    'name' => $passenger->displayName(),
                    'is_self' => $self !== null && $passenger->id === $self->id,
                    'pickup_label' => $point?->pickup_location
                        ?: ($passenger->custom_pickup_label ?? null)
                        ?: ($booking->pickupPin()['label'] ?? null),
                    'pickup_time' => $point?->pickup_time ?: null,
                    'status' => match (true) {
                        $passenger->isCheckedIn() => 'checked_in',
                        $passenger->isNotGoing() => 'not_going',
                        default => 'waiting',
                    },
                ];
            })->values()->all(),
        ];
    }

    private function digits(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }

    /** @return array<string, mixed>|null */
    private function contact(User $viewer, TripSchedule $schedule, int $userId): ?array
    {
        // แลกคอนแทคได้เฉพาะคนที่ไปทริปนี้จริง (ลูกทริป/ทีมงาน) — แอดมินที่แค่เปิดห้องดูไม่มีปุ่ม
        if (! $this->contacts->isParticipant($viewer, $schedule)
            || ! $this->contacts->participantIds($schedule)->contains($userId)) {
            return null;
        }

        return [
            'window_open' => $this->contacts->windowOpen($schedule),
            'status' => $this->contacts->statusBetween($viewer, $schedule, $userId),
        ];
    }
}
