<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_plates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('plate', 20)->index();
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestampsTz();
        });

        // Bir mashinada bitta joriy davlat raqami (Postgres va SQLite partial index'ni qo'llaydi).
        DB::statement('CREATE UNIQUE INDEX vehicle_plates_current_unique ON vehicle_plates (vehicle_id) WHERE valid_to IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_plates');
    }
};
