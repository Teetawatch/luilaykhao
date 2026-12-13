<?php

namespace App\Services;

use App\Models\PartnerLinkEvent;

/**
 * คะแนนความเสี่ยงของคลิกหนึ่งครั้ง (0–100) — รวมหลายสัญญาณ ไม่ตัดสินจาก IP อย่างเดียว
 * (เน็ตมือถือไทยใช้ IP ร่วมกันเยอะมาก)
 *
 * คะแนนสูงไม่ได้แปลว่าโกง — แค่พักรายได้ไว้ให้ทีมงานดู (PartnerRewardSettings hold_risk_score)
 * เหตุผลเป็นรหัสสั้น ๆ ทีมงานเห็น พาร์ทเนอร์ไม่เห็น
 */
class PartnerFraudScorer
{
    public const REASONS = [
        'shared_ip_many_devices' => 'IP เดียวกันเปิดลิงก์ของพาร์ทเนอร์คนนี้หลายเครื่องผิดปกติในวันเดียว',
        'no_device_id' => 'เครื่องไม่มีเลขประจำเครื่อง (ปิดที่เก็บข้อมูล/โหมดส่วนตัว)',
        'device_id_rotation' => 'IP + เบราว์เซอร์เดียวกัน แต่เลขประจำเครื่องเปลี่ยนไปมา (ล้างข้อมูลแล้วกดใหม่)',
        'many_partners_same_visitor' => 'เครื่องนี้กดลิงก์ของพาร์ทเนอร์หลายคนในวันเดียว (กลุ่มแลกคลิก)',
        'minimal_engagement' => 'อยู่หน้าทริปพอดีเกณฑ์และแตะแค่ครั้งเดียว',
        'direct_traffic_burst' => 'คลิกของพาร์ทเนอร์วันนี้เกือบทั้งหมดไม่มีที่มา',
    ];

    private const WEIGHTS = [
        'shared_ip_many_devices' => 40,
        'no_device_id' => 15,
        'device_id_rotation' => 35,
        'many_partners_same_visitor' => 25,
        'minimal_engagement' => 10,
        'direct_traffic_burst' => 15,
    ];

    public const ROTATION_VISITORS = 3;

    public const MULTI_PARTNERS = 3;

    public const BURST_MIN_CLICKS = 50;

    /**
     * @param  array{has_visitor_id?: bool, active_seconds?: int, interactions?: int, min_seconds?: int}  $signals
     * @return array{0: int, 1: list<string>}
     */
    public function score(PartnerLinkEvent $event, array $signals): array
    {
        $reasons = [];
        $day = $event->day->toDateString();
        $clicks = fn () => PartnerLinkEvent::where('kind', PartnerLinkEvent::KIND_CLICK)->whereDate('day', $day);

        if ($event->flag === PartnerLinkEvent::FLAG_SUSPECT) {
            $reasons[] = 'shared_ip_many_devices';
        }

        if (! ($signals['has_visitor_id'] ?? true)) {
            $reasons[] = 'no_device_id';
        }

        if ($event->ip_hash && $event->ua_hash) {
            $rotation = $clicks()->where('ip_hash', $event->ip_hash)->where('ua_hash', $event->ua_hash)
                ->distinct()->count('visitor_hash');
            if ($rotation >= self::ROTATION_VISITORS) {
                $reasons[] = 'device_id_rotation';
            }
        }

        if ($event->visitor_hash) {
            $partners = $clicks()->where('visitor_hash', $event->visitor_hash)->distinct()->count('partner_id');
            if ($partners >= self::MULTI_PARTNERS) {
                $reasons[] = 'many_partners_same_visitor';
            }
        }

        $min = (int) ($signals['min_seconds'] ?? 15);
        if ((int) ($signals['active_seconds'] ?? 0) < $min + 3 && (int) ($signals['interactions'] ?? 0) <= 1) {
            $reasons[] = 'minimal_engagement';
        }

        $partnerToday = $clicks()->where('partner_id', $event->partner_id)
            ->selectRaw("COUNT(*) as n, SUM(CASE WHEN platform = 'direct' THEN 1 ELSE 0 END) as direct")
            ->first();
        if ((int) $partnerToday->n >= self::BURST_MIN_CLICKS && (int) $partnerToday->direct >= 0.8 * (int) $partnerToday->n) {
            $reasons[] = 'direct_traffic_burst';
        }

        $score = min(100, array_sum(array_map(fn ($r) => self::WEIGHTS[$r], $reasons)));

        return [$score, $reasons];
    }
}
