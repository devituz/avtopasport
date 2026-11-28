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
        Schema::create('service_visits', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('workshop_id')->constrained();
            $table->foreignId('created_by_user_id')->constrained('users');
            $table->foreignId('confirmed_by_user_id')->nullable()->constrained('users');
            $table->foreignId('amends_visit_id')->nullable()->constrained('service_visits');
            $table->string('status', 20)->default('draft')->index();
            $table->date('visit_date');
            $table->unsignedInteger('odometer_km');
            $table->text('workshop_note')->nullable();
            $table->text('owner_note')->nullable();
            $table->text('rejected_reason')->nullable();
            $table->boolean('self_confirmed')->default(false);
            $table->boolean('odometer_anomaly')->default(false);
            $table->boolean('entered_late')->default(false);
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('owner_ack_at')->nullable();
            $table->timestampsTz();

            $table->index(['vehicle_id', 'visit_date']);
            $table->index(['workshop_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION service_visits_immutable() RETURNS trigger AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        IF OLD.status IN ('confirmed', 'disputed') THEN
                            RAISE EXCEPTION 'service_visits: tasdiqlangan yozuvni o''chirib bo''lmaydi (id=%)', OLD.id;
                        END IF;
                        RETURN OLD;
                    END IF;

                    IF OLD.status IN ('confirmed', 'disputed') THEN
                        -- confirmed <-> disputed dan boshqa o'tish (masalan confirmed -> draft) taqiqlanadi.
                        IF NEW.status NOT IN ('confirmed', 'disputed') THEN
                            RAISE EXCEPTION 'service_visits: tasdiqlangan yozuv holatini % ga o''zgartirib bo''lmaydi (id=%)', NEW.status, OLD.id;
                        END IF;
                        IF (to_jsonb(NEW) - ARRAY['status', 'owner_ack_at', 'updated_at'])
                            IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'owner_ack_at', 'updated_at']) THEN
                            RAISE EXCEPTION 'service_visits: tasdiqlangan yozuvni o''zgartirib bo''lmaydi (id=%)', OLD.id;
                        END IF;
                    END IF;

                    RETURN NEW;
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER service_visits_immutable
                    BEFORE UPDATE OR DELETE ON service_visits
                    FOR EACH ROW EXECUTE FUNCTION service_visits_immutable();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS service_visits_immutable ON service_visits');
            DB::unprepared('DROP FUNCTION IF EXISTS service_visits_immutable()');
        }

        Schema::dropIfExists('service_visits');
    }
};
