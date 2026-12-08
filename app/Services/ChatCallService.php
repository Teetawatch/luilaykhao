<?php

namespace App\Services;

use App\Events\ChatCallSignal;
use App\Events\ChatPrivateSignal;
use App\Jobs\RingChatCallJob;
use App\Models\ChatCall;
use App\Models\ChatPrivateMessage;
use App\Models\ChatPrivateThread;
use App\Models\FcmToken;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\Agora\RtcToken;
use App\Support\AppLocale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * โทรในแอป (เสียงอย่างเดียว) ระหว่างลูกทริปกับทีมงานของรอบ
 *
 * ลูกทริปไม่ต้องรู้เบอร์ทีมงาน ลูกค้าต่างชาติที่ไม่มีซิมไทยก็โทรได้ เสียงวิ่งผ่าน Agora
 * (จ่ายตามนาที — config/chat_calls.php) เซิร์ฟเวอร์ทำแค่ 3 อย่าง:
 * - ตัดสินว่าใครโทรหาใครได้ แล้วออก token เข้าห้องเสียงของสายนั้น ([credentials])
 * - ปลุกเครื่องปลายทาง: iOS = VoIP push (CallKit) / Android = FCM data (หน้าจอสายเรียกเข้า)
 * - เก็บสถานะสาย + บันทึกลงแชทส่วนตัว ("โทรด้วยเสียง 3:12" / "สายที่ไม่ได้รับ")
 *
 * ใครโทรหาใครได้:
 * - ลูกทริป (คนที่ถามทีมงานแบบส่วนตัวได้) → ทีมงานของรอบ ([ChatPrivateService::team])
 *   เฉพาะช่วงใกล้/ระหว่างทริป ([customerWindowOpen]) — นอกช่วงนั้นพิมพ์แชทได้ตามปกติ
 * - ทีมงาน (สตาฟของรอบ/แอดมิน) → ลูกทริปของรอบ ได้ตลอดที่ห้องแชทยังอยู่
 * ไม่มีลูกค้าโทรหาลูกค้า (เจ้าของเลือกแบบนี้ 2026-12-08)
 */
class ChatCallService
{
    public function __construct(
        private ChatPrivateService $private,
        private FcmService $fcm,
        private ApnsLiveActivityService $apns,
    ) {}

    // ───────────────────────── ตั้งค่า / งบ ─────────────────────────

    public static function configured(): bool
    {
        return (bool) config('chat_calls.enabled')
            && filled(config('chat_calls.agora.app_id'))
            && filled(config('chat_calls.agora.app_certificate'));
    }

    /** นาทีที่ Agora คิดเดือนนี้ (ต่อคน) */
    public function monthMinutes(): int
    {
        $start = now('Asia/Bangkok')->startOfMonth()->utc();

        return (int) ChatCall::where('created_at', '>=', $start)
            ->where('duration_seconds', '>', 0)
            ->get(['duration_seconds'])
            ->sum(fn (ChatCall $call) => $call->billableMinutes());
    }

    public function monthSpendThb(): float
    {
        $usd = $this->monthMinutes() / 1000 * (float) config('chat_calls.usd_per_1000_minutes', 0.99);

        return round($usd * (float) config('chat_calls.usd_thb', 35), 2);
    }

    public function capThb(): float
    {
        return (float) config('chat_calls.monthly_cap_thb', 1000);
    }

    public function percentOfCap(): int
    {
        $cap = $this->capThb();

        return $cap > 0 ? (int) floor($this->monthSpendThb() / $cap * 100) : 100;
    }

    public function budgetReached(): bool
    {
        return $this->monthSpendThb() >= $this->capThb();
    }

