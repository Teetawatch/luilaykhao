<?php

use App\Support\ThaiProvinces;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * สมุดตราอุทยาน — รายชื่ออุทยาน (แอดมินแก้ได้) + ตราที่ลูกค้าถ่ายจากสมุดจริงมาเก็บ
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('national_parks', function (Blueprint $table) {
            $table->id();
            // รหัสประจำอุทยานในสมุด — ชื่อซ้ำกันได้ (เขาหลวงมีสองแห่ง) รหัสไม่ซ้ำ
            $table->string('code', 12)->unique();
            $table->string('name', 120);
            // national = ประกาศแล้ว, preparing = เตรียมการ, forest = วนอุทยาน
            $table->string('kind', 16);
            $table->json('provinces');
            $table->string('region', 16);
            // ชื่ออื่นที่อาจเขียนบนตรา ช่วยให้ค้นหาและอ่านรูปเจอ
            $table->json('aliases')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('park_stamps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('national_park_id')->constrained()->restrictOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->date('stamped_on')->nullable();
            $table->string('note', 300)->nullable();
            $table->string('disk', 32);
            $table->string('page_path');
            $table->string('stamp_path');
            // ink = ตราตัดพื้นหลังแล้ว (PNG โปร่งใส), page = ภาพตัดจากหน้าสมุด
            $table->string('stamp_kind', 8)->default('ink');
            $table->timestamps();

            $table->unique(['user_id', 'national_park_id']);
        });

        $now = now();
        foreach (require database_path('data/national_parks.php') as $kind => $parks) {
            DB::table('national_parks')->insert(array_map(fn (array $park) => [
                'code' => $park[0],
                'name' => $park[1],
                'kind' => $kind,
                'provinces' => json_encode($park[2]),
                'region' => ThaiProvinces::ALL[$park[2][0]][3],
                'created_at' => $now,
                'updated_at' => $now,
            ], $parks));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('park_stamps');
        Schema::dropIfExists('national_parks');
    }
};
