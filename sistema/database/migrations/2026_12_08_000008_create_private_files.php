<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('private_files', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->uuid('upload_key');
            $table->foreignId('region_id');
            $table->foreignId('local_unit_id');
            $table->foreignId('classroom_id');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 120);
            $table->string('format', 4);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestampTz('created_at');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'private_files_classroom_scope_fk')
                ->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
            $table->unique(['uploaded_by', 'upload_key']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE private_files ADD CONSTRAINT private_files_metadata_check CHECK (
                format IN ('pdf', 'png', 'jpeg')
                AND size_bytes BETWEEN 1 AND 10485760
                AND sha256 ~ '^[0-9a-f]{64}$'
                AND ((withdrawn_at IS NULL AND withdrawn_by IS NULL)
                    OR (withdrawn_at IS NOT NULL AND withdrawn_at >= created_at AND withdrawn_by IS NOT NULL))
            )
            SQL);
        DB::statement('CREATE INDEX private_files_available_scope_idx ON private_files (classroom_id, id DESC) WHERE withdrawn_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('private_files');
    }
};
