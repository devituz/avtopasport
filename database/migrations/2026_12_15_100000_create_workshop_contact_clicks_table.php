<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Burilish» (T027): xaridor/ega tarixdan ustaxonaga «Qo'ng'iroq qilish» / «Xaritada» bosgani.
 * Ustaxona panelida «saytdan kelgan mijozlar» hisoblagichi shundan. IP o'zi saqlanmaydi — faqat
 * kunlik tuzli hash (bir odamning takroriy bosishini sanamaslik uchun).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_contact_clicks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workshop_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 8); // call | map
            $table->string('source', 8); // share | garage
            $table->string('visitor_hash', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['workshop_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_contact_clicks');
    }
};
