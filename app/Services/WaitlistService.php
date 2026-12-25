<?php

namespace App\Services;

use App\Jobs\ProcessWaitlistJob;
use App\Models\Booking;
use App\Models\ForceMajeureSeatHold;
use App\Models\LoyaltyAccount;
use App\Models\SmartNotification;
use App\Models\TripSchedule;
use App\Models\WaitlistEntry;
use App\Support\LoyaltyTier;
use App\Support\SiteSettings;
use App\Support\ThaiDate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class WaitlistService
{
    /**
     * ได้สิทธิ์แล้วมีเวลาจองกี่นาที
     *
     * เคยเป็น const 15 นาทีตายตัว ตอนนี้แอดมินปรับได้ที่ /admin/settings —
     * อ่านค่าทุกครั้งที่แจกสิทธิ์ ไม่ cache ไว้ในตัวแปร เพราะรอบที่แจกไปแล้ว
     * ต้องยึดเวลาที่ตกลงไว้ตอนแจก (เก็บใน expires_at) ไม่ใช่ค่าใหม่ที่เพิ่งแก้
     */
    public static function offerTtlMinutes(): int
    {
        return max(1, SiteSettings::int('waitlist_offer_ttl_minutes'));
    }

    public function join(int $userId, int $scheduleId, int $seatCount = 1): WaitlistEntry
    {
        return DB::transaction(function () use ($userId, $scheduleId, $seatCount) {
            $schedule = TripSchedule::with('trip')->lockForUpdate()->findOrFail($scheduleId);

            if ($schedule->status === 'cancelled') {
                throw new \Exception('รอบเดินทางนี้ถูกยกเลิกแล้ว');
            }

            if ($schedule->bookingClosed()) {
                throw new \Exception(TripSchedule::bookingClosedMessage());
            }

            if ($schedule->hasDeparted()) {
                throw new \Exception('รอบเดินทางนี้ผ่านมาแล้ว');
            }

            $schedule->syncBookedSeats();

            // ที่นั่งที่ "ว่าง" แต่ถูกกันไว้ให้คนที่ได้รับสิทธิ์ไปแล้ว ยังจองไม่ได้จริง
            // จึงต้องยอมให้คนใหม่ต่อคิวได้ ไม่งั้นจะตันทั้งสองทาง (จองก็ไม่ได้ ต่อคิวก็ไม่ได้)
            $bookable = $schedule->available_seats - $this->heldSeats($scheduleId);

            if ($bookable >= $seatCount) {
                throw new \Exception('รอบนี้ยังมีที่นั่งว่าง สามารถจองได้ทันทีครับ');
            }

            $hasActiveBooking = Booking::where('user_id', $userId)
                ->where('schedule_id', $scheduleId)
                ->whereIn('status', ['pending', 'confirmed'])
                ->exists();

            if ($hasActiveBooking) {
                throw new \Exception('คุณมีการจองที่ใช้งานอยู่ในรอบเดินทางนี้แล้ว');
            }

            $hasActiveEntry = WaitlistEntry::where('user_id', $userId)
                ->where('schedule_id', $scheduleId)
                ->whereIn('status', ['waiting', 'offered'])
                ->exists();

            if ($hasActiveEntry) {
                throw new \Exception('คุณอยู่ในคิวรอของรอบเดินทางนี้แล้ว');
            }

            $entry = WaitlistEntry::create([
                'user_id' => $userId,
                'schedule_id' => $scheduleId,
                'seat_count' => $seatCount,
                // ล็อกลำดับไว้ตอนเข้าคิว — คนที่ต่อคิวไปแล้วจะไม่ถูกแซงเพราะ
                // อีกคนเพิ่งขึ้นระดับทีหลัง
                'priority' => LoyaltyTier::rank(LoyaltyAccount::tierForUser($userId)),
                'status' => 'waiting',
            ]);

            return $entry->load('schedule.trip');
        });
    }

    public function leave(int $userId, int $scheduleId): bool
    {
        $entry = WaitlistEntry::where('user_id', $userId)
            ->where('schedule_id', $scheduleId)
            ->whereIn('status', ['waiting', 'offered'])
            ->first();

        if (! $entry) {
            return false;
        }

        $wasOffered = $entry->status === 'offered';

        $entry->update(['status' => 'cancelled']);

        // สละสิทธิ์ที่ได้รับมา = ที่นั่งที่กันไว้ถูกปล่อยทันที ต้องส่งต่อให้คนถัดไป
        // เดี๋ยวนั้น ไม่ใช่รอจนกว่าจะมีคนยกเลิกการจองครั้งถัดไป
        if ($wasOffered) {
            ProcessWaitlistJob::dispatch($scheduleId);
        }

        return true;
    }

    /**
     * ที่นั่งที่ถูกกันไว้ให้คนในคิวที่ได้รับสิทธิ์แล้วและยังไม่หมดเวลา
     * — คนอื่นจองที่นั่งเหล่านี้ไม่ได้จนกว่าสิทธิ์จะหมดอายุหรือถูกสละ
     */
    public function heldSeats(int $scheduleId, ?int $exceptUserId = null): int
    {
        $offered = (int) WaitlistEntry::where('schedule_id', $scheduleId)
            ->where('status', 'offered')
            ->where('expires_at', '>', now())
            ->when($exceptUserId, fn ($q) => $q->where('user_id', '!=', $exceptUserId))
            ->sum('seat_count');

        // ที่นั่งที่กันไว้ให้คนที่รอบเดิมถูกเลื่อนเพราะเหตุสุดวิสัย (ForceMajeureSeatHold)
        $forceMajeure = (int) ForceMajeureSeatHold::active()
            ->where('schedule_id', $scheduleId)
            ->when($exceptUserId, fn ($q) => $q->where(fn ($inner) => $inner
                ->whereNull('user_id')
                ->orWhere('user_id', '!=', $exceptUserId)))
            ->sum('seat_count');

        return $offered + $forceMajeure;
    }

    public function markBooked(int $userId, int $scheduleId): void
    {
        WaitlistEntry::where('user_id', $userId)
            ->where('schedule_id', $scheduleId)
            ->whereIn('status', ['waiting', 'offered'])
            ->update(['status' => 'booked']);
    }

    /**
     * ตรวจสอบที่นั่งว่างและแจ้งเตือนคนถัดไปในคิว
     * Returns: จำนวน users ที่ถูก notify
     */
    public function processSchedule(int $scheduleId): int
    {
        // แจกสิทธิ์ในทรานแซกชัน (ล็อกแถวรอบไว้กันแจกซ้ำ) แล้วค่อยยิงแจ้งเตือน
        // หลัง commit — FCM เป็น HTTP call ต่อคน ถ้าทำคาไว้ในล็อก คนอื่นจะจอง
        // รอบนี้ไม่ได้เลยตลอดเวลาที่ยิง push
        $ttlMinutes = self::offerTtlMinutes();

        $offered = DB::transaction(function () use ($scheduleId, $ttlMinutes) {
            $schedule = TripSchedule::lockForUpdate()->find($scheduleId);
            // รอบที่ยกเลิกแล้วไม่มีที่ให้แจก — ใบที่ถูกเลื่อนเพราะเหตุสุดวิสัยย้ายออก
            // ทีละใบจะทำให้ตัวเลขที่นั่ง "ว่าง" ขึ้น แต่ไม่มีใครจองรอบนี้ได้จริง
            if (! $schedule || $schedule->status === 'cancelled') {
                return [];
            }

            // ปิดรับจองอยู่ — แจกสิทธิ์ไปก็จองไม่ได้ คิวรอต่อจนกว่าจะเปิดอีกครั้ง
            // (TripScheduleObserver เรียกซ้ำให้ตอนเปิด)
            if ($schedule->bookingClosed()) {
                return [];
            }

            // รถออกไปแล้ว — ใบที่ยกเลิกวันเดินทางคืนที่นั่งให้ก็จริง แต่ไม่มีใครจองได้อีก
            if ($schedule->hasDeparted()) {
                return [];
            }

            $schedule->syncBookedSeats();

            $available = $schedule->available_seats;
            if ($available <= 0) {
                return [];
            }

            // หักที่นั่งที่ "offer" ไปแล้วแต่ยังไม่หมดเวลา (soft-hold)
            $remaining = max(0, $available - $this->heldSeats($scheduleId));
            if ($remaining <= 0) {
                return [];
            }

            $waitingEntries = WaitlistEntry::where('schedule_id', $scheduleId)
                ->where('status', 'waiting')
                ->orderByDesc('priority')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            $offered = [];

            foreach ($waitingEntries as $entry) {
                if ($remaining <= 0) {
                    break;
                }

                if ($entry->seat_count > $remaining) {
                    continue;
                }

                $expiresAt = now()->addMinutes($ttlMinutes);

                $entry->update([
                    'status' => 'offered',
                    'offered_at' => now(),
                    'expires_at' => $expiresAt,
                ]);

                $offered[] = ['user_id' => $entry->user_id, 'expires_at' => $expiresAt];
                $remaining -= $entry->seat_count;
            }

            return $offered;
        });

        $tripLabel = $offered ? $this->tripLabel(TripSchedule::with('trip')->find($scheduleId)) : '';

        foreach ($offered as $offer) {
            SmartNotification::send(
                $offer['user_id'],
                'waitlist_offered',
                'มีที่นั่งว่างสำหรับคุณแล้ว',
                "{$tripLabel} มีที่นั่งว่างตามที่คุณรอคิวไว้ กรุณายืนยันการจองภายใน {$ttlMinutes} นาที หากเลยเวลา สิทธิ์จะส่งต่อให้ผู้ที่รอคิวลำดับถัดไปครับ",
                [
                    'schedule_id' => (string) $scheduleId,
                    'expires_at' => $offer['expires_at']->toISOString(),
                    'route' => 'waitlist',
                ],
            );
        }

        return count($offered);
    }

    /**
     * หมดเวลา offers ที่ค้างอยู่ และ re-process คิวของแต่ละรอบ
     */
    public function expireStaleOffers(): array
    {
        $expiredEntries = WaitlistEntry::with('schedule.trip')
            ->where('status', 'offered')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($expiredEntries as $entry) {
            $entry->update(['status' => 'expired']);

            SmartNotification::send(
                $entry->user_id,
                'waitlist_expired',
                'สิทธิ์จองที่นั่งหมดเวลาแล้ว',
                'สิทธิ์จองที่นั่ง'.$this->tripLabel($entry->schedule).' หมดเวลาแล้ว ระบบได้ส่งต่อให้ผู้ที่รอคิวลำดับถัดไป หากยังสนใจ สามารถลงชื่อรอคิวใหม่ได้ในแอปครับ',
                [
                    'schedule_id' => (string) $entry->schedule_id,
                    'route' => 'waitlist',
                ],
            );
        }

        $scheduleIds = $expiredEntries->pluck('schedule_id')->unique()->values();

        foreach ($scheduleIds as $scheduleId) {
            ProcessWaitlistJob::dispatch($scheduleId);
        }

        return [
            'expired_count' => $expiredEntries->count(),
            'schedules_reprocessed' => $scheduleIds->count(),
        ];
    }

    public function myEntries(int $userId): Collection
    {
        return WaitlistEntry::where('user_id', $userId)
            ->whereIn('status', ['waiting', 'offered'])
            ->with(['schedule.trip'])
            ->orderBy('created_at')
            ->get();
    }

    public function entryForSchedule(int $userId, int $scheduleId): ?WaitlistEntry
    {
        return WaitlistEntry::where('user_id', $userId)
            ->where('schedule_id', $scheduleId)
            ->whereIn('status', ['waiting', 'offered'])
            ->first();
    }

    public function positionInQueue(WaitlistEntry $entry): int
    {
        if ($entry->status !== 'waiting') {
            return 0;
        }

        // นับคนที่อยู่หน้าเรา: ระดับสูงกว่า หรือระดับเท่ากันแต่ต่อคิวก่อน
        // ถ้าต่อคิววินาทีเดียวกันเป๊ะ ใช้ id ตัดสิน ไม่งั้นทั้งคู่จะได้ลำดับที่ 1
        return WaitlistEntry::where('schedule_id', $entry->schedule_id)
            ->where('status', 'waiting')
            ->where(function ($q) use ($entry) {
                $q->where('priority', '>', $entry->priority)
                    ->orWhere(function ($same) use ($entry) {
                        $same->where('priority', $entry->priority)
                            ->where(function ($earlier) use ($entry) {
                                $earlier->where('created_at', '<', $entry->created_at)
                                    ->orWhere(function ($tie) use ($entry) {
                                        $tie->where('created_at', $entry->created_at)
                                            ->where('id', '<', $entry->id);
                                    });
                            });
                    });
            })
            ->count() + 1;
    }

    /**
     * ชื่อทริป + วันเดินทางสำหรับข้อความแจ้งเตือน — คนที่รอคิวไว้หลายทริปต้องรู้ว่าข้อความนี้หมายถึงทริปไหน
     */
    private function tripLabel(?TripSchedule $schedule): string
    {
        $title = $schedule?->trip?->title;
        if (! $title) {
            return 'ทริปที่คุณรอคิวไว้';
        }

        return "ทริป \"{$title}\" รอบวันที่ ".ThaiDate::short($schedule->departure_date);
    }

    public function scheduleWaitlistCount(int $scheduleId): int
    {
        return WaitlistEntry::where('schedule_id', $scheduleId)
            ->whereIn('status', ['waiting', 'offered'])
            ->count();
    }
}
