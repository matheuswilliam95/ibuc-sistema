<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('auth_version')->default(0);
            $table->text('mfa_secret')->nullable();
            $table->timestampTz('mfa_confirmed_at')->nullable();
            $table->unsignedBigInteger('mfa_last_step')->nullable();
            $table->jsonb('mfa_recovery_hashes')->nullable();
        });
        Schema::create('account_links', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 12);
            $table->char('digest', 64)->unique();
            $table->string('recipient', 254);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('local_unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['recipient', 'purpose', 'expires_at']);
            $table->index(['local_unit_id', 'purpose']);
        });
        DB::statement("ALTER TABLE account_links ADD CONSTRAINT account_links_purpose_shape CHECK (
            (purpose = 'invite' AND local_unit_id IS NOT NULL AND issued_by IS NOT NULL AND user_id IS NULL)
            OR (purpose IN ('verify', 'reset') AND local_unit_id IS NULL AND issued_by IS NULL AND user_id IS NOT NULL))");
        Schema::create('registration_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('invitation_id')->unique()->constrained('account_links')->restrictOnDelete();
            $table->timestampsTz();
        });
        Schema::create('account_demo_mail', function (Blueprint $table) {
            $table->foreignId('link_id')->primary()->constrained('account_links')->cascadeOnDelete();
            $table->text('ciphertext');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_demo_mail');
        Schema::dropIfExists('registration_requests');
        Schema::dropIfExists('account_links');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'auth_version', 'mfa_secret', 'mfa_confirmed_at', 'mfa_last_step', 'mfa_recovery_hashes',
        ]));
    }
};
