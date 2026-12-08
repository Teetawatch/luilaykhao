<?php

namespace App\Support\Agora;

/**
 * token เข้าห้องเสียงของ Agora (AccessToken2 / "007") — พอร์ตจาก
 * AgoraIO/Tools DynamicKey/AgoraDynamicKey/php (AccessToken2 + ServiceRtc)
 * เฉพาะส่วน RTC ที่ใช้ เพราะ Agora ไม่มีแพ็กเกจ composer ทางการ
 *
 * ทุกไบต์ต้องตรงกับต้นฉบับ ไม่งั้นเซิร์ฟเวอร์ Agora ปฏิเสธเงียบ ๆ (แอปเข้าห้องไม่ได้)
 * — RtcTokenTest เทียบกับค่าที่คาดหวังในเทสต์ของ Agora เอง
 */
class RtcToken
{
    private const VERSION = '007';

    private const SERVICE_RTC = 1;

    public const PRIVILEGE_JOIN_CHANNEL = 1;

    public const PRIVILEGE_PUBLISH_AUDIO = 2;

    /**
     * @param  int  $expireSeconds  อายุของ token และสิทธิ์ (นับจากตอนออก)
     * @param  bool  $publisher  true = เข้าห้องและส่งเสียงได้ (สายโทร), false = เข้าห้องอย่างเดียว
     */
    public static function build(
        string $appId,
        string $appCertificate,
        string $channel,
        int $uid,
        int $expireSeconds,
        bool $publisher = true,
        ?int $issueTs = null,
        ?int $salt = null,
    ): string {
        if (! self::isHex32($appId) || ! self::isHex32($appCertificate)) {
            return '';
        }

        $issueTs ??= time();
        $salt ??= random_int(1, 99999999);

        $privileges = [self::PRIVILEGE_JOIN_CHANNEL => $expireSeconds];
        if ($publisher) {
            $privileges[self::PRIVILEGE_PUBLISH_AUDIO] = $expireSeconds;
        }

        $service = self::uint16(self::SERVICE_RTC)
            .self::mapUint32($privileges)
            .self::string($channel)
            .self::string($uid === 0 ? '' : (string) $uid);

        $data = self::string($appId)
            .self::uint32($issueTs)
            .self::uint32($expireSeconds)
            .self::uint32($salt)
            .self::uint16(1)
            .$service;

        $signing = hash_hmac('sha256', $appCertificate, self::uint32($issueTs), true);
        $signing = hash_hmac('sha256', $signing, self::uint32($salt), true);
        $signature = hash_hmac('sha256', $data, $signing, true);

        return self::VERSION.base64_encode(zlib_encode(self::string($signature).$data, ZLIB_ENCODING_DEFLATE));
    }

    private static function isHex32(string $value): bool
    {
        return strlen($value) === 32 && ctype_xdigit($value);
    }

    private static function uint16(int $value): string
    {
        return pack('v', $value);
    }

    private static function uint32(int $value): string
    {
        return pack('V', $value);
    }

    private static function string(string $value): string
    {
        return self::uint16(strlen($value)).$value;
    }

    /** @param  array<int, int>  $map */
    private static function mapUint32(array $map): string
    {
        ksort($map);
        $packed = self::uint16(count($map));
        foreach ($map as $key => $value) {
            $packed .= self::uint16($key).self::uint32($value);
        }

        return $packed;
    }
}
