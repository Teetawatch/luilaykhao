<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ใบสมัครสตาฟฟรีแลนซ์ — สมัครด้วยบัญชีที่มีอยู่ → ทีมงานพิจารณา → อนุมัติแล้วได้สิทธิ์ staff
        // (StaffApplicationService) บัตรประชาชนและรูปถ่ายอยู่บนดิสก์ส่วนตัว ไม่ใช่ public
        if (Schema::hasTable('staff_applications')) {
            return;
        }

        Schema::create('staff_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // pending | needs_info | approved | rejected | withdrawn
            $table->string('status', 20)->default('pending');

            // ── ข้อมูลผู้สมัคร ──
            $table->string('full_name', 150);
            $table->string('nickname', 60)->nullable();
            $table->string('phone', 30);
            $table->string('line_id', 60)->nullable();
            $table->date('birth_date');
            $table->string('province', 100)->nullable();
            // เลขบัตรเข้ารหัสที่ระดับโมเดล — ยาวกว่า 13 หลักมาก
            $table->text('id_card_number')->nullable();
            $table->string('id_card_image', 255)->nullable();
            $table->string('photo', 255)->nullable();

            // ── งานที่อยากทำ ──
            $table->json('positions');
            $table->json('skills')->nullable();
            $table->json('regions');
            $table->string('availability', 20);
            $table->unsignedTinyInteger('experience_years')->default(0);
            $table->text('experience');

            $table->string('emergency_contact_name', 150);
            $table->string('emergency_contact_phone', 30);

            // ── ความยินยอม (PDPA) ──
            $table->timestamp('consented_at');
            $table->string('consent_ip', 45)->nullable();

            // ── การพิจารณา ──
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            // ข้อความถึงผู้สมัคร (ขอข้อมูลเพิ่ม / เหตุผลที่ไม่ผ่าน) — ผู้สมัครเห็น
            $table->text('review_message')->nullable();
            // บันทึกภายในทีมงาน — ผู้สมัครไม่เห็น
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'submitted_at'], 'staff_applications_status_submitted_idx');
            $table->index(['user_id', 'status'], 'staff_applications_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_applications');
    }
};
