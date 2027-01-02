<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ลูกค้ากด "ไม่ต้องถามอีกสำหรับทริปนี้" — ไม่ส่งข้อความเตือนให้รีวิวซ้ำอีก (ยังรีวิวเองได้)
        Schema::create('review_reminder_opt_outs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['booking_id', 'user_id'], 'review_reminder_opt_outs_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_reminder_opt_outs');
    }
};