    /**
     * สรุปการโทรสำหรับแอดมิน (การ์ดบน /admin/support) — เดือนนี้ + 6 เดือนย้อนหลัง
     * ค่าใช้จ่ายเป็นตัวเลขประมาณจากนาทีที่คิด (นาทีต่อคน ปัดขึ้น) × ราคาใน config
     *
     * @return array<string, mixed>
     */
    public function usageSummary(): array
    {
        $tz = 'Asia/Bangkok';
        $monthStart = now($tz)->startOfMonth();
        $calls = ChatCall::with('schedule.trip:id,title')
            ->where('created_at', '>=', $monthStart->copy()->utc())
            ->get();

        $thb = fn (int $minutes) => round(
            $minutes / 1000 * (float) config('chat_calls.usd_per_1000_minutes', 0.99) * (float) config('chat_calls.usd_thb', 35),
            2,
        );
        $answered = $calls->where('duration_seconds', '>', 0);
        $todayStart = now($tz)->startOfDay()->utc();

        $months = collect(range(5, 0))->map(function (int $back) use ($tz, $thb) {
            $start = now($tz)->startOfMonth()->subMonthsNoOverflow($back);
            $minutes = (int) ChatCall::where('created_at', '>=', $start->copy()->utc())
                ->where('created_at', '<', $start->copy()->addMonthNoOverflow()->utc())
                ->where('duration_seconds', '>', 0)
                ->get(['duration_seconds'])
                ->sum(fn (ChatCall $c) => $c->billableMinutes());

            return ['month' => $start->format('Y-m'), 'minutes' => $minutes, 'thb' => $thb($minutes)];
        })->values()->all();

        $spent = $this->monthSpendThb();

        return [
            'configured' => self::configured(),
            'cap_thb' => $this->capThb(),
            'spent_thb' => $spent,
            'percent' => $this->percentOfCap(),
            'paused' => $this->budgetReached(),
            'alert_percent' => (int) config('chat_calls.alert_percent', 80),
            'today_thb' => $thb((int) $calls->where('created_at', '>=', $todayStart)->sum(fn (ChatCall $c) => $c->billableMinutes())),
            'billable_minutes' => $this->monthMinutes(),
            'talk_minutes' => (int) round($answered->sum('duration_seconds') / 60),
            'calls' => $calls->count(),
            'answered' => $answered->count(),
            // ไม่มีใครรับ + คนโทรวางก่อนมีคนรับ = สายที่ปลายทางพลาด
            'missed' => $calls->whereIn('status', [ChatCall::MISSED, ChatCall::CANCELLED])->count(),
            'declined' => $calls->where('status', ChatCall::DECLINED)->count(),
            'team_calls' => $calls->filter(fn (ChatCall $c) => $c->isTeamRing())->count(),
            'avg_seconds' => $answered->isEmpty() ? 0 : (int) round($answered->avg('duration_seconds')),
            'top_schedules' => $calls->groupBy('schedule_id')
                ->map(function (Collection $group) {
                    $schedule = $group->first()->schedule;

                    return [
                        'schedule_id' => (int) $group->first()->schedule_id,
                        'trip_title' => $schedule?->trip?->title,
                        'departure_date' => $schedule?->departure_date?->toDateString(),
                        'calls' => $group->count(),
                        'minutes' => (int) $group->sum(fn (ChatCall $c) => $c->billableMinutes()),
                        'missed' => $group->whereIn('status', [ChatCall::MISSED, ChatCall::CANCELLED])->count(),
                    ];
                })
                ->sortByDesc(fn (array $row) => [$row['minutes'], $row['calls']])
                ->take(5)
                ->values()
                ->all(),
            'months' => $months,
        ];
    }

    // ───────────────────────── ใครโทรหาใครได้ ─────────────────────────

    /**
     * ข้อมูลปุ่มโทรของเธรดส่วนตัว (ส่งไปกับ chat/private/messages)
     *
     * @return array{available: bool, reason: ?string, message: ?string, callees: array<int, array<string, mixed>>}
     */
    public function availability(User $viewer, TripSchedule $schedule, User $customer): array
    {
        $asStaff = $this->private->canAnswer($viewer, $schedule);
        $people = $asStaff
            ? collect([$customer])
            : $this->private->team($schedule)->reject(fn (User $u) => $u->id === $viewer->id);

        $callees = $people->map(fn (User $u) => [
            ...$this->private->person($u),
            'can_receive' => $this->canReceive($u),
            // โทรในแอปไม่ติด → โทรเบอร์มือถือต่อได้ (คู่นี้เห็นเบอร์กันอยู่แล้ว: ลูกทริป
            // เห็นเบอร์ทีมงานในห้องแชท, ทีมงานเห็นเบอร์ลูกทริปในรายชื่อผู้โดยสาร)
            'phone' => $this->fallbackPhone($u),
        ])->values()->all();

        $reason = match (true) {
            ! self::configured() => 'off',
            $this->budgetReached() => 'budget',
            $callees === [] => 'no_team',
            ! $asStaff && ! $this->customerWindowOpen($schedule) => 'window',
            default => null,
        };

        return [
            'available' => $reason === null,
            'reason' => $reason,
            'message' => $reason ? __($this->reasonMessage($reason)) : null,
            'callees' => $callees,
            // ลูกทริป + ทีมงานรับสายได้ ≥ 2 คน → "โทรหาทีมงาน" ดังทุกคน ใครว่างรับก่อน
            'team_call' => ! $asStaff
                && collect($callees)->where('can_receive', true)->count() >= 2,
        ];
    }

