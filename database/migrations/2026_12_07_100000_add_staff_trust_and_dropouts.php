<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * กระดานงานสตาฟ เฟส 3 — ขาประจำกดรับงานได้ทันที + กติกาถอนตัว + ใบเตือน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // null = ระบบคำนวณเอง (จำนวนงาน + คะแนนรีวิว + ใบเตือน) · true/false = แอดมินให้/ถอนเอง
            $table->boolean('staff_trusted_override')->nullable();
        });

        Schema::table('staff_job_openings', function (Blueprint $table) {
            // ขาประจำกดรับแล้วเข้ารอบทันที — ปิดได้ทีละงานเมื่อแอดมินอยากเลือกคนเอง
            $table->boolean('instant_claim')->default(true);
        });

        Schema::table('schedule_staff_assignments', function (Blueprint $table) {
            // แจ้ง "ไปไม่ได้" หลังเส้นตายถอนตัว — รอทีมงานตัดสิน
            $table->timestamp('drop_requested_at')->nullable();
            $table->string('drop_reason', 500)->nullable();
        });

        Schema::create('staff_strikes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('trip_schedules')->nullOnDelete();
            $table->string('reason', 20); // late_drop | no_show
            $table->unsignedTinyInteger('points');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'expires_at'], 'staff_strikes_user_expires_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_strikes');
        Schema::table('schedule_staff_assignments', function (Blueprint $table) {
            $table->dropColumn(['drop_requested_at', 'drop_reason']);
        });
        Schema::table('staff_job_openings', function (Blueprint $table) {
            $table->dropColumn('instant_claim');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('staff_trusted_override');
        });
    }
};
