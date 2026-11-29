<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mashina rasmi (egasi yuklaydi): `evidence` diskidagi yo'l, `vehicle-photos/{public_id}/{ulid}.webp`.
 * Thumbnail yo'li shundan hosil qilinadi (`…-thumb.webp`) — alohida ustun shart emas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->string('photo_path')->nullable()->after('engine');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropColumn('photo_path');
        });
    }
};
