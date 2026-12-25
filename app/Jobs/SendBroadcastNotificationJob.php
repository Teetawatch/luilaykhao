<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\BroadcastDispatch;
use App\Models\FcmToken;
use App\Models\TripSchedule;
use App\Models\User;
use App\Services\MarketingPushCap;
use App\Support\BroadcastRelevance;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Fans a push broadcast out to its audience. Each recipient gets a
 * SmartNotification (DB row + FCM), so the message also lands in their in-app
 * inbox and badge, not just the push tray.
 *
 * Two callers:
 *  - [\App\Services\BroadcastNotificationService] for automatic marketing blasts
 *    (audience `all`), after it has already claimed the dedupe key.
 *  - the admin broadcast composer, which can also target one trip or one round.
 *
 * Audience rules differ on purpose: a marketing blast to everyone respects the
 * per-user `marketing_push_enabled` opt-out, while a message aimed at a single
 * round is operational ("พรุ่งนี้ฝนตก เตรียมเสื้อกันฝน") and must reach every
 * traveller on it regardless of their marketing preference.
 */
class SendBroadcastNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Users per SendBroadcastNotificationChunkJob — small enough to finish well inside the 60 s timeout. */
    public const CHUNK_SIZE = 50;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $type,
        public string $title,
        public string $body,
        public array $data = [],
        public ?int $dispatchId = null,
        public string $audience = BroadcastDispatch::AUDIENCE_ALL,
        public ?int $audienceId = null,
    ) {}

    public function handle(): void
    {
        $sent = 0;

        // ประกาศอัตโนมัติที่ถูกเลื่อนพ้นช่วงเงียบอาจหมดความหมายไปแล้วตอนเช้า
        // (รอบเต็มไปแล้ว / Flash Sale จบแล้ว) — เช็คอีกครั้งก่อนส่งจริง
        if (! BroadcastRelevance::stillRelevant($this->type, $this->data)) {
            if ($this->dispatchId) {
                BroadcastDispatch::whereKey($this->dispatchId)->update(['recipients_count' => 0]);
                // "เต็มแล้ว" ที่ยังไม่ถึงใครเพราะมีที่ว่างก่อนเวลาส่ง ไม่นับเป็นประกาศของวันนี้
                // (ถูกทิ้งเพราะเหตุอื่นทั้งที่ยังเต็ม = ไม่คืน ไม่งั้นตัวกวาดสร้างใหม่ทุก 15 นาที)
                if ($this->type === 'sold_out'
                    && TripSchedule::find($this->data['schedule_id'] ?? 0)?->available_seats > 0) {
                    BroadcastDispatch::find($this->dispatchId)?->releaseDedupeKey();
                }
            }
            Log::info('SendBroadcastNotificationJob skipped: no longer relevant', [
                'type' => $this->type,
                'dispatch_id' => $this->dispatchId,
            ]);

            return;
        }

        // push การตลาดอัตโนมัติถึงทุกคน = นับเพดานต่อคนต่อวัน (MarketingPushCap)
        $capped = $this->audience === BroadcastDispatch::AUDIENCE_ALL
            && MarketingPushCap::applies($this->type);
        $cap = $capped ? app(MarketingPushCap::class) : null;
        $candidates = 0;

        // Only resolves the audience; the sending happens in small slices — see
        // SendBroadcastNotificationChunkJob for why one job can't do it all.
        $this->audienceQuery()
            ->select('users.id')
            ->chunkById(self::CHUNK_SIZE, function ($users) use (&$sent, &$candidates, $capped, $cap) {
                $ids = $users->pluck('id')->all();
                $candidates += count($ids);
                if ($cap !== null) {
                    $ids = $cap->allowed($ids, type: $this->type);
                }
                if ($ids === []) {
                    return;
                }

                SendBroadcastNotificationChunkJob::dispatch(
                    $ids,
                    $this->type,
                    $this->title,
                    $this->body,
                    $this->data,
                    $this->dispatchId,
                    $capped,
                );
                $sent += count($ids);
            });

        // ทุกคนติดเพดานวันนี้ = ประกาศนี้ยังไม่ถึงใครเลย คืนคีย์กันซ้ำ (ลบแถว) ให้ยิงใหม่ได้
        // ทีหลัง — ไม่งั้นประกาศแบบ "ครั้งเดียวต่อรอบ" (ใกล้เต็ม) จะถูกใช้ไปทั้งที่ไม่มีใครได้
        // (2026-12-20) ผู้รับเป็นศูนย์เพราะไม่มีใครเปิดรับเลยไม่คืน — ยิงใหม่ก็ไม่ต่างกัน
        if ($this->dispatchId && $capped && $sent === 0 && $candidates > 0) {
            BroadcastDispatch::whereKey($this->dispatchId)->delete();
            Log::info('SendBroadcastNotificationJob released: every recipient at the daily cap', [
                'type' => $this->type,
                'dispatch_id' => $this->dispatchId,
                'candidates' => $candidates,
            ]);

            return;
        }

        if ($this->dispatchId) {
            BroadcastDispatch::whereKey($this->dispatchId)->update(['recipients_count' => $sent]);
        }

        Log::info('SendBroadcastNotificationJob fanned out', [
            'type' => $this->type,
            'audience' => $this->audience,
            'audience_id' => $this->audienceId,
            'recipients' => $sent,
        ]);
    }

    /**
     * Resolve the audience to a user query. Everyone targeted must have at
     * least one active FCM token — a user with no device can't be reached.
     */
    private function audienceQuery(): Builder
    {
        $query = User::query()
            ->whereIn('id', FcmToken::where('is_active', true)->select('user_id'));

        return match ($this->audience) {
            BroadcastDispatch::AUDIENCE_SCHEDULE => $query
                ->whereIn('id', $this->travellerIdsForSchedules([$this->audienceId])),
            BroadcastDispatch::AUDIENCE_TRIP => $query
                ->whereIn('id', $this->travellerIdsForSchedules(
                    TripSchedule::where('trip_id', $this->audienceId)->pluck('id')->all()
                )),
            // Marketing blast to the whole base — honours the opt-out.
            default => $query->where('marketing_push_enabled', true),
        };
    }

    /**
     * Everyone holding a live booking on any of the given rounds.
     *
     * @param  array<int, int|null>  $scheduleIds
     * @return array<int, int>
     */
    private function travellerIdsForSchedules(array $scheduleIds): array
    {
        $scheduleIds = array_filter($scheduleIds);
        if (empty($scheduleIds)) {
            return [];
        }

        return Booking::whereIn('schedule_id', $scheduleIds)
            ->whereIn('status', ['pending', 'confirmed', 'completed'])
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->all();
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SendBroadcastNotificationJob failed', [
            'type' => $this->type,
            'error' => $exception->getMessage(),
        ]);
    }
}
