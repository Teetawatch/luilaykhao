<?php

namespace App\Services;

/**
 * เกตเวย์ยืนยันแล้วว่าเงินเข้า แต่ลงใบจองไม่สำเร็จ (ฐานข้อมูลล่ม/บั๊ก)
 *
 * แถว payments ถูกย้อนกลับเป็น pending + failure_code = apply_failed แล้วทั้งก้อน จึง
 * ลองใหม่ได้เสมอ (webhook ยิงซ้ำ / ReconcileBeamChargesJob) — ห้ามกลืนแล้วตอบว่าสำเร็จ
 */
class SettlementFailedException extends \RuntimeException {}
