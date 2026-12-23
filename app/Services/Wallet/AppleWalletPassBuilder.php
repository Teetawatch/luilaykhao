<?php

namespace App\Services\Wallet;

use RuntimeException;
use ZipArchive;

/**
 * สร้างไฟล์ .pkpass (Apple Wallet) — zip ของ pass.json + รูป + manifest.json (SHA-1
 * ของทุกไฟล์) + signature (PKCS#7 แบบ detached ลงนามด้วยใบรับรอง Pass Type ID
 * และแนบ Apple WWDR)
 *
 * รูปมาจาก resources/wallet — แทนที่ไฟล์ได้โดยไม่ต้องแก้โค้ด
 */
class AppleWalletPassBuilder
{
    private const IMAGES = ['icon.png', 'icon@2x.png', 'icon@3x.png', 'logo.png', 'logo@2x.png', 'logo@3x.png'];

    public static function configured(): bool
    {
        $config = config('wallet.apple');

        return filled($config['pass_type_id'] ?? null)
            && filled($config['team_id'] ?? null)
            && self::readable($config['certificate'] ?? null)
            && self::readable($config['wwdr'] ?? null);
    }

    /** ไบต์ของไฟล์ .pkpass */
    public function build(WalletPassData $pass): string
    {
        if (! self::configured()) {
            throw new RuntimeException('Apple Wallet is not configured');
        }

        $files = ['pass.json' => json_encode($this->passJson($pass), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];

        foreach (self::IMAGES as $name) {
            $path = resource_path('wallet/'.$name);
            if (is_file($path)) {
                $files[$name] = (string) file_get_contents($path);
            }
        }

        $files['manifest.json'] = json_encode(
            array_map(fn (string $bytes) => sha1($bytes), $files),
            JSON_UNESCAPED_SLASHES,
        );
        $files['signature'] = $this->sign($files['manifest.json']);

        return $this->zip($files);
    }

    /** @return array<string, mixed> */
    public function passJson(WalletPassData $pass): array
    {
        $labels = $pass->labels;
        $barcode = [
            'format' => 'PKBarcodeFormatQR',
            'message' => $pass->code,
            'messageEncoding' => 'iso-8859-1',
            'altText' => $pass->bookingRef,
        ];

        $secondary = [['key' => 'holder', 'label' => $labels['holder'], 'value' => $pass->holder]];
        if ($pass->pickupTime) {
            $secondary[] = [
                'key' => 'time',
                'label' => $labels['time'],
                'value' => $pass->pickupTime,
                'textAlignment' => 'PKTextAlignmentRight',
            ];
        }

        $json = [
            'formatVersion' => 1,
            'passTypeIdentifier' => (string) config('wallet.apple.pass_type_id'),
            'teamIdentifier' => (string) config('wallet.apple.team_id'),
            'serialNumber' => $pass->serial,
            'organizationName' => (string) config('wallet.organization'),
            'description' => $labels['description'].' · '.$pass->tripTitle,
            'logoText' => (string) config('wallet.organization'),
            'foregroundColor' => 'rgb(255, 255, 255)',
            'labelColor' => 'rgb(209, 250, 229)',
            'backgroundColor' => self::rgb((string) config('wallet.background')),
            // บัตรขึ้นรถเป็นของคนนี้ ไม่ใช่ตั๋วที่ส่งต่อกันได้ (ส่งต่อที่นั่งมีทางของมันเอง)
            'sharingProhibited' => true,
            'barcodes' => [$barcode],
            'barcode' => $barcode,
            'expirationDate' => $pass->expiresAt->toIso8601String(),
            'eventTicket' => [
                'headerFields' => [['key' => 'date', 'label' => $labels['date'], 'value' => $pass->dateLabel]],
                'primaryFields' => [['key' => 'trip', 'label' => $labels['trip'], 'value' => $pass->tripTitle]],
                'secondaryFields' => $secondary,
                'auxiliaryFields' => $pass->pickupPlace
                    ? [['key' => 'pickup', 'label' => $labels['pickup'], 'value' => $pass->pickupPlace]]
                    : [],
                'backFields' => [
                    ['key' => 'ref', 'label' => $labels['ref'], 'value' => $pass->bookingRef],
                    ['key' => 'hint', 'label' => $labels['description'], 'value' => $labels['hint']],
                ],
            ],
        ];

        if ($pass->relevantAt) {
            $json['relevantDate'] = $pass->relevantAt->toIso8601String();
        }

        if ($pass->latitude !== null && $pass->longitude !== null) {
            $json['locations'] = [[
                'latitude' => $pass->latitude,
                'longitude' => $pass->longitude,
                'relevantText' => $labels['nearby'],
            ]];
        }

        return $json;
    }

    /** ลายเซ็น DER ของ manifest.json */
    private function sign(string $manifest): string
    {
        $config = config('wallet.apple');
        $certs = [];

        if (! openssl_pkcs12_read((string) file_get_contents($config['certificate']), $certs, (string) ($config['certificate_password'] ?? ''))) {
            throw new RuntimeException('Cannot read the Apple Wallet certificate (.p12) — wrong password?');
        }

        $in = $this->temp($manifest);
        $out = $this->temp('');
        $wwdr = $this->temp(self::pem((string) file_get_contents($config['wwdr'])));

        try {
            $ok = openssl_pkcs7_sign($in, $out, $certs['cert'], $certs['pkey'], [], PKCS7_BINARY | PKCS7_DETACHED, $wwdr);

            if (! $ok) {
                throw new RuntimeException('Signing the Apple Wallet pass failed');
            }

            return self::derFromSmime((string) file_get_contents($out));
        } finally {
            @unlink($in);
            @unlink($out);
            @unlink($wwdr);
        }
    }

    /** openssl_pkcs7_sign เขียน S/MIME — ลายเซ็นคือส่วน smime.p7s ที่เข้ารหัส base64 */
    public static function derFromSmime(string $smime): string
    {
        $smime = str_replace("\r\n", "\n", $smime);

        if (! preg_match('/filename="?smime\.p7s"?\n\n(.+?)\n\n?------/s', $smime, $m)) {
            throw new RuntimeException('Unexpected S/MIME output while signing the pass');
        }

        $der = base64_decode(preg_replace('/\s+/', '', $m[1]), true);

        if ($der === false || $der === '') {
            throw new RuntimeException('Unexpected S/MIME output while signing the pass');
        }

        return $der;
    }

    /** WWDR ที่โหลดจาก Apple เป็น .cer (DER) — แปลงเป็น PEM ให้ openssl */
    private static function pem(string $bytes): string
    {
        if (str_contains($bytes, '-----BEGIN CERTIFICATE-----')) {
            return $bytes;
        }

        return "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($bytes), 64, "\n")."-----END CERTIFICATE-----\n";
    }

    /** @param  array<string, string>  $files */
    private function zip(array $files): string
    {
        $path = $this->temp('');
        $zip = new ZipArchive;

        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create the pass archive');
            }
            foreach ($files as $name => $bytes) {
                $zip->addFromString($name, $bytes);
            }
            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private function temp(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'llkpass');

        if ($path === false) {
            throw new RuntimeException('No temp directory for the pass');
        }

        file_put_contents($path, $contents);

        return $path;
    }

    private static function readable(?string $path): bool
    {
        return filled($path) && is_file($path) && is_readable($path);
    }

    private static function rgb(string $hex): string
    {
        $hex = ltrim($hex, '#');

        if (! preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            return 'rgb(4, 120, 87)';
        }

        return sprintf('rgb(%d, %d, %d)', hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }
}
