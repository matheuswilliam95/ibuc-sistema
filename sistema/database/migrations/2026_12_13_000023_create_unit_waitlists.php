<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_waitlists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('local_unit_id')->unique()->constrained()->restrictOnDelete();
            $table->char('public_token', 32)->unique();
            $table->string('controller_name', 160)->nullable();
            $table->string('privacy_email', 254)->nullable();
            $table->unsignedSmallInteger('retention_days')->default(90);
            $table->unsignedInteger('notice_version')->default(1);
            $table->boolean('is_open')->default(false);
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE unit_waitlists ADD CONSTRAINT unit_waitlists_notice CHECK (
            retention_days BETWEEN 1 AND 365 AND notice_version > 0
            AND (NOT is_open OR (controller_name IS NOT NULL AND privacy_email IS NOT NULL))
        )');

        Schema::create('unit_waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_waitlist_id')->constrained()->restrictOnDelete();
            $table->char('deduplication_key', 64);
            $table->text('details');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('expires_at', 6)->index();
            $table->unique(['unit_waitlist_id', 'deduplication_key']);
            $table->index(['unit_waitlist_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_waitlist_entries');
        Schema::dropIfExists('unit_waitlists');
    }
};
