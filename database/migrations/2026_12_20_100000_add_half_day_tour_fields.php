<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ทัวร์ครึ่งวัน / เดย์ทริป
 *
 * - trips.duration_hours_min/max — ระยะเวลาเป็นชั่วโมง ("6–8 ชม.") ตั้งแล้วแทนที่
 *   "1 วัน" ทุกที่ที่ลูกค้าเห็น (duration_days ยังเป็น 1 สำหรับมื้ออาหาร/แผนรายวัน)
 * - trips.guide_languages — ภาษาที่ไกด์พูดได้ (รหัส th/en/zh/ja/ko)
 * - trip_schedules.min_seats — ขั้นต่ำที่ยอมออกรอบนี้ (null = ค่ากลางในตั้งค่าระบบ)
 *   แต่ละรอบต้นทุนไม่เท่ากัน เจ้าของจึงอยากตั้งเองทีละรอบ
 * - trip_schedules.return_time — เวลากลับถึงโดยประมาณ ("13:30") เวลาไทย
 *   ใช้คู่กับ departs_at ให้ลูกค้าเห็น "05:30–13:30" และแยกรอบเช้า/บ่ายออกจากกัน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->unsignedTinyInteger('duration_hours_min')->nullable()->after('duration_days');
            $table->unsignedTinyInteger('duration_hours_max')->nullable()->after('duration_hours_min');
            $table->json('guide_languages')->nullable()->after('duration_hours_max');
        });

        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->unsignedSmallInteger('min_seats')->nullable()->after('total_seats');
            $table->string('return_time', 5)->nullable()->after('return_date');
        });
    }

    public function down(): void
    {
        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->dropColumn(['min_seats', 'return_time']);
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['duration_hours_min', 'duration_hours_max', 'guide_languages']);
        });
    }
};
