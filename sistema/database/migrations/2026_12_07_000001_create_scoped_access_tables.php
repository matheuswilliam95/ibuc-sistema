<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('O controle de escopo exige PostgreSQL.');
        }
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 60)->unique();
            $table->string('name', 120);
            $table->timestampsTz();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('person_id')->nullable()->constrained('people')->restrictOnDelete();
            $table->boolean('is_active')->default(false);
            $table->string('demo_code', 40)->nullable()->unique();
        });
        Schema::create('access_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 40);
            $table->string('scope', 20);
            $table->foreignId('region_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('local_unit_id')->nullable();
            $table->foreignId('classroom_id')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_substitute')->default(false);
            $table->string('status', 20)->default('pending');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('reason', 500);
            $table->string('decision_reference', 250)->nullable();
            $table->uuid('request_key')->nullable()->unique();
            $table->string('request_fingerprint', 64)->nullable();
            $table->timestampsTz();
            $table->foreign(['local_unit_id', 'region_id'])->references(['id', 'region_id'])->on('local_units')->restrictOnDelete();
            $table->index(['user_id', 'status', 'starts_at', 'ends_at']);
        });
        Schema::table('classrooms', function (Blueprint $table) {
            $table->unique(['id', 'region_id', 'local_unit_id'], 'classrooms_access_scope_unique');
        });
        Schema::table('access_assignments', function (Blueprint $table) {
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'assignments_classroom_scope_fk')->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE access_assignments ADD CONSTRAINT assignments_scope_shape CHECK (
            (scope = 'global' AND region_id IS NULL AND local_unit_id IS NULL AND classroom_id IS NULL) OR
            (scope = 'region' AND region_id IS NOT NULL AND local_unit_id IS NULL AND classroom_id IS NULL) OR
            (scope = 'unit' AND region_id IS NOT NULL AND local_unit_id IS NOT NULL AND classroom_id IS NULL) OR
            (scope = 'classroom' AND region_id IS NOT NULL AND local_unit_id IS NOT NULL AND classroom_id IS NOT NULL))");
        DB::statement("ALTER TABLE access_assignments ADD CONSTRAINT assignments_role_scope CHECK (
            (role = 'global_admin' AND scope = 'global') OR
            (role = 'regional_director' AND scope = 'region') OR
            (role IN ('local_director', 'secretary') AND scope = 'unit') OR
            (role IN ('coordinator', 'teacher', 'assistant') AND scope = 'classroom'))");
        DB::statement("ALTER TABLE access_assignments ADD CONSTRAINT assignments_valid_state CHECK (
            status IN ('pending', 'active', 'revoked') AND (ends_at IS NULL OR ends_at > starts_at)
            AND (NOT is_substitute OR ends_at IS NOT NULL)
            AND (status <> 'active' OR (approved_by IS NOT NULL AND approved_at IS NOT NULL AND decision_reference IS NOT NULL
                AND approved_by <> user_id AND requested_by <> user_id))
            AND (status <> 'revoked' OR (revoked_by IS NOT NULL AND revoked_at IS NOT NULL)))");
        Schema::create('classroom_person_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('classroom_id')->constrained()->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->string('status', 20)->default('demonstration');
            $table->timestampsTz();
            $table->unique(['person_id', 'classroom_id', 'starts_at']);
        });
        DB::statement("ALTER TABLE classroom_person_links ADD CONSTRAINT links_demonstration_only CHECK (status = 'demonstration' AND (ends_at IS NULL OR ends_at > starts_at))");
        Schema::create('guardian_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guardian_person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('dependent_person_id')->constrained('people')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->boolean('can_view')->default(false);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['guardian_person_id', 'dependent_person_id', 'starts_at']);
        });
        DB::statement("ALTER TABLE guardian_links ADD CONSTRAINT guardian_links_valid CHECK (guardian_person_id <> dependent_person_id
            AND status IN ('pending', 'verified', 'revoked') AND (ends_at IS NULL OR ends_at > starts_at)
            AND (status <> 'verified' OR (verified_by IS NOT NULL AND verified_at IS NOT NULL)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_links');
        Schema::dropIfExists('classroom_person_links');
        Schema::dropIfExists('access_assignments');
        Schema::table('classrooms', fn (Blueprint $table) => $table->dropUnique('classrooms_access_scope_unique'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('person_id');
            $table->dropColumn(['is_active', 'demo_code']);
        });
        Schema::dropIfExists('people');
    }
};
