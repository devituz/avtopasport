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
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->char('vin', 17)->unique();
            $table->string('brand', 100);
            $table->string('model', 100);
            $table->smallInteger('year');
            $table->string('color', 50);
            $table->string('engine', 100)->nullable();
            $table->string('status', 20)->default('unclaimed')->index();
            $table->foreignId('created_by_workshop_id')->nullable()->constrained('workshops')->nullOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
