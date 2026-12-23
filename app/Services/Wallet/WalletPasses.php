<?php

namespace App\Services\Wallet;

/** ฝั่งไหนพร้อมออกบัตรบ้าง — แอปซ่อนปุ่มของฝั่งที่ยังไม่ได้ตั้งค่า */
class WalletPasses
{
    /** @return array{apple: bool, google: bool} */
    public static function availability(): array
    {
        return once(fn () => [
            'apple' => AppleWalletPassBuilder::configured(),
            'google' => GoogleWalletPassBuilder::configured(),
        ]);
    }

    public static function any(): bool
    {
        return in_array(true, self::availability(), true);
    }
}
