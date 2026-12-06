<?php

use App\Support\ThaiProvinces;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * จังหวัดของทริปในประเทศ — คีย์จาก ThaiProvinces (เช่น chiang-mai) ให้ลูกค้ากรอง
 * "เลือกตามจังหวัด" บนหน้ารวมทริปได้. ช่อง location เดิมเป็นข้อความอิสระจึงกรองตรง ๆ ไม่ได้
 *
 * เติมให้ทริปเดิมทันทีโดยเดาจาก location → จังหวัดของสถานที่ที่ผูกไว้ → ชื่อทริป
 * (ไม่แตะ region — ภาคที่ว่างมีความหมายกับกระดานงานสตาฟ)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('province', 40)->nullable()->after('region');
            $table->index('province');
        });

        $placeProvinces = Schema::hasTable('place_trip') && Schema::hasTable('places')
            ? DB::table('place_trip')
                ->join('places', 'places.id', '=', 'place_trip.place_id')
                ->whereNotNull('places.province')
                ->get(['place_trip.trip_id', 'places.province'])
                ->groupBy('trip_id')
            : collect();

        DB::table('trips')
            ->where(fn ($q) => $q->whereNull('destination_type')->orWhere('destination_type', '!=', 'international'))
            ->orderBy('id')
            ->get(['id', 'location', 'title'])
            ->each(function ($trip) use ($placeProvinces) {
                $province = ThaiProvinces::detect($trip->location);
                foreach ($placeProvinces->get($trip->id, collect()) as $place) {
                    $province ??= ThaiProvinces::detect($place->province);
                }
                $province ??= ThaiProvinces::detect($trip->title);
                if ($province === null) {
                    return;
                }

                DB::table('trips')->where('id', $trip->id)->update(['province' => $province]);
            });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropIndex(['province']);
            $table->dropColumn('province');
        });
    }
};
