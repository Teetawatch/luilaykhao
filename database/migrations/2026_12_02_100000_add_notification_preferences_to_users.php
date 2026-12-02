<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * หมวดแจ้งเตือนที่ลูกค้าปิดเองในแอป (บัญชี → การแจ้งเตือน) — ดู NotificationPreferenceService
 *
 * เก็บเฉพาะหมวด booking / payment / reminder / tracking เป็น {หมวด: bool}
 * ส่วนหมวดโปรโมชันใช้คอลัมน์เดิม `marketing_push_enabled` (ที่ประกาศถึงทุกคนกรองอยู่แล้ว)
 * null = ยังไม่เคยตั้ง = เปิดทุกหมวด
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });
    }
};
