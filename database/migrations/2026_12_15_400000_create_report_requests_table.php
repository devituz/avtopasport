<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pullik hisobot so'rovlari: bank/lizing/sug'urta (1 VIN = 1 hisobot) va xaridor Premium.
 * Narx so'rov paytida qotiriladi (`amount`, so'm). To'lov: rekvizitlar (hisob-faktura) yoki Payme havolasi;
 * tushganini admin belgilaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('type', 10); // bank | premium
            $table->string('vin', 17)->index();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            // Premium: qaysi ulashish havolasi uchun to'landi; to'lov tasdiqlangach shu havola `access_until` gacha ochiladi.
            $table->foreignId('share_link_id')->nullable()->constrained()->nullOnDelete();
            $table->string('organization')->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('channel', 10)->nullable(); // payme | click | transfer
            $table->string('purpose', 20)->nullable(); // loan | leasing | insurance | other
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('status', 20)->default('new')->index(); // new | awaiting_payment | paid | sent | cancelled
            $table->text('admin_note')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('access_until')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_requests');
    }
};
