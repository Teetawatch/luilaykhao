<?php

namespace App\Services\Wallet;

use RuntimeException;

/**
 * ลิงก์ "Save to Google Wallet" — JWT ที่ลงนามด้วย service account (RS256) มี class
 * และ object (Generic pass) อยู่ในตัว ไม่ต้องเรียก Wallet API ก่อน
 *
 * object id ผูกกับเนื้อหา (WalletPassData::serial) — Google ไม่อัปเดต object เดิมจาก
 * JWT จึงต้องเป็นใบใหม่เมื่อจุดรับ/วันเปลี่ยน
 */
class GoogleWalletPassBuilder
{
    public const SAVE_URL = 'https://pay.google.com/gp/v/save/';

    public static function configured(): bool
    {
        return filled(config('wallet.google.issuer_id')) && self::account() !== null;
    }

    public function saveUrl(WalletPassData $pass): string
    {
        $account = self::account();
        $issuer = (string) config('wallet.google.issuer_id');

        if (! $account || $issuer === '') {
            throw new RuntimeException('Google Wallet is not configured');
        }

        $classId = $issuer.'.'.preg_replace('/[^A-Za-z0-9._-]/', '_', (string) config('wallet.google.class_suffix'));

        $claims = [
            'iss' => $account['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => [],
            'payload' => [
                'genericClasses' => [['id' => $classId]],
                'genericObjects' => [$this->object($pass, $issuer, $classId)],
            ],
        ];

        return self::SAVE_URL.$this->jwt($claims, $account['private_key']);
    }

    /** @return array<string, mixed> */
    public function object(WalletPassData $pass, string $issuer, string $classId): array
    {
        $labels = $pass->labels;
        $text = fn (string $value) => ['defaultValue' => ['language' => $pass->locale, 'value' => $value]];

        $modules = [
            ['id' => 'trip', 'header' => $labels['trip'], 'body' => $pass->tripTitle],
            ['id' => 'date', 'header' => $labels['date'], 'body' => $pass->dateLabel],
        ];
        if ($pass->pickupTime) {
            $modules[] = ['id' => 'time', 'header' => $labels['time'], 'body' => $pass->pickupTime];
        }
        if ($pass->pickupPlace) {
            $modules[] = ['id' => 'pickup', 'header' => $labels['pickup'], 'body' => $pass->pickupPlace];
        }
        $modules[] = ['id' => 'ref', 'header' => $labels['ref'], 'body' => $pass->bookingRef];

        $object = [
            'id' => $issuer.'.'.preg_replace('/[^A-Za-z0-9._-]/', '_', $pass->serial),
            'classId' => $classId,
            'state' => 'ACTIVE',
            'cardTitle' => $text((string) config('wallet.organization')),
            'subheader' => $text($labels['holder']),
            'header' => $text($pass->holder),
            'hexBackgroundColor' => (string) config('wallet.background'),
            'logo' => [
                'sourceUri' => ['uri' => url('/images/wallet/google-logo.png')],
                'contentDescription' => $text((string) config('wallet.organization')),
            ],
            'barcode' => [
                'type' => 'QR_CODE',
                'value' => $pass->code,
                'alternateText' => $pass->bookingRef,
            ],
            'textModulesData' => $modules,
            'validTimeInterval' => [
                'end' => ['date' => $pass->expiresAt->toIso8601String()],
            ],
        ];

        if ($pass->latitude !== null && $pass->longitude !== null) {
            $object['locations'] = [['latitude' => $pass->latitude, 'longitude' => $pass->longitude]];
        }

        return $object;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function jwt(array $claims, string $privateKey): string
    {
        $segments = [
            self::base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            self::base64Url((string) json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
        ];

        $signature = '';
        if (! openssl_sign(implode('.', $segments), $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing the Google Wallet link failed');
        }

        $segments[] = self::base64Url($signature);

        return implode('.', $segments);
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** @return array{client_email: string, private_key: string}|null */
    private static function account(): ?array
    {
        $path = config('wallet.google.service_account');

        if (! filled($path) || ! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json) || ! filled($json['client_email'] ?? null) || ! filled($json['private_key'] ?? null)) {
            return null;
        }

        return ['client_email' => (string) $json['client_email'], 'private_key' => (string) $json['private_key']];
    }
}
