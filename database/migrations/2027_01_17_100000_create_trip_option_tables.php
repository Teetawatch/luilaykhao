<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * กลุ่มตัวเลือกของทริป (ดู TripOptionService)
 *
 * แต่ละทริปมีคำถามของตัวเองที่ลูกค้าต้องตอบต่อคน เช่น "ตั๋วเครื่องบิน"
 * (ไม่รวม / รวม) หรือ "เอทีวี" (ไม่ขับ / ขับกับเพื่อน / ขับคนเดียว)
 *
 * - `trip_option_choices.price` — บวกเพิ่มต่อคนจากราคาทริป
 * - `trip_option_choices.capacity` — รับได้กี่คนต่อรอบ (null = ไม่จำกัด)
 * - `schedule_option_overrides` — ราคา/จำนวน/เปิดปิด เฉพาะรอบ (null = ใช้ของทริป)
 * - `booking_passenger_options` — สิ่งที่คนนี้เลือก แช่ชื่อกับราคาไว้ แอดมินแก้
 *   ตัวเลือกทีหลังไม่กระทบใบเก่า
 * - `bookings.options_total` — ผลรวมของใบนี้ อยู่ใน total_amount แล้ว (แยกออกจาก
 *   ค่าทริปเหมือน addons_total)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_option_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trip_option_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('trip_option_groups')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('note', 300)->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('schedule_option_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
            $table->foreignId('choice_id')->constrained('trip_option_choices')->cascadeOnDelete();
            $table->decimal('price', 10, 2)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamps();
            $table->unique(['schedule_id', 'choice_id'], 'schedule_option_unique');
        });

        Schema::create('booking_passenger_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_passenger_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('trip_option_groups')->nullOnDelete();
            $table->foreignId('choice_id')->nullable()->constrained('trip_option_choices')->nullOnDelete();
            $table->string('group_name', 120);
            $table->string('choice_name', 120);
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();
            $table->unique(['booking_passenger_id', 'group_id'], 'passenger_option_unique');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('options_total', 10, 2)->default(0)->after('addons_total');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('options_total');
        });
        Schema::dropIfExists('booking_passenger_options');
        Schema::dropIfExists('schedule_option_overrides');
        Schema::dropIfExists('trip_option_choices');
        Schema::dropIfExists('trip_option_groups');
    }
};
