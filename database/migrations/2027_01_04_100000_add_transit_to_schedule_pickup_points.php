<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * รถไฟฟ้าใกล้จุดรับ — ลงสถานีไหน ทางออกไหน เดินกี่นาที
 *
 * ลูกค้าส่วนใหญ่อยู่กรุงเทพฯ และนั่ง BTS/MRT มาขึ้นรถ ชื่อจุดอย่าง "ปั๊ม ปตท.
 * วิภาวดี" ไม่บอกว่าต้องลงสถานีไหน เก็บไว้กับจุดรับคู่กับคู่มือ "รอตรงไหน"
 * (คัดลอกไปรอบใหม่และจุดชื่อเดียวกันเป็นชุดเดียวกัน — ดู SchedulePickupPoint::MEETING_FIELDS)
 *
 *   transit  [{line, station, code, exit, walk_minutes}] สูงสุด 3 สถานี
 *            line = คีย์ใน App\Support\TransitLines::LINES
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->json('transit')->nullable()->after('meeting_steps');
        });
    }

    public function down(): void
    {
        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->dropColumn('transit');
        });
    }
};
