<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_series', function (Blueprint $table) {
            $table->foreignId('event_id')->primary()->constrained('calendar_events')->restrictOnDelete();
            $table->string('frequency', 12);
            $table->unsignedSmallInteger('occurrence_count');
        });
        DB::statement("ALTER TABLE calendar_series ADD CONSTRAINT calendar_series_shape
            CHECK (frequency IN ('weekly', 'biweekly', 'monthly') AND occurrence_count BETWEEN 2 AND 156)");

        Schema::create('calendar_occurrences', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('event_id')->constrained('calendar_events')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->foreignId('revision_id')->nullable();
            $table->foreignId('cancellation_id')->nullable()->unique();
            $table->unique(['event_id', 'position']);
            $table->unique(['id', 'event_id']);
            $table->index(['event_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE calendar_occurrences ADD CONSTRAINT calendar_occurrences_shape
            CHECK (position BETWEEN 1 AND 156 AND ends_at > starts_at)');
        DB::statement('INSERT INTO calendar_occurrences (public_id, event_id, position, starts_at, ends_at)
            SELECT gen_random_uuid(), id, 1, starts_at, ends_at FROM calendar_events');

        Schema::create('calendar_occurrence_changes', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->char('request_fingerprint', 64);
            $table->foreignId('event_id');
            $table->foreignId('anchor_occurrence_id');
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->string('operation', 8);
            $table->string('scope', 10);
            $table->jsonb('data');
            $table->string('status', 12);
            $table->timestampTz('submitted_at');
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('review_assignment_id')->nullable()->constrained('access_assignments')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreign(['anchor_occurrence_id', 'event_id'], 'calendar_changes_occurrence_fk')
                ->references(['id', 'event_id'])->on('calendar_occurrences')->restrictOnDelete();
            $table->unique(['id', 'event_id']);
            $table->unique(['id', 'anchor_occurrence_id']);
            $table->index(['event_id', 'status', 'id']);
        });
        DB::statement("ALTER TABLE calendar_occurrence_changes ADD CONSTRAINT calendar_changes_shape CHECK (
            scope IN ('one', 'following', 'series')
            AND (operation = 'edit' OR (operation = 'cancel' AND scope = 'one' AND status = 'published'))
            AND status IN ('pending', 'published', 'rejected')
            AND (status = 'published') = (published_at IS NOT NULL)
            AND (published_at IS NULL OR published_at >= submitted_at)
            AND num_nonnulls(reviewed_by, review_assignment_id, reviewed_at) IN (0, 3)
            AND (reviewed_at IS NULL OR reviewed_at >= submitted_at)
            AND (status <> 'pending' OR reviewed_at IS NULL)
            AND (status <> 'rejected' OR reviewed_at IS NOT NULL)
            AND jsonb_typeof(data) = 'object'
        )");
        DB::statement("CREATE UNIQUE INDEX calendar_changes_one_pending ON calendar_occurrence_changes (event_id) WHERE status = 'pending'");

        Schema::table('calendar_occurrences', function (Blueprint $table) {
            $table->foreign(['revision_id', 'event_id'], 'calendar_occurrences_revision_fk')
                ->references(['id', 'event_id'])->on('calendar_occurrence_changes')->restrictOnDelete();
            $table->foreign(['cancellation_id', 'id'], 'calendar_occurrences_cancellation_fk')
                ->references(['id', 'anchor_occurrence_id'])->on('calendar_occurrence_changes')->restrictOnDelete();
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('calendar_cancellation_id')->nullable()->constrained('calendar_occurrence_changes')->restrictOnDelete();
            $table->unique(['calendar_cancellation_id', 'region_id'], 'announcements_calendar_region_unique');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropUnique('announcements_calendar_region_unique');
            $table->dropConstrainedForeignId('calendar_cancellation_id');
        });
        Schema::table('calendar_occurrences', function (Blueprint $table) {
            $table->dropForeign('calendar_occurrences_revision_fk');
            $table->dropForeign('calendar_occurrences_cancellation_fk');
        });
        Schema::dropIfExists('calendar_occurrence_changes');
        Schema::dropIfExists('calendar_occurrences');
        Schema::dropIfExists('calendar_series');
    }
};
