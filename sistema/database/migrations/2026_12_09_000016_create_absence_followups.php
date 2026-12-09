<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_list_id')->unique();
            $table->foreignId('occurrence_id');
            $table->foreignId('classroom_id');
            $table->foreignId('module_offering_id');
            $table->unsignedSmallInteger('number');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->timestampTz('recorded_at');
            $table->unique(['classroom_id', 'number']);
            $table->foreign(['attendance_list_id', 'occurrence_id', 'classroom_id'], 'attendance_lesson_list_fk')
                ->references(['id', 'occurrence_id', 'classroom_id'])->on('attendance_lists')->restrictOnDelete();
            $table->foreign(['classroom_id', 'module_offering_id'], 'attendance_lesson_offering_fk')
                ->references(['id', 'module_offering_id'])->on('classrooms')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE attendance_lessons ADD CONSTRAINT attendance_lesson_number CHECK (number BETWEEN 1 AND 1000)');

        Schema::create('absence_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_list_id')->constrained('attendance_lessons', 'attendance_list_id')->restrictOnDelete();
            $table->foreignId('attendance_mark_id')->unique();
            $table->timestampTz('opened_at');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->index(['attendance_list_id', 'id']);
            $table->foreign(['attendance_list_id', 'attendance_mark_id'], 'absence_contact_member_fk')
                ->references(['attendance_list_id', 'attendance_mark_id'])->on('attendance_list_members')->restrictOnDelete();
        });

        Schema::create('absence_contact_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('absence_contact_id')->constrained()->restrictOnDelete();
            $table->uuid('request_key')->unique();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->timestampTz('recorded_at');
            $table->string('outcome', 16);
            $table->text('note')->nullable();
            $table->date('next_contact_on')->nullable();
            $table->index(['absence_contact_id', 'id']);
        });
        DB::statement("ALTER TABLE absence_contact_attempts ADD CONSTRAINT absence_contact_attempt_outcome CHECK (
            outcome IN ('no_answer', 'follow_up', 'completed')
            AND (outcome <> 'completed' OR next_contact_on IS NULL)
            AND (outcome <> 'follow_up' OR next_contact_on IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('absence_contact_attempts');
        Schema::dropIfExists('absence_contacts');
        Schema::dropIfExists('attendance_lessons');
    }
};
