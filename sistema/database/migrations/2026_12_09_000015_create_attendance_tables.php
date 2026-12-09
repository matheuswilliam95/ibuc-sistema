<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->unique(['id', 'dependent_person_id', 'classroom_id'], 'enrollments_attendance_identity');
        });
        Schema::create('attendance_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('occurrence_id')->constrained('calendar_occurrences')->restrictOnDelete();
            $table->foreignId('classroom_id')->constrained()->restrictOnDelete();
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('generated_at');
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->unique(['occurrence_id', 'classroom_id']);
            $table->unique(['id', 'occurrence_id', 'classroom_id']);
        });
        DB::statement('ALTER TABLE attendance_lists ADD CONSTRAINT attendance_lists_closure
            CHECK ((closed_by IS NULL) = (closed_at IS NULL) AND (closed_at IS NULL OR closed_at >= generated_at))');

        Schema::create('attendance_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('occurrence_id')->constrained('calendar_occurrences')->restrictOnDelete();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->string('status', 8)->default('unmarked');
            $table->unsignedInteger('version')->default(0);
            $table->foreignId('marked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('marked_at')->nullable();
            $table->unique(['occurrence_id', 'person_id']);
            $table->unique(['id', 'occurrence_id', 'person_id']);
            $table->index(['person_id', 'occurrence_id']);
        });
        DB::statement("ALTER TABLE attendance_marks ADD CONSTRAINT attendance_marks_state CHECK (
            status IN ('unmarked', 'present', 'absent', 'excused') AND version >= 0
            AND ((status = 'unmarked' AND marked_at IS NULL AND marked_by IS NULL)
                OR (status <> 'unmarked' AND marked_at IS NOT NULL AND marked_by IS NOT NULL AND version > 0)))");

        Schema::create('attendance_list_members', function (Blueprint $table) {
            $table->foreignId('attendance_list_id');
            $table->foreignId('attendance_mark_id');
            $table->foreignId('occurrence_id');
            $table->foreignId('classroom_id');
            $table->foreignId('person_id');
            $table->foreignId('enrollment_id');
            $table->primary(['attendance_list_id', 'attendance_mark_id']);
            $table->index('attendance_mark_id');
            $table->foreign(['attendance_list_id', 'occurrence_id', 'classroom_id'], 'attendance_member_list_fk')
                ->references(['id', 'occurrence_id', 'classroom_id'])->on('attendance_lists')->restrictOnDelete();
            $table->foreign(['attendance_mark_id', 'occurrence_id', 'person_id'], 'attendance_member_mark_fk')
                ->references(['id', 'occurrence_id', 'person_id'])->on('attendance_marks')->restrictOnDelete();
            $table->foreign(['enrollment_id', 'person_id', 'classroom_id'], 'attendance_member_enrollment_fk')
                ->references(['id', 'dependent_person_id', 'classroom_id'])->on('enrollments')->restrictOnDelete();
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->foreignId('attendance_list_id');
            $table->foreignId('attendance_mark_id');
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->timestampTz('corrected_at');
            $table->unsignedInteger('previous_version');
            $table->string('previous_status', 8);
            $table->string('status', 8);
            $table->text('reason');
            $table->index(['attendance_list_id', 'id']);
            $table->unique(['attendance_mark_id', 'previous_version']);
            $table->foreign(['attendance_list_id', 'attendance_mark_id'], 'attendance_correction_member_fk')
                ->references(['attendance_list_id', 'attendance_mark_id'])->on('attendance_list_members')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE attendance_corrections ADD CONSTRAINT attendance_corrections_state CHECK (
            previous_version > 0 AND previous_status IN ('present', 'absent', 'excused') AND status IN ('present', 'absent', 'excused')
            AND status <> previous_status AND char_length(reason) > 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendance_list_members');
        Schema::dropIfExists('attendance_marks');
        Schema::dropIfExists('attendance_lists');
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropUnique('enrollments_attendance_identity'));
    }
};
