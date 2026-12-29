<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PREVIOUS_ORIGINS = <<<'SQL'
        (enrollment_demo AND decision_reference ~ '^DEMO-[A-Z0-9-]{3,35}$'
            AND ((enrollment_request_id IS NOT NULL AND previous_enrollment_id IS NULL AND transfer_reason IS NULL)
                OR (enrollment_request_id IS NULL AND previous_enrollment_id IS NOT NULL AND previous_enrollment_id < id
                    AND transfer_reason IS NOT NULL AND transfer_reason IN ('schedule', 'capacity', 'organization')))
            AND waitlist_entry_id IS NULL AND intake_guardian_link_id IS NULL AND signed_document_id IS NULL)
        OR (NOT enrollment_demo AND waitlist_entry_id > 0 AND waitlist_entry_id IS NOT NULL
            AND intake_guardian_link_id IS NOT NULL AND signed_document_id IS NOT NULL AND ends_at > starts_at
            AND enrollment_request_id IS NULL AND previous_enrollment_id IS NULL AND transfer_reason IS NULL
            AND decision_reference = 'FILA-' || waitlist_entry_id::text)
        SQL;

    private const DIRECT_ORIGIN = <<<'SQL'
        NOT enrollment_demo AND direct_intake_id IS NOT NULL AND waitlist_entry_id IS NULL
        AND intake_guardian_link_id IS NOT NULL AND signed_document_id IS NOT NULL AND ends_at > starts_at
        AND enrollment_request_id IS NULL AND previous_enrollment_id IS NULL AND transfer_reason IS NULL
        AND decision_reference = 'PRESENCIAL-' || direct_intake_id::text
        SQL;

    public function up(): void
    {
        Schema::create('direct_enrollment_intakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id');
            $table->foreignId('local_unit_id');
            $table->foreignId('classroom_id');
            $table->foreignId('student_id')->nullable()->constrained('people')->restrictOnDelete();
            $table->foreignId('prepared_by')->constrained('users')->restrictOnDelete();
            $table->uuid('submission_key');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('create_student')->default(false);
            $table->text('details')->nullable();
            $table->timestampTz('expires_at')->nullable()->index();
            $table->timestampsTz();
            $table->unique(['local_unit_id', 'submission_key'], 'direct_intake_submission_key');
            $table->unique(['id', 'classroom_id'], 'direct_intake_classroom_key');
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'direct_intake_classroom_scope_fk')
                ->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE direct_enrollment_intakes ADD CONSTRAINT direct_intake_shape CHECK (
            version > 0 AND (student_id IS NULL OR NOT create_student) AND ((details IS NULL) = (expires_at IS NULL)))');

        Schema::table('enrollments', function (Blueprint $table) {
            $table->foreignId('direct_intake_id')->nullable()->unique();
            $table->foreign(['direct_intake_id', 'classroom_id'], 'enrollments_direct_intake_fk')
                ->references(['id', 'classroom_id'])->on('direct_enrollment_intakes')->restrictOnDelete();
        });
        $this->replaceConstraint('direct_intake_id IS NULL AND ('.self::PREVIOUS_ORIGINS.') OR ('.self::DIRECT_ORIGIN.')');
    }

    public function down(): void
    {
        if (DB::table('enrollments')->whereNotNull('direct_intake_id')->exists()
            || DB::table('direct_enrollment_intakes')->exists()) {
            throw new RuntimeException('Preserve as preparações e matrículas presenciais antes de reverter a migração.');
        }

        $this->replaceConstraint(self::PREVIOUS_ORIGINS);
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropForeign('enrollments_direct_intake_fk');
            $table->dropUnique(['direct_intake_id']);
            $table->dropColumn('direct_intake_id');
        });
        Schema::dropIfExists('direct_enrollment_intakes');
    }

    private function replaceConstraint(string $condition): void
    {
        DB::statement('ALTER TABLE enrollments DROP CONSTRAINT enrollments_valid');
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT enrollments_valid CHECK (
            rule_version > 0 AND starts_at = approved_at AND ends_at >= starts_at AND ({$condition}))");
    }
};
