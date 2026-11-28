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
        Schema::create('service_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_visit_id')->constrained();
            $table->string('category', 30)->index();
            $table->string('action', 20);
            $table->text('description');
            $table->string('part_name')->nullable();
            $table->string('part_number', 100)->nullable();
            $table->decimal('quantity', 8, 2)->default(1);
            $table->unsignedBigInteger('price')->nullable(); // so'm
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            // Bog'liq tashrif `draft` bo'lmasa — INSERT/UPDATE/DELETE taqiqlanadi (eski va yangi tashrif ikkalasi ham).
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION service_items_immutable() RETURNS trigger AS $$
                DECLARE
                    visit_status text;
                BEGIN
                    IF TG_OP IN ('UPDATE', 'DELETE') THEN
                        SELECT status INTO visit_status FROM service_visits WHERE id = OLD.service_visit_id;
                        IF visit_status IS NOT NULL AND visit_status <> 'draft' THEN
                            RAISE EXCEPTION 'service_items: yuborilgan tashrif ishlarini o''zgartirib bo''lmaydi (visit=%)', OLD.service_visit_id;
                        END IF;
                    END IF;
                    IF TG_OP = 'DELETE' THEN
                        RETURN OLD;
                    END IF;
                    SELECT status INTO visit_status FROM service_visits WHERE id = NEW.service_visit_id;
                    IF visit_status IS NOT NULL AND visit_status <> 'draft' THEN
                        RAISE EXCEPTION 'service_items: yuborilgan tashrifga ish qo''shib bo''lmaydi (visit=%)', NEW.service_visit_id;
                    END IF;
                    RETURN NEW;
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER service_items_immutable
                    BEFORE INSERT OR UPDATE OR DELETE ON service_items
                    FOR EACH ROW EXECUTE FUNCTION service_items_immutable();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS service_items_immutable ON service_items');
            DB::unprepared('DROP FUNCTION IF EXISTS service_items_immutable()');
        }

        Schema::dropIfExists('service_items');
    }
};
