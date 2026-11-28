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
        Schema::create('service_evidence', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('service_visit_id')->constrained();
            $table->string('type', 20);
            $table->string('disk', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by_user_id')->constrained('users');
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            // INSERT faqat tashrif `draft` yoki `submitted` bo'lganda; UPDATE/DELETE faqat `draft`da.
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION service_evidence_immutable() RETURNS trigger AS $$
                DECLARE
                    visit_status text;
                BEGIN
                    IF TG_OP = 'INSERT' THEN
                        SELECT status INTO visit_status FROM service_visits WHERE id = NEW.service_visit_id;
                        IF visit_status NOT IN ('draft', 'submitted') THEN
                            RAISE EXCEPTION 'service_evidence: tasdiqlangan tashrifga dalil qo''shib bo''lmaydi (visit=%)', NEW.service_visit_id;
                        END IF;
                        RETURN NEW;
                    END IF;

                    SELECT status INTO visit_status FROM service_visits WHERE id = OLD.service_visit_id;
                    IF visit_status IS NOT NULL AND visit_status <> 'draft' THEN
                        RAISE EXCEPTION 'service_evidence: yuborilgan tashrif dalilini o''zgartirib bo''lmaydi (visit=%)', OLD.service_visit_id;
                    END IF;
                    IF TG_OP = 'DELETE' THEN
                        RETURN OLD;
                    END IF;
                    RETURN NEW;
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER service_evidence_immutable
                    BEFORE INSERT OR UPDATE OR DELETE ON service_evidence
                    FOR EACH ROW EXECUTE FUNCTION service_evidence_immutable();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS service_evidence_immutable ON service_evidence');
            DB::unprepared('DROP FUNCTION IF EXISTS service_evidence_immutable()');
        }

        Schema::dropIfExists('service_evidence');
    }
};
