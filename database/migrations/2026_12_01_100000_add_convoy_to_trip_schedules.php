<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ขบวนรถ — ทริปเดียวกันวันเดียวกันที่ออกหลายคัน (หนึ่งรอบต่อคัน) ดู ConvoyService
 *
 * - trip_schedules.convoy_order: ลำดับคันในขบวน (1 = คันนำ) null = เรียงตามเวลาออก
 * - schedule_staff_assignments.is_lead: หัวหน้าทริปของทั้งขบวน มีได้คนเดียว
 * - convoy_stops: จุดรวมขบวน ผูกกับ (ทริป, วันออก) ไม่ใช่รอบใดรอบหนึ่ง เพราะเป็นของทุกคัน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->unsignedTinyInteger('convoy_order')->nullable();
        });

        Schema::table('schedule_staff_assignments', function (Blueprint $table) {
            $table->boolean('is_lead')->default(false);
        });

        Schema::create('convoy_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->date('departure_date');
            $table->date('stop_date')->nullable();
            $table->string('time', 5)->nullable();
            $table->string('title', 150);
            $table->string('note', 255)->nullable();
            $table->string('map_url', 500)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['trip_id', 'departure_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('convoy_stops');

        Schema::table('schedule_staff_assignments', function (Blueprint $table) {
            $table->dropColumn('is_lead');
        });

        Schema::table('trip_schedules', function (Blueprint $table) {
            $table->dropColumn('convoy_order');
        });
    }
};
