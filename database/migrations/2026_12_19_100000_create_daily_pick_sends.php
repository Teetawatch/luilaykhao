<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ข่าวประจำวัน (DailyPickService) — หนึ่งแถวต่อคนต่อช่วงส่ง ใช้กันส่งซ้ำ
 * (ทริปเดิมภายใน 7 วัน เรื่องเดิมภายใน 30 วัน ช่วงเดิมของวันเดียวกัน)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_pick_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('sent_on');
            $table->string('slot', 16);
            $table->string('kind', 24);
            $table->string('topic', 120);
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'sent_on', 'slot'], 'daily_pick_sends_user_slot_unique');
            $table->index(['user_id', 'created_at'], 'daily_pick_sends_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_pick_sends');
    }
};
