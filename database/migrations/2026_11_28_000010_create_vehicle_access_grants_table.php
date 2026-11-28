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
        Schema::create('vehicle_access_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workshop_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by_user_id')->constrained('users');
            $table->string('code_hash')->nullable();
            $table->timestampTz('code_expires_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('redeemed_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index(['vehicle_id', 'workshop_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_access_grants');
    }
};
