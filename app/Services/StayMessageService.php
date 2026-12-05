<?php

namespace App\Services;

use App\Models\SmartNotification;
use App\Models\Stay;
use App\Models\StayBooking;
use App\Models\StayMessage;
use App\Models\StayThread;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * แชทลูกค้า ↔ ที่พัก — ห้องเดียวต่อ (ลูกค้า, ที่พัก) ถามได้ทั้งก่อนและหลังจอง
 *
 * เจ้าของที่พักไม่ต้องมีบัญชี: ตอบจากหน้าลิงก์ลับ /host/{token} แท็บข้อความ
 * ทีมงานเห็นทุกห้องที่ /admin/stay-bookings และตอบแทนได้ (ชื่อ "ทีมงานลุยเลเขา")
 * เพราะชุมชนบางแห่งไม่ได้เปิดลิงก์ทุกวัน — ลูกค้าส่งข้อความแล้วทีมงานได้แจ้งเตือนเสมอ
 *
 * แจ้งเตือนรวบเป็นชุด: ข้อความรัว ๆ ในห้องเดียวกันเด้งครั้งเดียวต่อช่วง NOTIFY_GAP_MINUTES
 */
class StayMessageService
{
    public const MAX_LENGTH = 1000;

    public const NOTIFY_GAP_MINUTES = 5;

    public function threadFor(User $user, Stay $stay): StayThread
    {
        return StayThread::firstOrCreate(['stay_id' => $stay->id, 'user_id' => $user->id]);
    }

    /**
     * @param  string  $role  customer | host | staff
     *
     * @throws \Exception
     */
    public function post(StayThread $thread, string $role, string $body, ?User $sender = null, ?StayBooking $booking = null): StayMessage
    {
        $body = trim($body);
        if ($body === '') {
            throw new \Exception('กรุณาพิมพ์ข้อความ');
        }
        $body = mb_substr($body, 0, self::MAX_LENGTH);

        $message = DB::transaction(function () use ($thread, $role, $body, $sender, $booking) {
            $message = StayMessage::create([
                'stay_thread_id' => $thread->id,
                'sender_role' => $role,
                'sender_user_id' => $sender?->id,
                'body' => $body,
            ]);

            $updates = [
                'last_message_at' => $message->created_at,
                'last_message_preview' => mb_substr(preg_replace('/\s+/u', ' ', $body), 0, 200),
                'last_sender_role' => $role,
            ];
            if ($booking) {
                $updates['stay_booking_id'] = $booking->id;
            }
            // คนส่งอ่านถึงข้อความตัวเองแล้วเสมอ (ทีมงานตอบ = นับว่าเจ้าของเห็นด้วย ไม่ต้องตอบซ้ำ)
            if ($role === StayMessage::ROLE_CUSTOMER) {
                $updates['customer_last_read_id'] = $message->id;
            } else {
                $updates['host_last_read_id'] = max((int) $thread->host_last_read_id, $message->id);
            }

            $thread->update($updates);

            return $message;
        });

        $thread->loadMissing(['stay', 'user']);
        $this->notify($thread, $message);

        return $message;
    }

    /** @return Collection<int, StayMessage> */
    public function messages(StayThread $thread, ?int $afterId = null, int $limit = 200): Collection
    {
        return StayMessage::where('stay_thread_id', $thread->id)
            ->when($afterId, fn ($q, $id) => $q->where('id', '>', $id))
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
    }

    /** @param  string  $side  customer | host */
    public function markRead(StayThread $thread, string $side): void
    {
        $lastId = (int) StayMessage::where('stay_thread_id', $thread->id)->max('id');
        $column = $side === 'customer' ? 'customer_last_read_id' : 'host_last_read_id';

        if ($lastId > (int) $thread->{$column}) {
            $thread->update([$column => $lastId]);
        }
    }

    /** @param  string  $side  customer | host */
    public function unread(StayThread $thread, string $side): int
    {
        return $side === 'customer'
            ? StayMessage::where('stay_thread_id', $thread->id)
                ->where('sender_role', '!=', StayMessage::ROLE_CUSTOMER)
                ->where('id', '>', (int) $thread->customer_last_read_id)
                ->count()
            : StayMessage::where('stay_thread_id', $thread->id)
                ->where('sender_role', StayMessage::ROLE_CUSTOMER)
                ->where('id', '>', (int) $thread->host_last_read_id)
                ->count();
    }

    /** ข้อความยังไม่อ่านของลูกค้าคนนี้ รวมทุกที่พัก — ป้ายแจ้งเตือนหน้า "ที่พักของฉัน" */
    public function unreadTotalForCustomer(User $user): int
    {
        return (int) StayMessage::query()
            ->join('stay_threads', 'stay_threads.id', '=', 'stay_messages.stay_thread_id')
            ->where('stay_threads.user_id', $user->id)
            ->where('stay_messages.sender_role', '!=', StayMessage::ROLE_CUSTOMER)
            ->whereColumn('stay_messages.id', '>', 'stay_threads.customer_last_read_id')
            ->count();
    }

