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
        Schema::create('ownerships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 30)->index();
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->string('verification_doc_path')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'ended_at']);
        });

        // Bir mashinada bitta aktiv egalik (FR-3.1).
        DB::statement(
            'CREATE UNIQUE INDEX ownerships_vehicle_current_unique ON ownerships (vehicle_id) '
            ."WHERE ended_at IS NULL AND status IN ('pending_verification', 'active')"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('ownerships');
    }
};
