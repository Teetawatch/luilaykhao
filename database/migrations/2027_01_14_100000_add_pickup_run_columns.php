<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ปุ่มเดียวตามจังหวะของสตาฟ (PickupRunService): ออกรถ → ถึงจุดรับ → ออกจากจุดนี้ → รับครบ
 *
 * parked_* = ตำแหน่งรถตอนกด "ถึงจุดรับ" ใช้ดูว่ารถออกจากจุดไปแล้วทั้งที่ลืมกด — ไม่ใช้
 * พิกัดของจุดรับ เพราะบางจุดไม่มีพิกัด หรือปักไว้คลาดจากที่จอดจริง
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->timestamp('pickup_run_started_at')->nullable();
            $table->timestamp('pickup_run_finished_at')->nullable();
        });

        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->decimal('parked_latitude', 10, 7)->nullable();
            $table->decimal('parked_longitude', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->dropColumn(['pickup_run_started_at', 'pickup_run_finished_at']);
        });

        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->dropColumn(['parked_latitude', 'parked_longitude']);
        });
    }
};
