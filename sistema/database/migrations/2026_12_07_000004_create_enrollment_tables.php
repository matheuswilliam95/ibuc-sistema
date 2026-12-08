<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_offerings', function (Blueprint $table) {
            $table->boolean('enrollment_demo')->default(false);
            $table->foreignId('started_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unique(['id', 'enrollment_demo'], 'offerings_enrollment_demo_key');
            $table->unique(['id', 'curriculum_module_id', 'pedagogical_rule_id'], 'offerings_enrollment_rule_key');
        });
        DB::statement('ALTER TABLE module_offerings DROP CONSTRAINT offerings_valid_draft');
        DB::statement("ALTER TABLE module_offerings ADD CONSTRAINT offerings_valid_draft CHECK (
            ends_on >= starts_on AND capacity BETWEEN 1 AND 10000
            AND (NOT enrollment_demo OR code LIKE 'DEMO-T10-%')
            AND ((actual_started_at IS NULL AND started_by IS NULL)
                OR (enrollment_demo AND actual_started_at IS NOT NULL AND started_by IS NOT NULL)))");

        Schema::table('classrooms', fn (Blueprint $table) => $table->unique(['id', 'module_offering_id'], 'classrooms_enrollment_key'));
        Schema::create('enrollment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guardian_link_id');
            $table->foreignId('dependent_person_id');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('classroom_id');
            $table->foreignId('module_offering_id');
            $table->boolean('enrollment_demo')->default(true);
            $table->string('status', 16)->default('submitted');
            $table->string('waiting_reason', 16)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('decision_reference', 40)->nullable();
            $table->timestampsTz();
            $table->foreign(['guardian_link_id', 'dependent_person_id'], 'enrollment_requests_guardian_fk')
                ->references(['id', 'dependent_person_id'])->on('guardian_links')->restrictOnDelete();
            $table->foreign(['classroom_id', 'module_offering_id'], 'enrollment_requests_classroom_fk')
                ->references(['id', 'module_offering_id'])->on('classrooms')->restrictOnDelete();
            $table->foreign(['module_offering_id', 'enrollment_demo'], 'enrollment_requests_demo_fk')
                ->references(['id', 'enrollment_demo'])->on('module_offerings')->restrictOnDelete();
            $table->unique(['id', 'dependent_person_id', 'classroom_id'], 'enrollment_requests_approval_key');
            $table->index(['classroom_id', 'status', 'id']);
            $table->index(['requested_by', 'dependent_person_id', 'id']);
        });
        DB::statement("ALTER TABLE enrollment_requests ADD CONSTRAINT enrollment_requests_state CHECK (
            enrollment_demo AND status IN ('submitted', 'waiting', 'approved', 'declined')
            AND ((status = 'waiting' AND waiting_reason IS NOT NULL AND waiting_reason IN ('started', 'closed', 'capacity'))
                OR (status <> 'waiting' AND waiting_reason IS NULL))
            AND ((status IN ('submitted', 'waiting') AND reviewed_by IS NULL AND reviewed_at IS NULL AND decision_reference IS NULL)
                OR (status <> 'submitted' AND reviewed_by IS NOT NULL AND reviewed_by <> requested_by AND reviewed_at IS NOT NULL
                    AND decision_reference IS NOT NULL AND decision_reference ~ '^DEMO-[A-Z0-9-]{3,35}$')))");
        DB::statement("CREATE UNIQUE INDEX enrollment_requests_open_unique ON enrollment_requests (dependent_person_id, module_offering_id)
            WHERE status IN ('submitted', 'waiting')");

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dependent_person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('classroom_id');
            $table->foreignId('module_offering_id');
            $table->foreignId('curriculum_module_id');
            $table->foreignId('pedagogical_rule_id');
            $table->boolean('enrollment_demo')->default(true);
            $table->unsignedInteger('rule_version');
            $table->foreignId('enrollment_request_id')->nullable()->unique();
            $table->foreignId('previous_enrollment_id')->nullable()->unique();
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at', 6);
            $table->string('decision_reference', 40);
            $table->string('transfer_reason', 16)->nullable();
            $table->timestampTz('starts_at', 6);
            $table->timestampTz('ends_at', 6);
            $table->timestampsTz();
            $table->foreign(['classroom_id', 'module_offering_id'], 'enrollments_classroom_fk')
                ->references(['id', 'module_offering_id'])->on('classrooms')->restrictOnDelete();
            $table->foreign(['module_offering_id', 'curriculum_module_id', 'pedagogical_rule_id'], 'enrollments_offering_fk')
                ->references(['id', 'curriculum_module_id', 'pedagogical_rule_id'])->on('module_offerings')->restrictOnDelete();
            $table->foreign(['module_offering_id', 'enrollment_demo'], 'enrollments_demo_fk')
                ->references(['id', 'enrollment_demo'])->on('module_offerings')->restrictOnDelete();
            $table->foreign(['enrollment_request_id', 'dependent_person_id', 'classroom_id'], 'enrollments_request_fk')
                ->references(['id', 'dependent_person_id', 'classroom_id'])->on('enrollment_requests')->restrictOnDelete();
            $table->unique(['id', 'dependent_person_id', 'curriculum_module_id'], 'enrollments_previous_key');
            $table->index(['module_offering_id', 'ends_at']);
            $table->index(['classroom_id', 'starts_at', 'ends_at']);
            $table->index(['dependent_person_id', 'starts_at']);
        });
        Schema::table('enrollments', function (Blueprint $table) {
            $table->foreign(['previous_enrollment_id', 'dependent_person_id', 'curriculum_module_id'], 'enrollments_previous_fk')
                ->references(['id', 'dependent_person_id', 'curriculum_module_id'])->on('enrollments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT enrollments_valid CHECK (enrollment_demo AND rule_version > 0
            AND starts_at = approved_at AND ends_at >= starts_at AND decision_reference ~ '^DEMO-[A-Z0-9-]{3,35}$'
            AND ((enrollment_request_id IS NOT NULL AND previous_enrollment_id IS NULL AND transfer_reason IS NULL)
                OR (enrollment_request_id IS NULL AND previous_enrollment_id IS NOT NULL AND previous_enrollment_id < id
                    AND transfer_reason IS NOT NULL AND transfer_reason IN ('schedule', 'capacity', 'organization'))))");
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT enrollments_no_module_overlap EXCLUDE USING gist (
            int8range(dependent_person_id, dependent_person_id, '[]') WITH &&,
            int8range(curriculum_module_id, curriculum_module_id, '[]') WITH &&,
            tstzrange(starts_at, ends_at, '[)') WITH &&)");
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('enrollment_requests');
        Schema::table('classrooms', fn (Blueprint $table) => $table->dropUnique('classrooms_enrollment_key'));
        DB::statement('ALTER TABLE module_offerings DROP CONSTRAINT offerings_valid_draft');
        DB::table('module_offerings')->where('enrollment_demo', true)->update(['actual_started_at' => null, 'started_by' => null]);
        Schema::table('module_offerings', function (Blueprint $table) {
            $table->dropUnique('offerings_enrollment_demo_key');
            $table->dropUnique('offerings_enrollment_rule_key');
            $table->dropConstrainedForeignId('started_by');
            $table->dropColumn('enrollment_demo');
        });
        DB::statement('ALTER TABLE module_offerings ADD CONSTRAINT offerings_valid_draft CHECK (ends_on >= starts_on AND capacity BETWEEN 1 AND 10000 AND actual_started_at IS NULL)');
    }
};