    /**
     * @param  string  $viewer  customer | host | staff
     */
    public static function presentMessage(StayMessage $m, StayThread $thread, string $viewer): array
    {
        $stay = $thread->stay;

        return [
            'id' => $m->id,
            'role' => $m->sender_role,
            'body' => $m->body,
            'mine' => $m->sender_role === $viewer,
            'sender_label' => match ($m->sender_role) {
                StayMessage::ROLE_CUSTOMER => $viewer === 'customer' ? __('คุณ') : self::customerName($thread),
                StayMessage::ROLE_HOST => $stay ? ($viewer === 'customer' ? $stay->tr('name') : ($stay->host_name ?: $stay->name)) : __('ที่พัก'),
                default => __('ทีมงานลุยเลเขา'),
            },
            'created_at' => $m->created_at?->toISOString(),
        ];
    }

    /**
     * ห้องในรายการ (เจ้าของ/ทีมงาน) — ลูกค้าเห็นแค่ชื่อเล่นหรือชื่อต้น ไม่เห็นอีเมล
     *
     * @param  string  $viewer  host | staff
     */
    public static function presentThread(StayThread $thread, string $viewer, int $unread = 0): array
    {
        $booking = $thread->relationLoaded('booking') ? $thread->booking : null;

        return [
            'id' => $thread->id,
            'customer_name' => self::customerName($thread),
            'customer_phone' => $viewer === 'staff' ? $thread->user?->phone : null,
            'stay' => $viewer === 'staff' && $thread->stay ? [
                'id' => $thread->stay->id,
                'name' => $thread->stay->name,
                'slug' => $thread->stay->slug,
                'host_linked' => $thread->stay->host_user_id !== null,
            ] : null,
            'booking' => $booking ? [
                'ref' => $booking->ref,
                'status' => $booking->status,
                'status_label' => $booking->statusLabel(),
                'check_in' => $booking->check_in?->toDateString(),
                'check_out' => $booking->check_out?->toDateString(),
                'guests' => (int) $booking->guests,
                'room_name' => $booking->room_name,
            ] : null,
            'last_message_at' => $thread->last_message_at?->toISOString(),
            'last_message_preview' => $thread->last_message_preview,
            'last_sender_role' => $thread->last_sender_role,
            'awaiting_reply' => $thread->last_sender_role === StayMessage::ROLE_CUSTOMER,
            'unread' => $unread,
        ];
    }

    private static function customerName(StayThread $thread): string
    {
        $user = $thread->user;
        $name = trim((string) ($user?->nickname ?: $user?->name ?: ''));
        if ($name === '') {
            return __('ผู้เข้าพัก');
        }

        // ชื่อต้นพอ — นามสกุลไม่จำเป็นกับการตอบคำถาม
        return (string) strtok($name, ' ');
    }

    private function notify(StayThread $thread, StayMessage $message): void
    {
        $stay = $thread->stay;
        if (! $stay) {
            return;
        }

        try {
            if ($message->sender_role === StayMessage::ROLE_CUSTOMER) {
                $preview = self::customerName($thread).': '.mb_substr($message->body, 0, 120);

                if ($stay->host_user_id && $this->claim($thread, 'host')) {
                    SmartNotification::send($stay->host_user_id, 'stay_host_message', 'มีข้อความจากแขก 💬', $preview, array_filter([
                        'stay_id' => $stay->id,
                        'route' => 'stay_host',
                        'web_url' => $stay->hostUrl() ? $stay->hostUrl().'?tab=messages' : null,
                    ]));
                }

                if ($this->claim($thread, 'team')) {
                    $this->adminIds()->each(fn ($id) => SmartNotification::send($id, 'stay_message_team', 'ข้อความถึงที่พัก '.$stay->name, $preview, [
                        'stay_thread_id' => $thread->id,
                        'route' => 'admin.stay_bookings',
                    ]));
                }

                return;
            }

            if ($this->claim($thread, 'customer')) {
                $title = $message->sender_role === StayMessage::ROLE_STAFF
                    ? 'ทีมงานตอบเรื่องที่พัก '.$stay->name
                    : $stay->name.' ตอบข้อความของคุณ';

                SmartNotification::send($thread->user_id, 'stay_message', $title, mb_substr($message->body, 0, 140), [
                    'stay_slug' => $stay->slug,
                    'route' => 'stay_chat',
                    'web_url' => url('/stays/'.$stay->slug.'/chat'),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('StayMessageService notify failed — '.$e->getMessage());
        }
    }

    /** ข้อความแรกของช่วงเวลาเท่านั้นที่เด้ง — ที่เหลือเห็นเมื่อเปิดห้อง */
    private function claim(StayThread $thread, string $target): bool
    {
        return Cache::add('stay-thread:'.$thread->id.':notify:'.$target, 1, now()->addMinutes(self::NOTIFY_GAP_MINUTES));
    }

    private function adminIds(): Collection
    {
        // whereHas แทน User::role() — ไม่โยน exception ถ้า role ไหนยังไม่ถูกสร้าง
        return User::whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'operator']))->pluck('id');
    }
}
