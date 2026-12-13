<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_links', function (Blueprint $table) {
            $table->timestampTz('assisted_issued_at')->nullable();
        });
        DB::statement('ALTER TABLE account_links DROP CONSTRAINT account_links_purpose_shape');
        DB::statement("ALTER TABLE account_links ADD CONSTRAINT account_links_purpose_shape CHECK (
            (purpose IN ('invite', 'staff') AND local_unit_id IS NOT NULL AND issued_by IS NOT NULL AND user_id IS NULL)
            OR (purpose IN ('verify', 'reset') AND local_unit_id IS NULL AND issued_by IS NULL AND user_id IS NOT NULL)
            OR (purpose = 'leadership' AND local_unit_id IS NULL AND issued_by IS NOT NULL AND user_id IS NOT NULL))");

        Schema::table('access_assignments', function (Blueprint $table) {
            $table->foreignId('leadership_link_id')->nullable()->unique()->constrained('account_links')->restrictOnDelete();
            $table->boolean('initial_approver')->default(false);
        });
        DB::statement("ALTER TABLE access_assignments ADD CONSTRAINT leadership_assignment_shape CHECK (
            (NOT initial_approver OR role = 'global_admin')
            AND (leadership_link_id IS NULL OR role IN ('global_admin', 'regional_director')))");
        DB::statement("CREATE UNIQUE INDEX assignments_one_initial_approver ON access_assignments (initial_approver)
            WHERE initial_approver AND (status = 'pending' OR approved_at IS NOT NULL)");
    }

    public function down(): void
    {
        if (DB::table('account_links')->where('purpose', 'leadership')->orWhereNotNull('assisted_issued_at')->exists()
            || DB::table('access_assignments')->where('initial_approver', true)->exists()) {
            throw new RuntimeException('A reversão exige preservar os convites e o histórico da direção.');
        }
        DB::statement('DROP INDEX assignments_one_initial_approver');
        DB::statement('ALTER TABLE access_assignments DROP CONSTRAINT leadership_assignment_shape');
        Schema::table('access_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leadership_link_id');
            $table->dropColumn('initial_approver');
        });
        DB::statement('ALTER TABLE account_links DROP CONSTRAINT account_links_purpose_shape');
        DB::statement("ALTER TABLE account_links ADD CONSTRAINT account_links_purpose_shape CHECK (
            (purpose IN ('invite', 'staff') AND local_unit_id IS NOT NULL AND issued_by IS NOT NULL AND user_id IS NULL)
            OR (purpose IN ('verify', 'reset') AND local_unit_id IS NULL AND issued_by IS NULL AND user_id IS NOT NULL))");
        Schema::table('account_links', fn (Blueprint $table) => $table->dropColumn('assisted_issued_at'));
    }
};
