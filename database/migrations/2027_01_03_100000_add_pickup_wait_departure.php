<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * กติกา "รถรอที่จุดรับได้ไม่เกิน N นาที" (PickupWaitPolicy, เจ้าของตั้ง 2026-12-15)
 *
 * - schedule_pickup_points.departed_at / departed_by_id: สตาฟกด "ออกรถ" หลังครบเวลารอ
 *   เก็บไว้เป็นหลักฐานคู่กับ arrived_at (เวลารถถึง) และ push ที่ส่งไปแล้วในกล่องแจ้งเตือน
 * - booking_passengers.missed_pickup_at: คนที่ยังไม่ขึ้นรถตอนสตาฟกดออกรถ = ตกรถ
 *   ไม่ใช่ not_going_at (ลูกค้าแจ้งเอง) — ยังตามไปขึ้นจุดถัดไปแล้วเช็คอินได้ตามปกติ
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->timestamp('departed_at')->nullable();
            $table->foreignId('departed_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('booking_passengers', function (Blueprint $table) {
            $table->timestamp('missed_pickup_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->dropConstrainedForeignId('departed_by_id');
            $table->dropColumn('departed_at');
        });

        Schema::table('booking_passengers', function (Blueprint $table) {
            $table->dropColumn('missed_pickup_at');
        });
    }
};
