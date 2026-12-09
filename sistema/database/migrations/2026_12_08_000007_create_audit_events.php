<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('context_kind', 10)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->unsignedBigInteger('region_id')->nullable();
            $table->unsignedBigInteger('local_unit_id')->nullable();
            $table->unsignedBigInteger('classroom_id')->nullable();
            $table->string('action', 48);
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('result', 12);
            $table->timestampTz('occurred_at', 6);
            $table->index(['region_id', 'occurred_at', 'id']);
            $table->index(['action', 'id']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE audit_events ADD CONSTRAINT audit_events_shape CHECK (
                result IN ('succeeded', 'denied', 'invalid', 'conflict')
                AND action ~ '^[a-z][a-z_]*(\.[a-z_]+)+$'
                AND ((context_kind IS NULL AND context_id IS NULL)
                    OR (context_kind IS NOT NULL AND context_kind IN ('assignment', 'family')
                        AND context_id IS NOT NULL AND actor_id IS NOT NULL))
                AND (local_unit_id IS NULL OR region_id IS NOT NULL)
                AND (classroom_id IS NULL OR local_unit_id IS NOT NULL)
                AND (result = 'succeeded' OR resource_id IS NULL)
            );
            CREATE FUNCTION ibuc_audit_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'audit_events permits inserts only' USING ERRCODE = '55000';
            END;
            $$;
            CREATE TRIGGER audit_events_immutable
                BEFORE UPDATE OR DELETE OR TRUNCATE ON audit_events
                FOR EACH STATEMENT EXECUTE FUNCTION ibuc_audit_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        DB::statement('DROP FUNCTION ibuc_audit_append_only()');
    }
};
