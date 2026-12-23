<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * สถิติรถถึงจุดรับจริงเทียบเวลานัด (PickupArrivalStatsService)
 *
 * บันทึกหลังรอบจบทุกคืน — ช่วงหยุดยาวรถถึงช้ากว่าวันปกติแค่ไหน ใช้เตือนแอดมินตอน
 * เปิดรอบวันหยุดยาวและแนะนำให้นัดเร็วขึ้น
 *
 *   actual_arrived_at    เวลาที่รถถึงจริง (เวลาจริง UTC) — สตาฟกด "รถถึงแล้ว" ก่อน
 *                        ไม่ได้กดใช้ GPS จุดแรกที่เข้าใกล้จุดรับ ≤ 200 ม.
 *   arrival_source       staff | gps — null = หาไม่ได้ (ไม่มี GPS ไม่ได้กด)
 *   late_minutes         ช้ากว่านัดกี่นาที (ติดลบ = มาก่อนนัด)
 *   holiday_rush         วันรับอยู่ในช่วงหยุดยาว (HolidayRushService) ตอนบันทึก
 *   arrival_recorded_at  บันทึกแล้วเมื่อไร — null = ยังไม่ได้คิด
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->timestamp('actual_arrived_at')->nullable()->after('departed_by_id');
            $table->string('arrival_source', 8)->nullable()->after('actual_arrived_at');
            $table->smallInteger('late_minutes')->nullable()->after('arrival_source');
            $table->boolean('holiday_rush')->default(false)->after('late_minutes');
            $table->timestamp('arrival_recorded_at')->nullable()->after('holiday_rush');
            $table->index('arrival_recorded_at', 'spp_arrival_recorded_idx');
        });
    }

    public function down(): void
    {
        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->dropIndex('spp_arrival_recorded_idx');
            $table->dropColumn(['actual_arrived_at', 'arrival_source', 'late_minutes', 'holiday_rush', 'arrival_recorded_at']);
        });
    }
};