    /**
     * โทรหา [$callee] ได้ไหม — null = ได้, ไม่งั้นคือข้อความบอกเหตุผล (ไทย)
     */
    public function denyReason(User $caller, TripSchedule $schedule, User $callee): ?string
    {
        if (! self::configured()) {
            return $this->reasonMessage('off');
        }
        if ($caller->id === $callee->id) {
            return 'โทรหาตัวเองไม่ได้';
        }

        $callerIsTeam = $this->private->canAnswer($caller, $schedule);
        if ($callerIsTeam) {
            if (! $this->private->canAsk($callee, $schedule)) {
                return 'ไม่พบลูกทริปคนนี้ในรอบนี้';
            }
        } else {
            if (! $this->private->canAsk($caller, $schedule)) {
                return 'คุณไม่มีสิทธิ์เข้าถึงห้องแชทนี้';
            }
            if (! $this->private->team($schedule)->contains('id', $callee->id)) {
                return 'โทรได้เฉพาะทีมงานของรอบนี้';
            }
            if (! $this->customerWindowOpen($schedule)) {
                return $this->reasonMessage('window');
            }
        }

        if ($this->budgetReached()) {
            return $this->reasonMessage('budget');
        }
        if (! $this->canReceive($callee)) {
            return 'ปลายทางยังใช้แอปรุ่นที่รับสายในแอปไม่ได้ — ลองพิมพ์แชทหรือโทรเบอร์ปกติแทน';
        }
        if ($this->openCallOf($caller)) {
            return 'คุณมีสายที่ยังคุยอยู่';
        }
        if ($this->openCallOf($callee)) {
            return 'ปลายทางกำลังคุยสายอื่นอยู่ ลองใหม่อีกสักครู่';
        }

        return null;
    }

    /**
     * "โทรหาทีมงาน" (ดังทุกคน) ได้ไหม — เฉพาะลูกทริป. null = ได้
     */
    public function denyTeamReason(User $caller, TripSchedule $schedule): ?string
    {
        if (! self::configured()) {
            return $this->reasonMessage('off');
        }
        if ($this->private->canAnswer($caller, $schedule) || ! $this->private->canAsk($caller, $schedule)) {
            return 'โทรหาทีมงานทั้งหมดได้เฉพาะลูกทริปของรอบนี้';
        }
        if (! $this->customerWindowOpen($schedule)) {
            return $this->reasonMessage('window');
        }
        if ($this->budgetReached()) {
            return $this->reasonMessage('budget');
        }
        if ($this->openCallOf($caller)) {
            return 'คุณมีสายที่ยังคุยอยู่';
        }
        if ($this->teamRingIds($caller, $schedule) === []) {
            return 'ตอนนี้ยังไม่มีทีมงานที่รับสายในแอปได้ — ลองพิมพ์แชทหรือโทรเบอร์ปกติแทน';
        }

        return null;
    }

    /**
     * ทีมงานที่สาย "โทรหาทีมงาน" จะไปดัง — รับสายในแอปได้ และไม่ได้คุยสายอื่นอยู่
     *
     * @return array<int, int>
     */
    public function teamRingIds(User $caller, TripSchedule $schedule): array
    {
        $team = $this->private->team($schedule)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === $caller->id)
            ->values()
            ->all();

        $busy = ChatCall::where('status', ChatCall::ACTIVE)
            ->where(fn ($q) => $q->whereIn('caller_id', $team)->orWhereIn('callee_id', $team))
            ->get(['caller_id', 'callee_id'])
            ->flatMap(fn (ChatCall $c) => [(int) $c->caller_id, (int) $c->callee_id])
            ->all();

