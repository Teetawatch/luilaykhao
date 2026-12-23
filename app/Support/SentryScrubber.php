<?php

namespace App\Support;

use Sentry\Event;

/**
 * ตัดข้อมูลบัตรออกจาก request body ก่อนส่ง error ไป Sentry
 *
 * POST payments/beam/charge มี CVV (security_code) อยู่ในคำขอ — Sentry เก็บ body ของ
 * request ไปด้วยตอน error ถ้าไม่ตัดที่นี่ CVV จะไปนอนอยู่ในบริการภายนอก ซึ่งเป็นข้อมูล
 * ที่ห้ามเก็บเด็ดขาด (PCI DSS) เลขบัตรไม่เคยผ่านเซิร์ฟเวอร์เรา แต่ตัดไว้ด้วยกันเผื่อ
 */
final class SentryScrubber
{
    public const KEYS = ['security_code', 'securityCode', 'cvv', 'cvc', 'pan', 'card_number', 'card_token_id'];

    public static function beforeSend(Event $event): ?Event
    {
        $request = $event->getRequest();

        if (isset($request['data']) && is_array($request['data'])) {
            $request['data'] = self::scrub($request['data']);
            $event->setRequest($request);
        }

        return $event;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function scrub(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::KEYS, true)) {
                $data[$key] = '[Filtered]';
            } elseif (is_array($value)) {
                $data[$key] = self::scrub($value);
            }
        }

        return $data;
    }
}
