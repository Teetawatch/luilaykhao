<?php

namespace App\Services;

use App\Jobs\SendFlightUpdateJob;
use App\Models\FlightUpdate;
use App\Models\TripSchedule;
use App\Models\User;
use App\Support\Airports;
use App\Support\AppLocale;
use App\Support\FlightPlan;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ศูนย์เที่ยวบินของรอบ — สตาฟ/แอดมินแจ้งดีเลย์ เปลี่ยนเกต เปลี่ยนเคาน์เตอร์ครั้งเดียว
 * แล้วทุกหน้าจอ (ใบจอง หน้าทริป การ์ดหน้าจอล็อก) ใช้ค่าเดียวกัน
 *
 * เขียนเฉพาะ `flight_status` ไม่แตะแผนบินใน `flights` (ดู FlightPlan) ทุกครั้งที่แจ้ง
 * เก็บประวัติใน flight_updates ว่าใครเปลี่ยนอะไร
 */
class FlightStatusService
{
    /** ช่องที่แจ้งสดได้ นอกจากเวลา */
    private const TEXT_FIELDS = ['gate', 'terminal', 'checkin_counter', 'belt'];

    /**
     * @param  array<string, mixed>  $data  state|gate|terminal|checkin_counter|belt|message|depart_at|arrive_at
     *
     * @throws \Exception
     */
    public function update(TripSchedule $schedule, string $legId, array $data, ?User $actor, bool $notify = true): FlightUpdate
    {
        return DB::transaction(function () use ($schedule, $legId, $data, $actor, $notify) {
            $locked = TripSchedule::lockForUpdate()->findOrFail($schedule->id);

            if (! $locked->isFlight()) {
                throw new \Exception('รอบนี้ไม่ใช่รอบที่เดินทางด้วยเครื่องบิน');
            }

            $leg = collect($locked->flights ?? [])->first(fn ($row) => is_array($row) && ($row['id'] ?? null) === $legId);
            if (! $leg) {
                throw new \Exception('ไม่พบเที่ยวบินนี้ในรอบ อาจเพิ่งถูกแก้ไข กรุณาโหลดหน้าใหม่');
            }

            $statuses = $locked->flight_status ?? [];
            $before = $statuses[$legId] ?? [];
            $after = $this->merge($leg, $before, $data);
            $changes = $this->changes($leg, $before, $after);
            $message = $after['message'] ?? null;

            if ($changes === [] && ($message === null || $message === ($before['message'] ?? null))) {
                throw new \Exception('ข้อมูลเหมือนเดิม ยังไม่มีอะไรให้แจ้ง');
            }

            $statuses[$legId] = [...$after, 'updated_at' => now()->toIso8601String(), 'updated_by' => $actor?->id];

            // ขาที่ถูกลบออกจากแผนแล้วไม่ต้องเก็บสถานะไว้
            $known = collect($locked->flights)->pluck('id')->filter()->all();
            $locked->flight_status = array_intersect_key($statuses, array_flip($known));
            $locked->save();
            $schedule->setRawAttributes($locked->getAttributes(), true);

            $update = FlightUpdate::create([
                'schedule_id' => $locked->id,
                'leg_id' => $legId,
                'flight_label' => FlightPlan::label($leg),
                'changes' => $changes,
                'message' => $message,
                'notified' => $notify,
                'created_by' => $actor?->id,
            ]);

            SendFlightUpdateJob::dispatch($update->id)->afterCommit();

            return $update;
        });
    }

