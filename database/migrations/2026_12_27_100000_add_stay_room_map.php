<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ผังห้องจากมุมสูง + เลือกห้องเองแบบเลือกที่นั่งในรถ (StayRoomMapService)
 *
 * stay_rooms        ห้องจริงทีละห้อง ผูกกับแบบห้อง (ราคาอยู่ที่แบบห้องเหมือนเดิม) พร้อมตำแหน่งบนผัง
 * stay_booking_rooms ห้องที่ใบจองถือ — แช่ชื่อห้องไว้ ลบห้องทีหลังประวัติยังอ่านออก
 * stay_room_closures เจ้าของปิดห้องไหนคืนไหน (แบบห้องที่มีผัง) — closed_units ของคืนนั้น = จำนวนแถวที่นี่
 * stays.room_map    รูปพื้นหลัง สัดส่วนผัง และจุดสังเกต (ทางเข้า ห้องน้ำ ลานจอด …)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stay_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('stays')->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained('stay_room_types')->cascadeOnDelete();
            // "A1", "บ้านริมน้ำ 2" — ลูกค้าเห็นบนผังและในใบจอง
            $table->string('name', 60);
            // ตำแหน่งบนผัง หน่วย 0–1000 ของความกว้าง/สูงของผัง (มุมซ้ายบน)
            $table->unsignedSmallInteger('x')->default(0);
            $table->unsignedSmallInteger('y')->default(0);
            $table->unsignedSmallInteger('w')->default(120);
            $table->unsignedSmallInteger('h')->default(90);
            $table->smallInteger('rotation')->default(0);
            // rect | round (เต็นท์/กระโจม)
            $table->string('shape', 10)->default('rect');
            // "ติดลำธาร" "ใกล้ห้องน้ำรวม" — บอกลูกค้าตอนแตะห้อง
            $table->string('note', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['room_type_id', 'is_active']);
        });

        Schema::create('stay_booking_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_booking_id')->constrained('stay_bookings')->cascadeOnDelete();
            $table->foreignId('stay_room_id')->nullable()->constrained('stay_rooms')->nullOnDelete();
            $table->string('room_label', 60);
            $table->timestamps();

            $table->unique(['stay_booking_id', 'stay_room_id']);
            $table->index('stay_room_id');
        });

        Schema::create('stay_room_closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_room_id')->constrained('stay_rooms')->cascadeOnDelete();
            $table->date('night');
            $table->timestamps();

            $table->unique(['stay_room_id', 'night']);
            $table->index('night');
        });

        Schema::table('stays', function (Blueprint $table) {
            $table->json('room_map')->nullable()->after('gallery');
        });
    }

    public function down(): void
    {
        Schema::table('stays', function (Blueprint $table) {
            $table->dropColumn('room_map');
        });
        Schema::dropIfExists('stay_room_closures');
        Schema::dropIfExists('stay_booking_rooms');
        Schema::dropIfExists('stay_rooms');
    }
};
