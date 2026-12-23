<?php

namespace App\Console\Commands;

use App\Models\Trip;
use App\Services\Reviews\ReviewSummaryService;
use Illuminate\Console\Command;

/**
 * สรุปรีวิวด้วย AI บนหน้าทริป — ไม่ใส่ --trip = sweep ทุกทริปที่ถึงเวลา (ตั้งเวลาไว้ทุกชั่วโมง)
 */
class SummarizeTripReviews extends Command
{
    protected $signature = 'reviews:summarize
        {--trip= : id ของทริปเดียว (สรุปทันที ไม่ผ่านคิว)}
        {--force : สรุปใหม่แม้รีวิวไม่เปลี่ยน}';

    protected $description = 'Summarise approved trip reviews with AI for the trip page (praise / critique)';

    public function handle(ReviewSummaryService $summaries): int
    {
        if (! $summaries->enabled()) {
            $this->warn('ปิดอยู่ (REVIEW_SUMMARY_ENABLED) หรือไม่มี ANTHROPIC_API_KEY');

            return self::SUCCESS;
        }

        if ($this->option('trip')) {
            $trip = Trip::find((int) $this->option('trip'));
            if (! $trip) {
                $this->error('ไม่พบทริป');

                return self::FAILURE;
            }

            try {
                $summary = $summaries->generate($trip, (bool) $this->option('force'));
            } catch (\Exception $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            if (! $summary) {
                $this->info('รีวิวยังไม่พอให้สรุป');

                return self::SUCCESS;
            }

            $view = $summaries->present($summary, 'th');
            $this->info('สรุปจาก '.$summary->review_count.' รีวิว · $'.number_format($summary->cost_usd, 5));
            $this->line('หัวข้อ: '.($view['headline'] ?? '-'));
            $this->line('ชม: '.collect($view['praise'] ?? [])->map(fn ($t) => "{$t['label']} ({$t['mentions']})")->implode(', '));
            $this->line('ติ: '.collect($view['critique'] ?? [])->map(fn ($t) => "{$t['label']} ({$t['mentions']})")->implode(', '));

            return self::SUCCESS;
        }

        $this->info('ส่งเข้าคิว '.$summaries->sweep().' ทริป');

        return self::SUCCESS;
    }
}
