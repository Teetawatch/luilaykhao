<?php

/*
 * บัตรขึ้นรถใน Apple Wallet / Google Wallet (WalletPassController)
 *
 * ทั้งสองฝั่งปิดอยู่จนกว่าจะตั้งค่าครบ — แอปจะไม่เห็นปุ่ม "เพิ่มลง Wallet" เลย
 * (BookingResource.wallet_passes) ขั้นตอนสมัคร/ออกใบรับรองอยู่ใน deploy/README.md
 */
return [
    // ชื่อบนบัตร (Apple organizationName / Google cardTitle)
    'organization' => env('WALLET_ORGANIZATION', 'Luilaykhao'),

    // สีบัตร — เขียวแบรนด์เดียวกับแอป (AppTheme.primaryColor)
    'background' => env('WALLET_BACKGROUND', '#047857'),

    // ลิงก์ดาวน์โหลด .pkpass (ลงนาม) ใช้ได้กี่นาที
    'link_minutes' => 10,

    'apple' => [
        // Pass Type ID เช่น pass.com.luilaykhao.boarding (Apple Developer → Identifiers)
        'pass_type_id' => env('APPLE_WALLET_PASS_TYPE_ID'),
        // ทีมเดียวกับแอป — ใช้ APNS_TEAM_ID ถ้าไม่ได้ตั้งแยก
        'team_id' => env('APPLE_WALLET_TEAM_ID', env('APNS_TEAM_ID')),
        // ใบรับรอง Pass Type ID ที่ export เป็น .p12 (พร้อม private key)
        'certificate' => env('APPLE_WALLET_CERT_PATH'),
        'certificate_password' => env('APPLE_WALLET_CERT_PASSWORD', ''),
        // Apple WWDR intermediate (G4) — .pem หรือ .cer ก็ได้
        'wwdr' => env('APPLE_WALLET_WWDR_PATH'),
    ],

    'google' => [
        // Issuer ID จาก Google Pay & Wallet Console
        'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
        // ไฟล์ JSON ของ service account ที่ได้สิทธิ์ใน Wallet Console
        'service_account' => env('GOOGLE_WALLET_SERVICE_ACCOUNT'),
        'class_suffix' => env('GOOGLE_WALLET_CLASS_SUFFIX', 'boarding_pass'),
    ],
];