        return array_values(array_diff($this->receivableUserIds($team), $busy));
    }

    /** ลูกทริปโทรหาทีมงานได้ตั้งแต่ N วันก่อนออกเดินทางจนวันกลับ + N วัน (เวลาไทย) */
    public function customerWindowOpen(TripSchedule $schedule): bool
    {
        if (! $schedule->departure_date) {
            return false;
        }

        $today = CarbonImmutable::now('Asia/Bangkok')->toDateString();
        $from = CarbonImmutable::parse($schedule->departure_date->toDateString())
            ->subDays((int) config('chat_calls.customer_window_days_before', 1))->toDateString();
        $last = ($schedule->return_date ?? $schedule->departure_date)->toDateString();
        $until = CarbonImmutable::parse($last)
            ->addDays((int) config('chat_calls.customer_window_days_after', 1))->toDateString();

        return $today >= $from && $today <= $until;
    }

    /** มีเครื่องที่รับสายในแอปได้ไหม (แอปรุ่นใหม่; iOS ต้องมี VoIP token ด้วย) */
    public function canReceive(User $user): bool
    {
        return $this->callTokens($user->id)->isNotEmpty();
    }

    /**
     * ปุ่มโทรในรายชื่อสมาชิกห้องแชทรวม — ทีมงานโทรหาลูกทริปได้ทุกคน, ลูกทริปโทรหาได้
     * เฉพาะทีมงาน (ลูกทริปด้วยกันไม่ได้). คืน null เมื่อระบบโทรปิด (แอปไม่โชว์ปุ่มเลย)
     *
     * @param  array<int, array{id: int, role: string}>  $members
     * @return array{available: bool, reason: ?string, message: ?string, callable: array<int, array{can_receive: bool}>}|null
     */
    public function roomCalling(User $viewer, TripSchedule $schedule, array $members): ?array
    {
        if (! self::configured()) {
            return null;
        }

        $asStaff = $this->private->canAnswer($viewer, $schedule);
        $teamIds = $asStaff ? [] : $this->private->team($schedule)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $ids = collect($members)
            ->filter(fn (array $m) => $m['id'] !== $viewer->id && ($asStaff
                ? $m['role'] === 'customer'
                : in_array($m['id'], $teamIds, true)))
            ->pluck('id')
            ->values()
            ->all();

        $receivable = array_flip($this->receivableUserIds($ids));
        $phones = User::whereIn('id', $ids)->pluck('phone', 'id');
        $reason = match (true) {
            $this->budgetReached() => 'budget',
            ! $asStaff && ! $this->customerWindowOpen($schedule) => 'window',
            default => null,
        };

        return [
            'available' => $reason === null,
            'reason' => $reason,
            'message' => $reason ? __($this->reasonMessage($reason)) : null,
            'callable' => collect($ids)
                ->mapWithKeys(fn (int $id) => [$id => [
                    'can_receive' => isset($receivable[$id]),
                    'phone' => filled($phones[$id] ?? null) ? (string) $phones[$id] : null,
                ]])
                ->all(),
        ];
    }

    /**
     * จากรายชื่อนี้ ใครรับสายในแอปได้บ้าง — ถามทีเดียวทั้งรายชื่อ (หน้ารายชื่อผู้โดยสาร)
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    public function receivableUserIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return FcmToken::whereIn('user_id', $userIds)
            ->where('is_active', true)
            ->where('supports_calls', true)
            ->get(['user_id', 'platform', 'voip_token'])
            ->filter(fn (FcmToken $t) => strtolower((string) $t->platform) !== 'ios' || filled($t->voip_token))
            ->pluck('user_id')
            ->unique()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function openCallOf(User $user): ?ChatCall
    {
        $this->expireStale();

        return ChatCall::whereIn('status', ChatCall::OPEN_STATUSES)
            ->where(fn ($q) => $q->where('caller_id', $user->id)->orWhere('callee_id', $user->id))
            ->latest('id')
            ->first();
    }

    // ───────────────────────── วงจรของสาย ─────────────────────────

    public function start(User $caller, TripSchedule $schedule, User $callee): ChatCall
    {
        $customerId = $this->private->canAnswer($caller, $schedule) ? $callee->id : $caller->id;

        $call = ChatCall::create([
            'uuid' => (string) Str::uuid(),
            'channel' => 'llk-call-'.Str::lower(Str::random(24)),
            'schedule_id' => $schedule->id,
            'customer_id' => $customerId,
            'caller_id' => $caller->id,
            'callee_id' => $callee->id,
            'status' => ChatCall::RINGING,
        ]);

        // ปลุกเครื่องปลายทางหลังตอบคนโทรไปแล้ว — คนโทรเห็นหน้า "กำลังโทร…" ทันที
        RingChatCallJob::dispatchAfterResponse($call->id);

        return $call;
    }

    /** "โทรหาทีมงาน" — สายเดียวดังทุกคนที่รับได้ ใครกดรับก่อนได้คุย ([accept]) */
    public function startTeam(User $caller, TripSchedule $schedule): ChatCall
    {
        $call = ChatCall::create([
            'uuid' => (string) Str::uuid(),
            'channel' => 'llk-call-'.Str::lower(Str::random(24)),
            'schedule_id' => $schedule->id,
            'customer_id' => $caller->id,
            'caller_id' => $caller->id,
            'callee_id' => null,
            'ring_user_ids' => $this->teamRingIds($caller, $schedule),
            'status' => ChatCall::RINGING,
        ]);

        RingChatCallJob::dispatchAfterResponse($call->id);

        return $call;
    }

    /** ส่งสายเรียกเข้าไปทุกเครื่องของปลายทางที่รับสายได้ */
    public function ring(ChatCall $call): void
    {
        $call->loadMissing(['caller', 'schedule.trip']);
        if ($call->status !== ChatCall::RINGING) {
            return;
        }

        $caller = $call->caller;
        $tripTitle = (string) ($call->schedule?->trip?->title ?? '');
        $payload = [
            'type' => 'call_incoming',
            'call_id' => $call->uuid,
            'schedule_id' => (string) $call->schedule_id,
            'customer_id' => (string) $call->customer_id,
            'caller_id' => (string) $caller->id,
            'caller_name' => (string) ($caller->nickname ?: $caller->name),
            'caller_avatar' => (string) ($caller->avatar_url ?? ''),
            'trip_title' => $tripTitle,
            'ring_seconds' => (string) config('chat_calls.ring_seconds', 45),
            // สายโทรหาทีมงาน — ดังหลายเครื่อง คนอื่นอาจรับไปก่อน
            'team' => $call->isTeamRing() ? '1' : '0',
        ];

        foreach ($this->callTokensOf($call->stillRingingIds()) as $token) {
            try {
                if ($token->voip_token) {
                    $this->apns->voip($token->voip_token, $payload, function () use ($token) {
                        $token->forceFill(['voip_token' => null])->save();
                    });
                } else {
                    $this->fcm->sendDataToTokens([$token->token], $payload, ttlSeconds: (int) config('chat_calls.ring_seconds', 45));
                }
            } catch (\Throwable $e) {
                Log::warning('ChatCallService: ส่งสายเรียกเข้าไม่สำเร็จ', ['call' => $call->id, 'error' => $e->getMessage()]);
            }
        }
    }

    public function accept(User $user, ChatCall $call): ChatCall
    {
        $call = DB::transaction(function () use ($user, $call) {
            $call = ChatCall::lockForUpdate()->findOrFail($call->id);
            if (! in_array($user->id, $call->stillRingingIds(), true)) {
                throw new \RuntimeException('รับสายนี้ไม่ได้');
            }
            if ($call->isTeamRing() && $call->status === ChatCall::ACTIVE) {
                throw new \RuntimeException('ทีมงานคนอื่นรับสายนี้ไปแล้ว');
            }
            if ($call->status !== ChatCall::RINGING || $this->ringExpired($call)) {
                throw new \RuntimeException('สายนี้วางไปแล้ว');
            }

            $call->forceFill([
                'status' => ChatCall::ACTIVE,
                'callee_id' => $user->id,
                'answered_at' => now(),
                'last_seen_at' => now(),
            ])->save();

            return $call;
        });

        $this->signal($call);

        // สายโทรหาทีมงาน — เครื่องของคนอื่นที่ยังดังอยู่ต้องหยุด (แอปปิดอยู่ Reverb ไม่ถึง)
        $others = array_values(array_diff($call->stillRingingIds(), [$user->id]));
        if ($others !== []) {
            $this->pushStop($call, $others, 'answered_elsewhere');
        }

        return $call;
    }

    /**
     * วางสาย — ความหมายขึ้นกับสถานะ: ยังดังอยู่ + คนโทรวาง = ยกเลิก (ปลายทางได้
     * "สายที่ไม่ได้รับ"), ยังดังอยู่ + ปลายทางกด = ปฏิเสธ, คุยอยู่ = จบสาย
     */
    public function hangup(User $user, ChatCall $call): ChatCall
    {
        [$call, $closed] = DB::transaction(function () use ($user, $call) {
            $call = ChatCall::lockForUpdate()->findOrFail($call->id);
            if (! $call->involves($user) || ! $call->isOpen()) {
                return [$call, false];
            }

            $isCaller = (int) $call->caller_id === $user->id;
            if ($call->status === ChatCall::RINGING) {
                if ($isCaller) {
                    return [$this->close($call, ChatCall::CANCELLED, 'caller_cancelled'), true];
                }
                // สายโทรหาทีมงาน: คนหนึ่งปฏิเสธ ที่เหลือยังดังต่อ — ปฏิเสธครบทุกคนถึงจบ
                $call->forceFill([
                    'declined_user_ids' => array_values(array_unique([
                        ...array_map('intval', $call->declined_user_ids ?? []),
                        $user->id,
                    ])),
                ])->save();
                if ($call->stillRingingIds() !== []) {
                    return [$call, false];
                }

                return [$this->close($call, ChatCall::DECLINED, 'callee_declined'), true];
            }

            // คุยอยู่ — วางได้เฉพาะสองคนในสาย (ทีมงานคนอื่นที่เคยดังไม่เกี่ยวแล้ว)
            if (! $isCaller && (int) $call->callee_id !== $user->id) {
                return [$call, false];
            }

            return [$this->close($call, ChatCall::ENDED, $isCaller ? 'caller_hangup' : 'callee_hangup'), true];
        });

        if ($closed) {
            $this->afterClose($call);
        }

        return $call;
    }

    /** แอปยังคุยอยู่ — คืนสถานะล่าสุด (สายถูกวางจากอีกฝั่งแล้ว แอปจะรู้จากตรงนี้ด้วย) */
    public function heartbeat(User $user, ChatCall $call): ChatCall
    {
        // บันทึกก่อนค่อยกวาดสายค้าง — heartbeat ที่มาช้า (เน็ตกระตุก) แปลว่าแอปยังอยู่
        // ไม่ใช่เหตุให้ตัดสายที่ยังคุยกันได้ทิ้ง
        $call->refresh();
        if ($call->status === ChatCall::ACTIVE
            && in_array($user->id, [(int) $call->caller_id, (int) $call->callee_id], true)) {
            $call->forceFill(['last_seen_at' => now()])->save();
        }

        $this->expireStale();

        return $call->refresh();
    }

    /**
     * ปิดสายที่ค้าง — ดังเกินเวลาแล้วไม่มีใครรับ, แอปเงียบ (heartbeat หาย), หรือคุยเกินเวลาสูงสุด
     * เรียกจาก scheduler ทุกนาที และก่อนตอบคำถามเรื่องสาย (ไม่ต้องรอ scheduler)
     */
    public function expireStale(): int
    {
        $ring = (int) config('chat_calls.ring_seconds', 45);
        $grace = (int) config('chat_calls.heartbeat_grace_seconds', 90);
        $max = (int) config('chat_calls.max_minutes', 60);

        $stale = ChatCall::where(function ($q) use ($ring, $grace, $max) {
            $q->where(fn ($r) => $r->where('status', ChatCall::RINGING)->where('created_at', '<', now()->subSeconds($ring + 5)))
                ->orWhere(fn ($a) => $a->where('status', ChatCall::ACTIVE)->where(fn ($s) => $s
                    ->where('last_seen_at', '<', now()->subSeconds($grace))
                    ->orWhere('answered_at', '<', now()->subMinutes($max))));
        })->pluck('id');

        $closed = 0;
        foreach ($stale as $id) {
            $call = DB::transaction(function () use ($id, $grace, $max) {
                $call = ChatCall::lockForUpdate()->find($id);
                if (! $call || ! $call->isOpen()) {
                    return null;
                }

                if ($call->status === ChatCall::RINGING) {
                    return $this->close($call, ChatCall::MISSED, 'no_answer');
                }

                // จบ ณ ครั้งสุดท้ายที่แอปยังรายงานตัว — ไม่คิดนาทีที่สายตายไปแล้ว
                $endAt = $call->answered_at->copy()->addMinutes($max);
                if ($call->last_seen_at && $call->last_seen_at->lt($endAt)) {
                    $endAt = $call->last_seen_at;
                }

                return $this->close($call, ChatCall::ENDED, $endAt->lt(now()->subSeconds($grace)) ? 'lost' : 'max_duration', $endAt);
            });

            if ($call) {
                $this->afterClose($call);
                $closed++;
            }
        }

        return $closed;
    }

    // ───────────────────────── ส่งออก ─────────────────────────

    /** @return array<string, mixed> */
    public function present(ChatCall $call, User $viewer): array
    {
        $call->loadMissing(['caller', 'callee']);
        $isCaller = (int) $call->caller_id === $viewer->id;
        $peer = $isCaller ? $call->callee : $call->caller;
        $team = $call->isTeamRing();

        // ทีมงานอีกคนรับไปแล้ว — เครื่องของคนนี้เลิกดัง (ไม่ใช่สายที่ไม่ได้รับ)
        $answeredElsewhere = $team && ! $isCaller && $call->callee_id
            && (int) $call->callee_id !== $viewer->id;

        // เบอร์สำรอง: คนโทรของสายทีมงานที่ยังไม่มีใครรับ → เบอร์ทีมงานคนแรกที่ดัง
        $fallbackPeer = $peer;
        if (! $fallbackPeer && $isCaller && $team) {
            $fallbackPeer = User::find($call->ringIds()[0] ?? 0);
        }

        return [
            'id' => $call->uuid,
            'status' => $call->status,
            'end_reason' => $answeredElsewhere ? 'answered_elsewhere' : $call->end_reason,
            'direction' => $isCaller ? 'outgoing' : 'incoming',
            'team' => $team,
            'answered_elsewhere' => $answeredElsewhere,
            'schedule_id' => (int) $call->schedule_id,
            'customer_id' => (int) $call->customer_id,
            'peer' => $peer
                ? $this->private->person($peer)
                : ['id' => null, 'name' => __('ทีมงานของรอบ'), 'nickname' => __('ทีมงานของรอบ'), 'avatar_url' => null],
            // โทรในแอปไม่ติด → โทรเบอร์มือถือต่อได้ทันที (คู่นี้เห็นเบอร์กันอยู่แล้ว)
            'fallback_phone' => $fallbackPeer ? $this->fallbackPhone($fallbackPeer) : null,
            'ring_seconds' => (int) config('chat_calls.ring_seconds', 45),
            'max_minutes' => (int) config('chat_calls.max_minutes', 60),
            'created_at' => $call->created_at?->toISOString(),
            'answered_at' => $call->answered_at?->toISOString(),
            'ended_at' => $call->ended_at?->toISOString(),
            'duration_seconds' => (int) $call->duration_seconds,
        ];
    }

    /**
     * token เข้าห้องเสียงของสายนี้ — ออกให้เฉพาะคนในสาย ตอนสายยังไม่จบ
     *
     * @return array{app_id: string, channel: string, token: string, uid: int}
     */
    public function credentials(ChatCall $call, User $user): array
    {
        $expire = ((int) config('chat_calls.max_minutes', 60) + 5) * 60;

        return [
            'app_id' => (string) config('chat_calls.agora.app_id'),
            'channel' => $call->channel,
            'token' => RtcToken::build(
                (string) config('chat_calls.agora.app_id'),
                (string) config('chat_calls.agora.app_certificate'),
                $call->channel,
                $user->id,
                $expire,
            ),
            'uid' => $user->id,
        ];
    }

    // ───────────────────────── ภายใน ─────────────────────────

    private function ringExpired(ChatCall $call): bool
    {
        return $call->created_at->lt(now()->subSeconds((int) config('chat_calls.ring_seconds', 45) + 5));
    }

    private function close(ChatCall $call, string $status, string $reason, $endedAt = null): ChatCall
    {
        // ตัดเศษวินาทีทั้งสองฝั่ง — answered_at ในฐานข้อมูลเก็บแค่วินาที ถ้าฝั่งจบมีเศษ
        // ความยาวจะปัดเกินมา 1 วินาทีแบบสุ่ม
        $endedAt = ($endedAt ?? now())->copy()->startOfSecond();
        $duration = $status === ChatCall::ENDED && $call->answered_at
            ? max(0, (int) $call->answered_at->copy()->startOfSecond()->diffInSeconds($endedAt, false))
            : 0;

        $call->forceFill([
            'status' => $status,
            'end_reason' => $reason,
            'ended_at' => $endedAt,
            'duration_seconds' => $duration,
        ])->save();

        return $call;
    }

    /** หลังสายจบ: แจ้งทั้งสองฝั่ง หยุดเสียงเรียกเข้าที่ยังดังอยู่ บันทึกในแชท แจ้งสายที่ไม่ได้รับ */
    private function afterClose(ChatCall $call): void
    {
        $this->signal($call);

        // เครื่องปลายทางที่ยังดังอยู่ (Reverb ไม่ถึงตอนแอปปิด) — สั่งหยุดผ่าน push
        $this->pushStop($call, array_values(array_unique(array_filter([
            ...$call->ringIds(),
            (int) $call->callee_id,
        ]))), $call->status);

        try {
            $this->logToThread($call);
        } catch (\Throwable $e) {
            Log::warning('ChatCallService: บันทึกสายลงแชทไม่สำเร็จ', ['call' => $call->id, 'error' => $e->getMessage()]);
        }

        if (in_array($call->status, [ChatCall::MISSED, ChatCall::CANCELLED], true)) {
            $this->notifyMissed($call);
        }
    }

    private function signal(ChatCall $call): void
    {
        $call->loadMissing(['caller', 'callee']);

        try {
            $ringers = User::whereIn('id', array_diff($call->ringIds(), [(int) $call->callee_id]))->get();
            foreach ([$call->caller, $call->callee, ...$ringers] as $viewer) {
                if ($viewer) {
                    broadcast(new ChatCallSignal([$viewer->id], ['call' => $this->present($call, $viewer)]));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ChatCallService: broadcast ไม่สำเร็จ', ['call' => $call->id, 'error' => $e->getMessage()]);
        }
    }

    /** บันทึกสายเป็นข้อความหนึ่งในแชทส่วนตัวของลูกทริปคนนั้น */
    private function logToThread(ChatCall $call): void
    {
        $call->loadMissing(['caller', 'schedule']);
        $schedule = $call->schedule;
        if (! $schedule) {
            return;
        }

        $fromCustomer = (int) $call->caller_id === (int) $call->customer_id;

        [$thread, $message] = DB::transaction(function () use ($call, $schedule, $fromCustomer) {
            $thread = ChatPrivateThread::firstOrCreate(
                ['schedule_id' => $call->schedule_id, 'user_id' => $call->customer_id],
            );

            $message = ChatPrivateMessage::create([
                'thread_id' => $thread->id,
                'user_id' => $call->caller_id,
                'sender_role' => $fromCustomer
                    ? ChatPrivateMessage::ROLE_CUSTOMER
                    : app(ChatService::class)->senderRole($call->caller, $schedule),
                'call_id' => $call->id,
            ]);

            // คนโทรเห็นแล้วเสมอ; สายที่คุยกันแล้วอีกฝั่งก็รู้แล้ว — เหลือ "ยังไม่อ่าน"
            // เฉพาะสายที่ปลายทางพลาดไป
            $answered = $call->status === ChatCall::ENDED;
            $thread->forceFill(array_filter([
                'last_message_at' => $message->created_at,
                $fromCustomer ? 'customer_read_id' : 'staff_read_id' => $message->id,
                ($fromCustomer ? 'staff_read_id' : 'customer_read_id') => $answered ? $message->id : null,
            ], fn ($value) => $value !== null))->save();

            return [$thread, $message];
        });

        $message->setRelation('thread', $thread);
        $message->setRelation('call', $call);
        $message->load('user:id,name,nickname,avatar');

        broadcast(new ChatPrivateSignal(
            (int) $schedule->id,
            (int) $call->customer_id,
            ChatPrivateSignal::MESSAGE,
            ['message' => $this->private->present($message), 'thread' => $this->private->threadState($thread)],
        ));
    }

    private function notifyMissed(ChatCall $call): void
    {
        $call->loadMissing(['caller', 'schedule.trip']);
        $team = $call->isTeamRing();

        foreach (User::whereIn('id', $call->stillRingingIds())->get() as $callee) {
            [$title, $body] = AppLocale::withUser($callee, function () use ($call, $team) {
                $name = $call->caller?->nickname ?: ($call->caller?->name ?: __('ทีมงาน'));
                $trip = $call->schedule?->trip?->tr('title') ?? __('ทริปของคุณ');

                return [__('📞 สายที่ไม่ได้รับ'), $team
                    ? __(':name โทรหาทีมงาน · :trip', ['name' => $name, 'trip' => $trip])
                    : __(':name โทรหาคุณ · :trip', ['name' => $name, 'trip' => $trip])];
            });

            try {
                SmartNotification::send($callee->id, 'call_missed', $title, $body, [
                    'type' => 'call_missed',
                    'route' => 'chat_private',
                    'schedule_id' => (string) $call->schedule_id,
                    'user_id' => (string) $call->customer_id,
                    'call_id' => $call->uuid,
                ]);
            } catch (\Throwable $e) {
                Log::warning('ChatCallService: แจ้งสายที่ไม่ได้รับไม่สำเร็จ', ['call' => $call->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /** สั่งเครื่อง Android ที่ยังดังอยู่ให้หยุด (iOS: Reverb ตอนแอปเปิด / หมดเวลาดังเอง) */
    private function pushStop(ChatCall $call, array $userIds, string $status): void
    {
        try {
            $tokens = $this->callTokensOf($userIds)->pluck('token')->all();
            if ($tokens !== []) {
                $this->fcm->sendDataToTokens($tokens, [
                    'type' => 'call_update',
                    'call_id' => $call->uuid,
                    'status' => $status,
                ], ttlSeconds: 60);
            }
        } catch (\Throwable $e) {
            Log::warning('ChatCallService: แจ้งหยุดสายไม่สำเร็จ', ['call' => $call->id, 'error' => $e->getMessage()]);
        }
    }

    /** เบอร์มือถือสำรองเมื่อโทรในแอปไม่ติด */
    private function fallbackPhone(User $user): ?string
    {
        // รายชื่อทีมงาน (ChatPrivateService::team) โหลดมาไม่กี่คอลัมน์ — ไม่มี phone ติดมา
        $phone = array_key_exists('phone', $user->getAttributes())
            ? $user->phone
            : User::whereKey($user->id)->value('phone');
        $phone = trim((string) $phone);

        return $phone === '' ? null : $phone;
    }

    /** @return Collection<int, FcmToken> */
    private function callTokensOf(array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return FcmToken::whereIn('user_id', $userIds)
            ->where('is_active', true)
            ->where('supports_calls', true)
            ->get()
            ->filter(fn (FcmToken $t) => strtolower((string) $t->platform) !== 'ios' || filled($t->voip_token))
            ->values();
    }

    /** @return Collection<int, FcmToken> */
    private function callTokens(int $userId)
    {
        return FcmToken::where('user_id', $userId)
            ->where('is_active', true)
            ->where('supports_calls', true)
            ->get()
            ->filter(fn (FcmToken $t) => strtolower((string) $t->platform) !== 'ios' || filled($t->voip_token))
            ->values();
    }

    private function reasonMessage(string $reason): string
    {
        // ส่งเป็นไทย — ApiResponse::error() / ตัวเรียก แปลด้วย __() ตามภาษาของคำขอ
        return match ($reason) {
            'off' => 'ยังไม่ได้เปิดใช้การโทรในแอป',
            'budget' => 'การโทรในแอปพักชั่วคราว — พิมพ์แชทหรือโทรเบอร์ปกติแทนได้',
            'no_team' => 'รอบนี้ยังไม่มีทีมงานประจำ',
            'window' => 'โทรหาทีมงานได้ตั้งแต่ 1 วันก่อนเดินทางจนจบทริป ตอนนี้พิมพ์แชทได้เลย',
            default => 'โทรไม่ได้ตอนนี้',
        };
    }
}
