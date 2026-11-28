<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Joriy davlat raqami butun tizimda yagona: raqamni boshqa mashinaga yozib "egallash" mumkin emas.
 * Mavjud dublikatlar buzilmaydi — eng eski yozuv (birinchi egasi) joriy qoladi, qolganlari bugungi sana bilan yopiladi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('vehicle_plates')
            ->whereNull('valid_to')
            ->groupBy('plate')
            ->havingRaw('count(*) > 1')
            ->pluck('plate');

        $today = now()->toDateString();

        foreach ($duplicates as $plate) {
            $ids = DB::table('vehicle_plates')
                ->where('plate', $plate)
                ->whereNull('valid_to')
                ->orderBy('valid_from')
                ->orderBy('id')
                ->pluck('id')
                ->all();

            array_shift($ids);

            if ($ids !== []) {
                DB::table('vehicle_plates')->whereIn('id', $ids)->update(['valid_to' => $today, 'updated_at' => now()]);
            }
        }

        // PostgreSQL va SQLite ikkalasi ham partial index'ni qo'llaydi.
        DB::statement('CREATE UNIQUE INDEX vehicle_plates_active_plate_unique ON vehicle_plates (plate) WHERE valid_to IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS vehicle_plates_active_plate_unique');
    }
};
