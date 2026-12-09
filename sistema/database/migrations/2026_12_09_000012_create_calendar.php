<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_settings', function (Blueprint $table) {
            $table->foreignId('local_unit_id')->primary()->constrained()->restrictOnDelete();
            $table->boolean('requires_approval')->default(false);
            $table->foreignId('approver_assignment_id')->nullable()->constrained('access_assignments')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE calendar_settings ADD CONSTRAINT calendar_settings_designation
            CHECK (NOT requires_approval OR approver_assignment_id IS NOT NULL)');

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $this->publication($table);
            $table->foreignId('region_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('local_unit_id')->nullable();
            $table->foreignId('classroom_id')->nullable();
            $table->string('scope_key', 32);
            $table->string('scope_label', 400);
            $table->string('title', 140);
            $table->text('body')->nullable();
            $table->string('location', 180)->nullable();
            $table->string('audience', 12);
            $table->boolean('mandatory');
            $table->string('timezone', 64);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->foreign(['local_unit_id', 'region_id'], 'calendar_events_unit_fk')
                ->references(['id', 'region_id'])->on('local_units')->restrictOnDelete();
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'calendar_events_classroom_fk')
                ->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
            $table->unique(['id', 'scope_key']);
            $table->index(['scope_key', 'status', 'starts_at']);
            $table->index(['local_unit_id', 'status', 'id']);
        });
        DB::statement("ALTER TABLE calendar_events ADD CONSTRAINT calendar_events_scope_shape CHECK (
            (classroom_id IS NULL OR local_unit_id IS NOT NULL)
            AND (local_unit_id IS NULL OR region_id IS NOT NULL)
            AND scope_key = CASE WHEN classroom_id IS NOT NULL THEN 'classroom:' || classroom_id::text
                WHEN local_unit_id IS NOT NULL THEN 'unit:' || local_unit_id::text
                WHEN region_id IS NOT NULL THEN 'region:' || region_id::text ELSE 'global' END
            AND ends_at > starts_at
            AND audience IN ('community', 'staff', 'families')
            AND char_length(title) BETWEEN 1 AND 140
            AND (body IS NULL OR char_length(body) BETWEEN 1 AND 4000)
            AND (status = 'published' OR local_unit_id IS NOT NULL)
        )");
        $this->publicationConstraint('calendar_events');

        Schema::create('calendar_complements', function (Blueprint $table) {
            $table->id();
            $this->publication($table);
            $table->foreignId('event_id');
            $table->string('event_scope_key', 32);
            $table->foreignId('region_id');
            $table->foreignId('local_unit_id');
            $table->unsignedInteger('version');
            $table->text('body');
            $table->foreign(['event_id', 'event_scope_key'], 'calendar_complements_event_fk')
                ->references(['id', 'scope_key'])->on('calendar_events')->restrictOnDelete();
            $table->foreign(['local_unit_id', 'region_id'], 'calendar_complements_unit_fk')
                ->references(['id', 'region_id'])->on('local_units')->restrictOnDelete();
            $table->unique(['event_id', 'local_unit_id', 'version']);
            $table->index(['local_unit_id', 'status', 'id']);
        });
        DB::statement("ALTER TABLE calendar_complements ADD CONSTRAINT calendar_complements_scope_shape CHECK (
            event_scope_key IN ('global', 'region:' || region_id::text)
            AND version > 0 AND char_length(body) BETWEEN 1 AND 2000
        )");
        DB::statement("CREATE UNIQUE INDEX calendar_complements_one_pending ON calendar_complements (event_id, local_unit_id) WHERE status = 'pending'");
        $this->publicationConstraint('calendar_complements');
    }

    private function publication(Blueprint $table): void
    {
        $table->uuid('public_id')->unique();
        $table->char('request_fingerprint', 64);
        $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
        $table->foreignId('assignment_id')->constrained('access_assignments')->restrictOnDelete();
        $table->string('status', 12);
        $table->timestampTz('submitted_at');
        $table->timestampTz('published_at')->nullable();
        $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->foreignId('review_assignment_id')->nullable()->constrained('access_assignments')->restrictOnDelete();
        $table->timestampTz('reviewed_at')->nullable();
    }

    private function publicationConstraint(string $table): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_publication_shape CHECK (
            status IN ('pending', 'published', 'rejected')
            AND (status = 'published') = (published_at IS NOT NULL)
            AND (published_at IS NULL OR published_at >= submitted_at)
            AND num_nonnulls(reviewed_by, review_assignment_id, reviewed_at) IN (0, 3)
            AND (reviewed_at IS NULL OR reviewed_at >= submitted_at)
            AND (status <> 'pending' OR reviewed_at IS NULL)
            AND (status <> 'rejected' OR reviewed_at IS NOT NULL)
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_complements');
        Schema::dropIfExists('calendar_events');
        Schema::dropIfExists('calendar_settings');
    }
};
