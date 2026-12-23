<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สรุปรีวิวด้วย AI บนหน้าทริป ("ลูกค้าชม: ไกด์ดูแลดี วิวสวย / ติ: ทางชัน")
     * — หนึ่งแถวต่อทริป เก็บทั้งไทย/อังกฤษ/จีนในการเรียกโมเดลครั้งเดียว
     */
    public function up(): void
    {
        Schema::create('trip_review_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->unique()->constrained()->cascadeOnDelete();
            // {headline:{th,en,zh}, praise:[{th,en,zh,mentions}], critique:[…]}
            $table->json('content');
            // จำนวนรีวิวที่ส่งให้โมเดลอ่านจริง (โชว์ "สรุปจาก N รีวิว")
            $table->unsignedInteger('review_count')->default(0);
            // ลายเซ็นของชุดรีวิว (จำนวน + id ล่าสุด + เวลาแก้ล่าสุด) — เปลี่ยน = ต้องสรุปใหม่
            $table->string('source_signature', 64);
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);
            // แอดมินซ่อนได้ ถ้าสรุปออกมาไม่ตรง — สร้างใหม่ก็ยังซ่อนอยู่จนกว่าจะเปิด
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_review_summaries');
    }
};
