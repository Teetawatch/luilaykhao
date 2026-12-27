<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_collections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('badge_label', 40)->nullable();
            $table->string('subtitle')->nullable();
            $table->string('slug')->unique();
            $table->string('image_url', 2048)->nullable();
            // วันแรก/วันสุดท้ายที่ลูกค้าเห็น (วันไทย) — ว่าง = ไม่จำกัดฝั่งนั้น
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('trip_collection_trip', function (Blueprint $table) {
            $table->foreignId('trip_collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->primary(['trip_collection_id', 'trip_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_collection_trip');
        Schema::dropIfExists('trip_collections');
    }
};
