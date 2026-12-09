<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('publisher_assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->unique(['id', 'region_id']);
            $table->index(['publisher_assignment_id', 'id']);
        });

        Schema::create('announcement_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id');
            $table->foreignId('region_id');
            $table->unsignedInteger('number');
            $table->string('title', 140);
            $table->text('body');
            $table->string('priority', 12);
            $table->string('audience', 12);
            $table->timestampTz('published_at');
            $table->foreign(['announcement_id', 'region_id'], 'announcement_versions_region_fk')
                ->references(['id', 'region_id'])->on('announcements')->restrictOnDelete();
            $table->unique(['announcement_id', 'number']);
            $table->unique(['id', 'region_id']);
        });
        DB::statement("ALTER TABLE announcement_versions ADD CONSTRAINT announcement_versions_shape CHECK (
            number > 0 AND char_length(title) BETWEEN 1 AND 140 AND char_length(body) BETWEEN 1 AND 4000
            AND priority IN ('info', 'important', 'critical') AND audience IN ('community', 'staff', 'families')
        )");

        Schema::create('announcement_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id');
            $table->foreignId('region_id');
            $table->foreignId('local_unit_id')->nullable();
            $table->foreignId('classroom_id')->nullable();
            $table->string('scope_key', 32);
            $table->string('label', 400);
            $table->foreign(['version_id', 'region_id'], 'announcement_targets_version_scope_fk')
                ->references(['id', 'region_id'])->on('announcement_versions')->restrictOnDelete();
            $table->foreign(['local_unit_id', 'region_id'], 'announcement_targets_unit_scope_fk')
                ->references(['id', 'region_id'])->on('local_units')->restrictOnDelete();
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'announcement_targets_class_scope_fk')
                ->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
            $table->unique(['version_id', 'scope_key']);
        });
        DB::statement("ALTER TABLE announcement_targets ADD CONSTRAINT announcement_targets_shape CHECK (
            (classroom_id IS NULL OR local_unit_id IS NOT NULL)
            AND scope_key = CASE WHEN classroom_id IS NOT NULL THEN 'classroom:' || classroom_id::text
                WHEN local_unit_id IS NOT NULL THEN 'unit:' || local_unit_id::text ELSE 'region:' || region_id::text END
        )");

        Schema::create('announcement_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('announcement_versions')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->jsonb('contexts');
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('suppressed_at')->nullable();
            $table->timestampTz('opened_at')->nullable();
            $table->unique(['version_id', 'user_id']);
            $table->index(['user_id', 'delivered_at', 'opened_at']);
        });
        DB::statement("ALTER TABLE announcement_deliveries ADD CONSTRAINT announcement_deliveries_shape CHECK (
            jsonb_typeof(contexts) = 'array' AND jsonb_array_length(contexts) > 0
            AND (delivered_at IS NULL OR suppressed_at IS NULL)
            AND (opened_at IS NULL OR (delivered_at IS NOT NULL AND opened_at >= delivered_at))
        )");

        Schema::create('announcement_outbox', function (Blueprint $table) {
            $table->foreignId('version_id')->primary()->constrained('announcement_versions')->restrictOnDelete();
            $table->timestampTz('available_at');
            $table->timestampTz('processed_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('last_failure_at')->nullable();
        });
        DB::statement('CREATE INDEX announcement_outbox_pending_idx ON announcement_outbox (available_at, version_id) WHERE processed_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_outbox');
        Schema::dropIfExists('announcement_deliveries');
        Schema::dropIfExists('announcement_targets');
        Schema::dropIfExists('announcement_versions');
        Schema::dropIfExists('announcements');
    }
};
