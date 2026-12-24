<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * งานบอกข่าว (อีเมล/SMS/push/broadcast) ที่ต้องรอให้ข้อมูลลงฐานจริงก่อน
 *
 * เรียกนอก transaction = ทำทันที · เรียกใน transaction = รอ commit ชั้นนอกสุด
 * ล้มแล้วรายงานเข้าระบบแต่ไม่โยนต่อ — เงินลงบัญชีไปแล้ว อีเมลส่งไม่ออกไม่ใช่เหตุ
 * ให้ผู้เรียกคิดว่ารายการล้มเหลวแล้วทำซ้ำ
 */
class AfterCommit
{
    public static function run(callable $callback): void
    {
        DB::afterCommit(function () use ($callback) {
            try {
                $callback();
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
