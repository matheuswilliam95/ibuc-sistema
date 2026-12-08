<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('local_unit_id')->constrained()->restrictOnDelete();
            $table->text('birth_date')->nullable();
            $table->text('city')->nullable();
            $table->text('state')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['person_id', 'local_unit_id']);
            $table->unique(['id', 'person_id'], 'student_profile_person_key');
        });
        Schema::create('student_guardian_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_profile_id');
            $table->foreignId('person_id');
            $table->foreignId('guardian_link_id');
            $table->text('phone')->nullable();
            $table->timestampsTz();
            $table->foreign(['student_profile_id', 'person_id'], 'student_contacts_profile_fk')
                ->references(['id', 'person_id'])->on('student_profiles')->restrictOnDelete();
            $table->foreign(['guardian_link_id', 'person_id'], 'student_contacts_guardian_fk')
                ->references(['id', 'dependent_person_id'])->on('guardian_links')->restrictOnDelete();
            $table->unique(['student_profile_id', 'guardian_link_id'], 'student_contacts_link_unique');
        });
        Schema::create('collaborator_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_assignment_id')->unique()->constrained()->restrictOnDelete();
            $table->text('preferred_name')->nullable();
            $table->text('phone')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collaborator_profiles');
        Schema::dropIfExists('student_guardian_contacts');
        Schema::dropIfExists('student_profiles');
    }
};
