<?php

namespace App\Services\Buddy;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * มิเตอร์ + เพดานรายเดือนของน้องนำทาง (config/travel_buddy.php)
 *
 * แบบเดียวกับ ChatTranslationMeter: ก่อนเรียกโมเดลต้องผ่าน [allow] และเรียกแล้ว
 * [record] จาก usage ที่ Anthropic ตอบมาจริง ยอดเป็นบาทจึงตามบิลจริง
 * นับตามวัน/เดือนไทย ไม่เก็บว่าใครถามอะไร
 */
class TravelBuddyMeter
{
    public const TIMEZONE = 'Asia/Bangkok';

    private const TABLE = 'travel_buddy_usage';

    /** แคชยอดเดือนสั้น ๆ — allow() ถูกเรียกทุกคำถาม ไม่ต้อง SUM ทุกครั้ง */
    private const SPEND_CACHE_SECONDS = 60;

    /** เรียกโมเดลได้ไหม — ครบเพดานเดือนแล้วไม่ได้ (นับเป็น blocked) */
    public function allow(): bool
    {
        if ($this->percentOfCap() < 100) {
            return true;
        }

        $this->bump($this->model(), ['blocked' => 1]);

        if (Cache::add('travel_buddy_cap_logged:'.$this->today()->toDateString(), true, now()->addDay())) {
            Log::warning('Travel buddy monthly budget reached', [
                'spent_thb' => $this->monthSpendThb(),
                'cap_thb' => $this->capThb(),
            ]);
        }

        return false;
    }

    public function paused(): bool
    {
        return $this->percentOfCap() >= 100;
    }

    /**
     * บันทึกการเรียกหนึ่งครั้งจาก usage ของคำตอบ
     *
     * @param  array<string, mixed>  $usage  response.usage
     */
    public function record(string $model, array $usage, bool $member = false): void
    {
        $input = (int) ($usage['input_tokens'] ?? 0)
            + (int) ($usage['cache_creation_input_tokens'] ?? 0)
            + (int) ($usage['cache_read_input_tokens'] ?? 0);

        $this->bump($model, [
            'calls' => 1,
            'member_calls' => $member ? 1 : 0,
            'input_tokens' => $input,
            'output_tokens' => (int) ($usage['output_tokens'] ?? 0),
        ], $this->costUsd($model, $usage));

        Cache::forget($this->spendCacheKey());
    }

    public function handoff(): void
    {
        $this->bump($this->model(), ['handoffs' => 1]);
    }

    /**
     * ราคาเป็น USD — cache write/read คิดตามอัตราของ Anthropic (1.25x / 0.1x)
     *
     * @param  array<string, mixed>  $usage
     */
    public function costUsd(string $model, array $usage): float
    {
        $prices = $this->prices($model);
        $in = $prices['input'] / 1_000_000;
        $out = $prices['output'] / 1_000_000;

        return (int) ($usage['input_tokens'] ?? 0) * $in
            + (int) ($usage['cache_creation_input_tokens'] ?? 0) * $in * 1.25
            + (int) ($usage['cache_read_input_tokens'] ?? 0) * $in * 0.1
            + (int) ($usage['output_tokens'] ?? 0) * $out;
    }

    public function capThb(): float
    {
        return (float) config('travel_buddy.monthly_cap_thb', 1000);
    }

    public function monthSpendThb(): float
    {
        return (float) Cache::remember(
            $this->spendCacheKey(),
            self::SPEND_CACHE_SECONDS,
            fn () => round((float) DB::table(self::TABLE)
                ->whereBetween('date', [$this->today()->startOfMonth()->toDateString(), $this->today()->toDateString()])
                ->sum('cost_usd') * $this->rate(), 4),
        );
    }

    public function percentOfCap(): float
    {
        $cap = $this->capThb();

        return $cap > 0 ? round($this->monthSpendThb() / $cap * 100, 1) : 0.0;
    }

    /**
     * สรุปเดือนนี้สำหรับการ์ดบนหน้าแอดมิน /admin/support และ ops:doctor
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $today = $this->today();
        $rows = DB::table(self::TABLE)
            ->whereBetween('date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()])
            ->get();
        $rate = $this->rate();
        $todayRows = $rows->filter(fn ($r) => substr((string) $r->date, 0, 10) === $today->toDateString());

        return [
            'enabled' => (bool) config('travel_buddy.enabled', true),
            'month' => $today->format('Y-m'),
            'model' => $this->model(),
            'spent_thb' => round((float) $rows->sum('cost_usd') * $rate, 2),
            'today_thb' => round((float) $todayRows->sum('cost_usd') * $rate, 2),
            'cap_thb' => $this->capThb(),
            'percent' => $this->percentOfCap(),
            'paused' => $this->paused(),
            'calls' => (int) $rows->sum('calls'),
            'member_calls' => (int) $rows->sum('member_calls'),
            'today_calls' => (int) $todayRows->sum('calls'),
            'blocked' => (int) $rows->sum('blocked'),
            'handoffs' => (int) $rows->sum('handoffs'),
            'usd_thb' => $rate,
            'pricing_checked_at' => config('travel_buddy.pricing_checked_at'),
        ];
    }

    public function model(): string
    {
        return (string) config('travel_buddy.model', 'claude-haiku-5-5');
    }

    /** @return array{input: float, output: float} */
    private function prices(string $model): array
    {
        $table = config('travel_buddy.usd_per_mtok', []);
        foreach ($table as $prefix => $prices) {
            if ($prefix !== 'unknown' && str_starts_with($model, $prefix)) {
                return ['input' => (float) $prices['input'], 'output' => (float) $prices['output']];
            }
        }

        $fallback = $table['unknown'] ?? ['input' => 10, 'output' => 50];

        return ['input' => (float) $fallback['input'], 'output' => (float) $fallback['output']];
    }

    private function rate(): float
    {
        return (float) config('travel_buddy.usd_thb', 36);
    }

    private function today(): Carbon
    {
        return Carbon::now(self::TIMEZONE)->startOfDay();
    }

    private function spendCacheKey(): string
    {
        return 'travel_buddy_spend:'.$this->today()->format('Y-m');
    }

    /** @param  array<string, int>  $columns */
    private function bump(string $model, array $columns, float $costUsd = 0.0): void
    {
        $date = $this->today()->toDateString();
        $model = substr($model, 0, 64);

        try {
            DB::table(self::TABLE)->insertOrIgnore([
                'date' => $date,
                'model' => $model,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $updates = ['updated_at' => now()];
            foreach ($columns as $column => $by) {
                if ($by > 0) {
                    $updates[$column] = DB::raw("{$column} + ".(int) $by);
                }
            }
            if ($costUsd > 0) {
                $updates['cost_usd'] = DB::raw('cost_usd + '.sprintf('%.6F', $costUsd));
            }

            DB::table(self::TABLE)->where('date', $date)->where('model', $model)->update($updates);
        } catch (\Throwable $e) {
            // มิเตอร์พังต้องไม่ทำให้ผู้ช่วยพัง — แต่ต้องรู้ เพราะเพดานจะนับไม่ครบ
            Log::warning('TravelBuddyMeter: could not record usage', ['error' => $e->getMessage()]);
        }
    }
}