    /**
     * @param  array<string, mixed>  $leg
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function merge(array $leg, array $before, array $data): array
    {
        $after = array_diff_key($before, ['updated_at' => 1, 'updated_by' => 1]);

        foreach (self::TEXT_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $after[$field] = trim((string) $data[$field]) ?: null;
            }
        }

        foreach (['depart_at', 'arrive_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = self::wallClock($data[$field]);
                // กลับมาตรงกับแผน = ไม่มีเวลาใหม่ ไม่ต้องเก็บ
                $after[$field] = $value === self::wallClock($leg[$field] ?? null) ? null : $value;
            }
        }

        // ข้อความเป็นของการแจ้งครั้งนั้น ไม่ค้างไปครั้งถัดไป
        $after['message'] = trim((string) ($data['message'] ?? '')) ?: null;

        $state = $data['state'] ?? $before['state'] ?? 'on_time';
        $late = $this->delayMinutes($leg, $after) ?? 0;
        $after['state'] = match (true) {
            $state === 'on_time' && $late > 0 => 'delayed',
            $state === 'delayed' && $late <= 0 && ! array_key_exists('state', $data) => 'on_time',
            default => $state,
        };

        return $after;
    }

    /**
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function changes(array $leg, array $before, array $after): array
    {
        $changes = [];

        foreach (['state', ...self::TEXT_FIELDS, 'depart_at', 'arrive_at'] as $field) {
            $fallback = match ($field) {
                'state' => 'on_time',
                'terminal', 'checkin_counter' => $leg[$field] ?? null,
                'depart_at', 'arrive_at' => self::wallClock($leg[$field] ?? null),
                default => null,
            };
            $from = $before[$field] ?? $fallback;
            $to = $after[$field] ?? $fallback;

            if ($from !== $to) {
                $changes[$field] = ['from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }

    /** ช้ากว่าแผนกี่นาที — เทียบเวลาสนามบินเดียวกัน จึงลบกันตรง ๆ ได้ */
    private function delayMinutes(array $leg, array $status): ?int
    {
        $planned = self::wallClock($leg['depart_at'] ?? null);
        $actual = $status['depart_at'] ?? null;

        return $planned && $actual ? (int) round(Carbon::parse($planned)->diffInMinutes(Carbon::parse($actual), false)) : null;
    }

    /**
     * ข้อความ push ของการแจ้งครั้งนี้ ในภาษาปัจจุบันของแอป (ผู้เรียกตั้งภาษาให้ผู้รับ)
     *
     * @return array{title: string, body: string}
     */
    public function pushText(TripSchedule $schedule, FlightUpdate $update): array
    {
        $legs = $schedule->flightLegs();
        $leg = collect([...$legs['outbound'], ...$legs['return']])->firstWhere('id', $update->leg_id) ?? [];
        $label = $leg['flight_no'] ?? $update->flight_label ?? '';
        $changes = $update->changes ?? [];
        $state = $leg['status']['state'] ?? 'on_time';

        $title = match (true) {
            isset($changes['state']) && $state === 'cancelled' => __('เที่ยวบิน :flight ถูกยกเลิก', ['flight' => $label]),
            isset($changes['depart_at']) => __('เที่ยวบิน :flight เปลี่ยนเวลาออก', ['flight' => $label]),
            isset($changes['gate']) && filled($changes['gate']['to']) => __('เที่ยวบิน :flight ประตู :gate', ['flight' => $label, 'gate' => $changes['gate']['to']]),
            isset($changes['state']) && $state === 'boarding' => __('เที่ยวบิน :flight เรียกขึ้นเครื่องแล้ว', ['flight' => $label]),
            isset($changes['belt']) && filled($changes['belt']['to']) => __('รับกระเป๋าที่สายพาน :belt', ['belt' => $changes['belt']['to']]),
            default => __('อัปเดตเที่ยวบิน :flight', ['flight' => $label]),
        };

        $parts = [];
        if (isset($changes['depart_at'])) {
            $parts[] = __('ออก :time (เดิม :old) :zone', [
                'time' => self::timeText($changes['depart_at']['to'], $changes['depart_at']['from']),
                'old' => self::timeText($changes['depart_at']['from']),
                'zone' => $leg['depart_time_label'] ?? Airports::timeLabel(null, null),
            ]);
        }
        if (isset($changes['arrive_at']) && filled($changes['arrive_at']['to'])) {
            $parts[] = __('ถึง :time :zone', [
                'time' => self::timeText($changes['arrive_at']['to']),
                'zone' => $leg['arrive_time_label'] ?? Airports::timeLabel(null, null),
            ]);
        }
        foreach ([
            'terminal' => 'อาคาร :value',
            'checkin_counter' => 'เคาน์เตอร์เช็คอิน :value',
            'gate' => 'ประตู :value',
            'belt' => 'สายพานกระเป๋า :value',
        ] as $field => $text) {
            if (filled($changes[$field]['to'] ?? null)) {
                $parts[] = __($text, ['value' => $changes[$field]['to']]);
            }
        }
        if (isset($changes['state']) && ! isset($changes['depart_at'])) {
            array_unshift($parts, FlightPlan::stateLabel($state));
        }

        $lines = array_filter([
            implode(' · ', array_unique($parts)),
            $update->message,
        ]);

        return ['title' => $title, 'body' => implode("\n", $lines) ?: __('เปิดแอปเพื่อดูรายละเอียดเที่ยวบิน')];
    }

