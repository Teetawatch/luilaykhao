<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * จำว่า push ที่ส่งไป FCM ช่วงหลังรับไว้กี่เครื่อง ล้มกี่เครื่อง — ให้ ops:alert ส่งอีเมล
 *
 * เกิดจาก ธ.ค. 2026: หลังอัป Guzzle push แบบกลุ่มล้มทุกเครื่องอยู่หลายวัน มีแค่บรรทัด
 * warning ใน log ส่วน push รายคนยังส่งได้ปกติ จึงนับสองทางแยกกันเสมอ
 *
 * เครื่องที่ถอนแอปไปแล้ว (UNREGISTERED) ไม่นับทั้งสองฝั่ง — เป็นเรื่องปกติ ไม่ใช่เราส่งไม่ได้
 */
class PushDeliveryHealth
{
    /** FcmService::sendNotifications — ประกาศ ข่าวประจำวัน แจ้งทีมงาน */
    public const BATCH = 'batch';

    /** ส่งทีละเครื่อง — ยืนยันจอง ชำระเงิน แชท */
    public const SINGLE = 'single';

    private const KEY = 'push_health:';

    /** ห้ามทำให้การส่ง push พัง — cache ล่มก็แค่ไม่ได้นับ */
    public function record(string $path, int $accepted, int $failed, ?string $reason = null): void
    {
        try {
            $ttl = ((int) config('ops.push_window_hours') + 1) * 3600;

            foreach (['ok' => $accepted, 'fail' => $failed] as $kind => $count) {
                if ($count < 1) {
                    continue;
                }

                $key = $this->bucket($path, now()->format('YmdH'), $kind);
                Cache::add($key, 0, $ttl);
                Cache::increment($key, $count);
            }

            if ($failed > 0 && filled($reason)) {
                Cache::put(self::KEY.$path.':reason', $reason, $ttl);
            }
        } catch (\Throwable) {
            // ไม่มีอะไรต้องทำ
        }
    }

    /**
     * ผลของการส่งล่าสุด — ไล่จากชั่วโมงนี้ย้อนไปจนได้ครบ ops.push_min_devices เครื่อง
     *
     * ไม่ใช้ยอดรวมทั้งช่วง เพราะแก้เสร็จแล้วยอดล้มเก่าหลายพันเครื่องจะค้างเตือนไปอีกวัน
     *
     * @return array{accepted: int, failed: int, percent: int, reason: ?string}
     */
    public function recent(string $path): array
    {
        $hours = array_map(
            fn (int $ago) => now()->subHours($ago)->format('YmdH'),
            range(0, max(1, (int) config('ops.push_window_hours')) - 1),
        );
        $counts = Cache::many(array_merge(
            array_map(fn ($hour) => $this->bucket($path, $hour, 'ok'), $hours),
            array_map(fn ($hour) => $this->bucket($path, $hour, 'fail'), $hours),
        ));

        $accepted = $failed = 0;
        foreach ($hours as $hour) {
            $accepted += (int) $counts[$this->bucket($path, $hour, 'ok')];
            $failed += (int) $counts[$this->bucket($path, $hour, 'fail')];

            if ($accepted + $failed >= (int) config('ops.push_min_devices')) {
                break;
            }
        }

        $total = $accepted + $failed;

        return [
            'accepted' => $accepted,
            'failed' => $failed,
            'percent' => $total > 0 ? (int) round($failed / $total * 100) : 0,
            'reason' => $failed > 0 ? Cache::get(self::KEY.$path.':reason') : null,
        ];
    }

    private function bucket(string $path, string $hour, string $kind): string
    {
        return self::KEY."{$path}:{$hour}:{$kind}";
    }
}
