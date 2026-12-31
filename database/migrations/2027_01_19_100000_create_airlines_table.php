<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * โลโก้สายการบินที่ทีมงานอัปโหลด (และสายที่ไม่มีในทะเบียน resources/data/airlines.json)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('airlines')) {
            return;
        }

        Schema::create('airlines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 2)->unique();
            $table->string('name', 100)->nullable();
            $table->string('logo_path')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('airlines');
    }
};
