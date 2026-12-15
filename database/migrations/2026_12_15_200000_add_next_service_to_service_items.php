<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Burilish» 3 (T027): keyingi xizmat oralig'i — usta ishni yozganda belgilaydi (shablondan o'zi to'ladi).
 * Muddat = tashrif probegi + km / tashrif sanasi + oy. Egaga eslatma va garajdagi «Yaqinlashayotgan xizmatlar».
 * Eslatma yuborilgani alohida `service_reminders` jadvalida: service_items tasdiqlangach o'zgarmaydi
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_items', function (Blueprint $table): void {
            $table->unsignedInteger('next_service_km')->nullable()->after('price');
            $table->unsignedSmallInteger('next_service_months')->nullable()->after('next_service_km');
        });

        Schema::create('service_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sent_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_reminders');
        Schema::table('service_items', function (Blueprint $table): void {
            $table->dropColumn(['next_service_km', 'next_service_months']);
        });
    }
};
