<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // กระดานงานสตาฟ — แอดมินเปิดรับคนต่อรอบต่อตำแหน่ง สตาฟกดขอรับงาน แอดมินยืนยัน
        // (StaffJobBoardService) ยืนยันแล้วเข้ารอบผ่าน StaffAssignmentService เหมือนใส่ชื่อเอง
        if (! Schema::hasTable('staff_job_openings')) {
            Schema::create('staff_job_openings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
                // ตำแหน่งเดียวกับ StaffApplication::POSITIONS
                $table->string('position', 20);
                $table->unsignedTinyInteger('slots')->default(1);
                // flat = เหมาต่อรอบ · per_day = ต่อวัน × จำนวนวันของรอบ
                $table->string('pay_type', 10)->default('flat');
                $table->decimal('pay_amount', 10, 2)->default(0);
                $table->json('required_skills')->nullable();
                $table->text('note')->nullable();
                $table->timestamp('closes_at')->nullable();
                // open | filled | closed
                $table->string('status', 20)->default('open');
                $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'schedule_id'], 'staff_job_openings_status_schedule_idx');
            });
        }

        if (! Schema::hasTable('staff_job_requests')) {
            Schema::create('staff_job_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('opening_id')->constrained('staff_job_openings')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                // pending | confirmed | declined | withdrawn
                $table->string('status', 20)->default('pending');
                $table->string('note', 500)->nullable();
                // ค่าตอบแทนที่ตกลงกัน ณ ตอนยืนยัน — แอดมินแก้เรทงานทีหลังไม่กระทบ (ใช้จ่ายเงินเฟส 4)
                $table->decimal('pay_total', 10, 2)->nullable();
                $table->unsignedTinyInteger('pay_days')->nullable();
                $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->string('decline_reason', 300)->nullable();
                $table->timestamps();

                $table->unique(['opening_id', 'user_id'], 'staff_job_requests_opening_user_unique');
                $table->index(['user_id', 'status'], 'staff_job_requests_user_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_job_requests');
        Schema::dropIfExists('staff_job_openings');
    }
};