    /** "09:40" หรือ "09:40 (2 ม.ค.)" เมื่อข้ามไปคนละวันกับเวลาเดิม */
    private static function timeText(?string $value, ?string $comparedTo = null): string
    {
        if (! $value) {
            return '-';
        }

        $time = Carbon::parse($value);
        $text = $time->format('H:i');

        return $comparedTo && ! $time->isSameDay(Carbon::parse($comparedTo))
            ? $text.' ('.AppLocale::shortDate($time).')'
            : $text;
    }

    /**
     * ประวัติการแจ้ง ใหม่สุดก่อน
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function history(TripSchedule $schedule, int $limit = 20): Collection
    {
        return FlightUpdate::with('creator:id,name,nickname')
            ->where('schedule_id', $schedule->id)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (FlightUpdate $update) => [
                'id' => $update->id,
                'leg_id' => $update->leg_id,
                'flight_label' => $update->flight_label,
                'changes' => $update->changes,
                'summary' => self::summary($update->changes ?? []),
                'message' => $update->message,
                'notified' => $update->notified,
                'recipients' => $update->recipients,
                'created_by' => $update->creator?->nickname ?: $update->creator?->name,
                'created_at' => $update->created_at?->toIso8601String(),
            ]);
    }

    /** สิ่งที่เปลี่ยนในการแจ้งครั้งหนึ่ง สำหรับหน้าทีมงาน (ไทยอย่างเดียว) */
    private static function summary(array $changes): string
    {
        $labels = [
            'state' => 'สถานะ', 'depart_at' => 'ออก', 'arrive_at' => 'ถึง', 'gate' => 'ประตู',
            'terminal' => 'อาคาร', 'checkin_counter' => 'เคาน์เตอร์', 'belt' => 'สายพาน',
        ];

        return collect($labels)
            ->filter(fn (string $label, string $field) => isset($changes[$field]))
            ->map(function (string $label, string $field) use ($changes) {
                ['from' => $from, 'to' => $to] = $changes[$field];

                return $label.' '.match ($field) {
                    'state' => FlightPlan::STATES[$to] ?? $to,
                    'depart_at', 'arrive_at' => self::timeText($to, $from).' (เดิม '.self::timeText($from).')',
                    default => $to ?? 'ยกเลิก '.$from,
                };
            })
            ->implode(' · ');
    }

    /**
     * ข้อมูลหน้าจอแจ้งไฟลต์ (แอดมินและแอปสตาฟใช้ร่วมกัน)
     *
     * @return array<string, mixed>
     */
    public function panel(TripSchedule $schedule): array
    {
        return [
            'schedule_id' => $schedule->id,
            'is_flight' => $schedule->isFlight(),
            'legs' => $schedule->flightLegs(),
            'states' => collect(FlightPlan::STATES)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values(),
            'updates' => $this->history($schedule),
        ];
    }

    private static function wallClock(mixed $value): ?string
    {
        return filled($value) ? Carbon::parse((string) $value)->format('Y-m-d H:i:s') : null;
    }
}
