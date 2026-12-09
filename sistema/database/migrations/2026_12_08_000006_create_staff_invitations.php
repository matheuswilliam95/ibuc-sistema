<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE account_links DROP CONSTRAINT account_links_purpose_shape');
        DB::statement("ALTER TABLE account_links ADD CONSTRAINT account_links_purpose_shape CHECK (
            (purpose IN ('invite', 'staff') AND local_unit_id IS NOT NULL AND issued_by IS NOT NULL AND user_id IS NULL)
            OR (purpose IN ('verify', 'reset') AND local_unit_id IS NULL AND issued_by IS NULL AND user_id IS NOT NULL))");
        Schema::create('staff_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_link_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('issuer_assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->foreignId('assignment_id')->nullable()->unique()->constrained('access_assignments')->restrictOnDelete();
            $table->foreignId('replaces_assignment_id')->nullable()->constrained('access_assignments')->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('role', 40);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->uuid('request_key')->unique();
            $table->char('request_fingerprint', 64);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE staff_invitations ADD CONSTRAINT staff_invitations_valid CHECK (
            ((role IN ('local_director', 'secretary') AND classroom_id IS NULL)
                OR (role IN ('coordinator', 'teacher', 'assistant') AND classroom_id IS NOT NULL))
            AND (ends_at IS NULL OR ends_at > starts_at)
            AND (replaces_assignment_id IS NULL OR ends_at IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement("UPDATE access_assignments SET status = 'revoked', revoked_by = requested_by, revoked_at = now(), updated_at = now()
            WHERE id IN (SELECT assignment_id FROM staff_invitations) AND status <> 'revoked'");
        Schema::dropIfExists('staff_invitations');
        DB::statement("DELETE FROM account_links WHERE purpose = 'staff'");
        DB::statement('ALTER TABLE account_links DROP CONSTRAINT account_links_purpose_shape');
        DB::statement("ALTER TABLE account_links ADD CONSTRAINT account_links_purpose_shape CHECK (
            (purpose = 'invite' AND local_unit_id IS NOT NULL AND issued_by IS NOT NULL AND user_id IS NULL)
            OR (purpose IN ('verify', 'reset') AND local_unit_id IS NULL AND issued_by IS NULL AND user_id IS NOT NULL))");
    }
};
