<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * มิเตอร์ของน้องนำทาง (ผู้ช่วย AI) — หนึ่งแถวต่อ (วันไทย, รุ่นโมเดล) ดู TravelBuddyMeter
 * ไม่เก็บคำถามหรือว่าใครถาม เก็บแค่จำนวนและค่าใช้จ่าย
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_buddy_usage', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('model', 64);
            $table->unsignedInteger('calls')->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 12, 6)->default(0);
            // คำถามจากคนที่ล็อกอินอยู่ (ที่เหลือคือคนยังไม่ล็อกอิน)
            $table->unsignedInteger('member_calls')->default(0);
            // ถูกกันเพราะเพดานเดือน
            $table->unsignedInteger('blocked')->default(0);
            // กด "คุยกับทีมงาน" แล้วส่งบทสนทนาไปที่ศูนย์ช่วยเหลือ
            $table->unsignedInteger('handoffs')->default(0);
            $table->timestamps();

            $table->unique(['date', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_buddy_usage');
    }
};
