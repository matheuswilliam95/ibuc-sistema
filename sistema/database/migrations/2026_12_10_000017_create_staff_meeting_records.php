<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_occurrences', function (Blueprint $table) {
            $table->boolean('staff_registration_enabled')->default(false);
        });
        Schema::table('access_assignments', function (Blueprint $table) {
            $table->unique(['id', 'user_id'], 'staff_meeting_assignment_identity');
        });
        Schema::create('staff_participations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('occurrence_id')->constrained('calendar_occurrences')->restrictOnDelete();
            $table->foreignId('user_id');
            $table->foreignId('assignment_id');
            $table->string('source', 12);
            $table->foreignId('joined_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('joined_at');
            $table->string('status', 8)->default('unmarked');
            $table->unsignedInteger('version')->default(0);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('recorded_at')->nullable();
            $table->unique(['occurrence_id', 'user_id']);
            $table->foreign(['assignment_id', 'user_id'], 'staff_participation_assignment_fk')
                ->references(['id', 'user_id'])->on('access_assignments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE staff_participations ADD CONSTRAINT staff_participation_states CHECK (
            source IN ('invitation', 'registration') AND (source <> 'registration' OR joined_by = user_id)
            AND ((status = 'unmarked' AND version = 0 AND recorded_by IS NULL AND recorded_at IS NULL)
                OR (status IN ('present', 'absent', 'excused') AND version > 0
                    AND recorded_by IS NOT NULL AND recorded_at IS NOT NULL AND recorded_at >= joined_at)))");

        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('meeting_occurrence_id')->nullable()->constrained('calendar_occurrences')->restrictOnDelete();
            $table->index('meeting_occurrence_id');
        });
        DB::statement('ALTER TABLE announcements ADD CONSTRAINT announcement_single_calendar_source
            CHECK (meeting_occurrence_id IS NULL OR calendar_cancellation_id IS NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE announcements DROP CONSTRAINT announcement_single_calendar_source');
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('meeting_occurrence_id');
        });
        Schema::dropIfExists('staff_participations');
        Schema::table('access_assignments', fn (Blueprint $table) => $table->dropUnique('staff_meeting_assignment_identity'));
        Schema::table('calendar_occurrences', fn (Blueprint $table) => $table->dropColumn('staff_registration_enabled'));
    }
};
