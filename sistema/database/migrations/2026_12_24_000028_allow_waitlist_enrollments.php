<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEMO_ORIGIN = <<<'SQL'
        enrollment_demo AND decision_reference ~ '^DEMO-[A-Z0-9-]{3,35}$'
        AND ((enrollment_request_id IS NOT NULL AND previous_enrollment_id IS NULL AND transfer_reason IS NULL)
            OR (enrollment_request_id IS NULL AND previous_enrollment_id IS NOT NULL AND previous_enrollment_id < id
                AND transfer_reason IS NOT NULL AND transfer_reason IN ('schedule', 'capacity', 'organization')))
        SQL;

    public function up(): void
    {
        Schema::table('unit_waitlist_entries', function (Blueprint $table) {
            $table->foreignId('prepared_classroom_id')->nullable()->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('prepared_person_id')->nullable()->constrained('people')->restrictOnDelete();
            $table->boolean('prepared_new_person')->default(false);
            $table->unsignedInteger('preparation_version')->default(0);
        });
        DB::statement('ALTER TABLE unit_waitlist_entries ADD CONSTRAINT waitlist_preparation_shape CHECK (
            (prepared_classroom_id IS NULL AND prepared_person_id IS NULL AND NOT prepared_new_person AND preparation_version = 0)
            OR (prepared_classroom_id IS NOT NULL AND preparation_version > 0
                AND (prepared_person_id IS NULL OR NOT prepared_new_person)))');

        Schema::create('enrollment_signed_documents', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique();
            $table->string('format', 8);
            $table->unsignedInteger('size_bytes');
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE enrollment_signed_documents ADD CONSTRAINT enrollment_signed_documents_valid
            CHECK (format IN ('pdf', 'png', 'jpeg') AND size_bytes BETWEEN 1 AND 10485760)");

        Schema::table('enrollments', function (Blueprint $table) {
            // The original request is pruned on its own retention schedule.
            $table->unsignedBigInteger('waitlist_entry_id')->nullable()->unique();
            $table->foreignId('intake_guardian_link_id')->nullable();
            $table->foreignId('signed_document_id')->nullable()->unique()->constrained('enrollment_signed_documents')->restrictOnDelete();
            $table->foreign(['intake_guardian_link_id', 'dependent_person_id'], 'enrollments_intake_guardian_fk')
                ->references(['id', 'dependent_person_id'])->on('guardian_links')->restrictOnDelete();
        });

        $demo = self::DEMO_ORIGIN.' AND waitlist_entry_id IS NULL AND intake_guardian_link_id IS NULL AND signed_document_id IS NULL';
        $intake = <<<'SQL'
            NOT enrollment_demo AND waitlist_entry_id > 0 AND waitlist_entry_id IS NOT NULL
            AND intake_guardian_link_id IS NOT NULL AND signed_document_id IS NOT NULL AND ends_at > starts_at
            AND enrollment_request_id IS NULL AND previous_enrollment_id IS NULL AND transfer_reason IS NULL
            AND decision_reference = 'FILA-' || waitlist_entry_id::text
            SQL;
        $this->replaceConstraint("({$demo}) OR ({$intake})");
    }

    public function down(): void
    {
        if (DB::table('enrollments')->whereNotNull('waitlist_entry_id')->exists()) {
            throw new RuntimeException('Há matrículas da fila de espera registradas. Preserve os registros antes de reverter a migração.');
        }

        $this->replaceConstraint(self::DEMO_ORIGIN);
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropForeign('enrollments_intake_guardian_fk');
            $table->dropUnique(['waitlist_entry_id']);
            $table->dropUnique(['signed_document_id']);
            $table->dropConstrainedForeignId('signed_document_id');
            $table->dropColumn(['waitlist_entry_id', 'intake_guardian_link_id']);
        });
        Schema::dropIfExists('enrollment_signed_documents');
        DB::statement('ALTER TABLE unit_waitlist_entries DROP CONSTRAINT waitlist_preparation_shape');
        Schema::table('unit_waitlist_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prepared_classroom_id');
            $table->dropConstrainedForeignId('prepared_person_id');
            $table->dropColumn(['prepared_new_person', 'preparation_version']);
        });
    }

    private function replaceConstraint(string $origin): void
    {
        DB::statement('ALTER TABLE enrollments DROP CONSTRAINT enrollments_valid');
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT enrollments_valid CHECK (
            rule_version > 0 AND starts_at = approved_at AND ends_at >= starts_at AND ({$origin}))");
    }
};
