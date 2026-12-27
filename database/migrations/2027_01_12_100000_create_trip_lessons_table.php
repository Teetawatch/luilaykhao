<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('body', 200);
            $table->boolean('is_pinned')->default(false);
            // ซ่อน = ไม่ขึ้นในบรีฟ แต่ยังเก็บไว้เป็นประวัติ (ไม่มีการลบ)
            $table->boolean('is_hidden')->default(false);
            $table->dateTime('last_confirmed_at');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['trip_id', 'is_hidden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_lessons');
    }
};
