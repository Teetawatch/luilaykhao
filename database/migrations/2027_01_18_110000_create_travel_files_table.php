<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * กระเป๋าเอกสารเดินทาง — ไฟล์ที่ทีมงานส่งให้ลูกค้า (ตั๋ว กรมธรรม์ วีซ่า ใบจองโรงแรม)
 *
 * ทิศตรงข้ามกับ `booking_documents` ที่ลูกค้าส่งให้ทีมงาน
 * `booking_passenger_id` ว่าง = เอกสารของทั้งรอบ (กรมธรรม์กลุ่ม ใบจองโรงแรม)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('travel_files')) {
            return;
        }

        Schema::create('travel_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('trip_schedules')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('booking_passenger_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('title', 150)->nullable();
            // เลขกรมธรรม์/เลขวีซ่า — เข้ารหัส จึงต้องเป็น text
            $table->text('reference')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('file_path', 500);
            $table->string('original_name', 255)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->index(['schedule_id', 'booking_passenger_id'], 'travel_files_round_person_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_files');
    }
};
