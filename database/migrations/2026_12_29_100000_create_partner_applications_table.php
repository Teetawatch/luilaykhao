<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * สมัครพาร์ทเนอร์ช่วยขายเอง (ดู PartnerApplicationService) — อนุมัติแล้วเปิดแถว partners ให้
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // pending | needs_info | approved | rejected | withdrawn
            $table->string('status', 16)->default('pending');
            // ชื่อเพจ/ช่องทางที่ลูกค้าจะเห็นตอนกรอกโค้ด
            $table->string('display_name', 100);
            $table->string('phone', 30);
            // โค้ดที่อยากได้ — ทีมงานเปลี่ยนได้ตอนอนุมัติ
            $table->string('desired_code', 20)->nullable();
            // [{type, url, followers}] เพจ/ช่อง/กลุ่มที่จะเอาไปขาย
            $table->json('channels');
            $table->text('plan');
            $table->text('experience')->nullable();
            // บัญชีรับค่าคอม (ไม่บังคับ) — คัดไปใส่บัญชีพาร์ทเนอร์ตอนอนุมัติ
            $table->text('payout_account')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('review_message', 1000)->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('admin_note', 1000)->nullable();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_applications');
    }
};
