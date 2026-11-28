<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Morph map (AppServiceProvider::MORPH_MAP) joriy qilingach, eski bildirishnomalar
 * `App\Models\User` o'rniga `user` turi bilan o'qiladi.
 *
 * audit_logs.entity_type ataylab O'ZGARTIRILMAYDI: jadval append-only va entity_type hash zanjiriga kiradi.
 * Eski yozuvlar to'liq klass nomi bilan qoladi — morphTo ularni ham o'qiy oladi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')
            ->where('notifiable_type', 'App\\Models\\User')
            ->update(['notifiable_type' => 'user']);
    }

    public function down(): void
    {
        DB::table('notifications')
            ->where('notifiable_type', 'user')
            ->update(['notifiable_type' => 'App\\Models\\User']);
    }
};
