<?php

namespace App\Jobs;

use App\Models\PartnerLinkEvent;
use App\Models\PartnerRewardEvent;
use App\Support\PartnerRewardSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * ลบข้อมูลระบุเครื่อง (hash ของเครื่อง/IP/เบราว์เซอร์) ของคลิกที่เก่ากว่า traffic_retention_days
 * เหลือแค่ยอดนับ/แพลตฟอร์ม/ผลตรวจ — สถิติย้อนหลังยังครบ แต่ย้อนกลับไปหาว่าใครกดไม่ได้แล้ว (PDPA)
 *
 * รายได้ที่ยังรอตรวจ (pending/held) เก็บ hash ไว้จนตัดสินเสร็จ
 */
class PrunePartnerTrafficJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $days = max(30, PartnerRewardSettings::int('traffic_retention_days'));
        $cutoff = now('Asia/Bangkok')->subDays($days)->toDateString();

        PartnerLinkEvent::whereDate('day', '<', $cutoff)
            ->where(fn ($q) => $q->whereNotNull('visitor_hash')->orWhereNotNull('ip_hash')->orWhereNotNull('ua_hash'))
            ->chunkById(1000, function ($rows) {
                PartnerLinkEvent::whereIn('id', $rows->pluck('id'))
                    ->update(['visitor_hash' => null, 'ip_hash' => null, 'ua_hash' => null]);
            });

        PartnerRewardEvent::whereDate('day', '<', $cutoff)
            ->whereNotIn('status', [PartnerRewardEvent::STATUS_PENDING, PartnerRewardEvent::STATUS_HELD])
            ->whereNotNull('visitor_hash')
            ->update(['visitor_hash' => null]);
    }
}
