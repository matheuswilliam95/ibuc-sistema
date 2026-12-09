<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_registration_windows', function (Blueprint $table) {
            $table->foreignId('occurrence_id')->primary()->constrained('calendar_occurrences')->restrictOnDelete();
            $table->unsignedSmallInteger('capacity');
            $table->timestampTz('opens_at');
            $table->timestampTz('closes_at');
        });
        DB::statement('ALTER TABLE event_registration_windows ADD CONSTRAINT event_registration_window_shape
            CHECK (capacity BETWEEN 1 AND 10000 AND opens_at < closes_at)');

        Schema::create('event_registration_delegations', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('occurrence_id')->constrained('calendar_occurrences')->restrictOnDelete();
            $table->foreignId('guardian_link_id');
            $table->foreignId('dependent_person_id');
            $table->foreignId('delegate_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->foreign(['guardian_link_id', 'dependent_person_id'], 'event_delegation_guardian_fk')
                ->references(['id', 'dependent_person_id'])->on('guardian_links')->restrictOnDelete();
            $table->unique(['id', 'occurrence_id', 'guardian_link_id', 'dependent_person_id', 'delegate_user_id'], 'event_delegation_identity');
        });
        DB::statement('ALTER TABLE event_registration_delegations ADD CONSTRAINT event_delegation_period
            CHECK (starts_at < ends_at)');

        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('occurrence_id')->constrained('event_registration_windows', 'occurrence_id')->restrictOnDelete();
            $table->foreignId('dependent_person_id');
            $table->foreignId('guardian_link_id');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('delegation_id')->nullable();
            $table->foreignId('region_id');
            $table->foreignId('local_unit_id');
            $table->foreignId('classroom_id');
            $table->string('status', 12);
            $table->timestampTz('submitted_at');
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreign(['guardian_link_id', 'dependent_person_id'], 'event_registration_guardian_fk')
                ->references(['id', 'dependent_person_id'])->on('guardian_links')->restrictOnDelete();
            $table->foreign(['delegation_id', 'occurrence_id', 'guardian_link_id', 'dependent_person_id', 'submitted_by'], 'event_registration_delegation_fk')
                ->references(['id', 'occurrence_id', 'guardian_link_id', 'dependent_person_id', 'delegate_user_id'])
                ->on('event_registration_delegations')->restrictOnDelete();
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'event_registration_classroom_fk')
                ->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
            $table->unique(['occurrence_id', 'dependent_person_id'], 'event_registration_occurrence_person_unique');
            $table->index(['occurrence_id', 'status', 'id'], 'event_registration_queue_idx');
            $table->index(['dependent_person_id', 'id'], 'event_registration_family_idx');
        });
        DB::statement("ALTER TABLE event_registrations ADD CONSTRAINT event_registration_status_shape CHECK (
            status IN ('confirmed', 'waiting', 'cancelled')
            AND (status = 'cancelled') = (cancelled_at IS NOT NULL)
            AND (status <> 'confirmed' OR confirmed_at IS NOT NULL)
            AND (status <> 'waiting' OR confirmed_at IS NULL)
            AND (confirmed_at IS NULL OR confirmed_at >= submitted_at)
            AND (cancelled_at IS NULL OR cancelled_at >= coalesce(confirmed_at, submitted_at))
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
        Schema::dropIfExists('event_registration_delegations');
        Schema::dropIfExists('event_registration_windows');
    }
};
