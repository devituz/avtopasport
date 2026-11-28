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
        Schema::create('disputes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('service_visit_id')->constrained();
            $table->foreignId('opened_by_user_id')->constrained('users');
            $table->text('reason');
            $table->text('workshop_response')->nullable();
            $table->text('resolution_note')->nullable();
            $table->string('status', 30)->default('open')->index();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disputes');
    }
};
