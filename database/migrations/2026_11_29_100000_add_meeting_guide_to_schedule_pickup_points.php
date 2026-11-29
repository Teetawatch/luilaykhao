<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "รอตรงไหน" — คู่มือจุดนัดที่ละเอียดกว่าชื่อสถานที่
 *
 * ลูกค้าไปถึง "ปั๊ม ปตท. วิภาวดี" แล้วแต่ยังถามในแชทว่ายืนตรงไหน เพราะชื่อจุดและ
 * หมุดแผนที่บอกแค่ตัวสถานที่ จุดยืนจริง (หน้าร้านไหน ประตูไหน ฝั่งไหน) เหมือนเดิม
 * แทบทุกรอบ จึงเก็บไว้กับจุดรับ ซึ่งถูกคัดลอกไปรอบใหม่เองอยู่แล้ว:
 *
 *   meeting_spot       จุดสังเกตหนึ่งบรรทัด ("หน้า 7-Eleven ข้างทางออก 3")
 *   meeting_map_url    ลิงก์ Google Maps ของจุดยืนจริง (คนละหมุดกับ map_url ของสถานที่)
 *   meeting_lat/lng    พิกัดที่อ่านได้จากลิงก์นั้น — ใช้นำทางแบบเดินเท้า
 *   meeting_steps      รูปนำทางทีละขั้น [{image_url, caption}] สูงสุด 4 ขั้น
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->string('meeting_spot', 255)->nullable()->after('notes');
            $table->string('meeting_map_url', 500)->nullable()->after('meeting_spot');
            $table->decimal('meeting_latitude', 10, 7)->nullable()->after('meeting_map_url');
            $table->decimal('meeting_longitude', 10, 7)->nullable()->after('meeting_latitude');
            $table->json('meeting_steps')->nullable()->after('meeting_longitude');
        });
    }

    public function down(): void
    {
        Schema::table('schedule_pickup_points', function (Blueprint $table) {
            $table->dropColumn(['meeting_spot', 'meeting_map_url', 'meeting_latitude', 'meeting_longitude', 'meeting_steps']);
        });
    }
};
