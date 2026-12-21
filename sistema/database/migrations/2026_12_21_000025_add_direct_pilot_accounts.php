<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('pilot_provisioned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('pilot_region_id')->nullable()->constrained('regions')->restrictOnDelete();
            $table->foreignId('pilot_local_unit_id')->nullable()->constrained('local_units')->restrictOnDelete();
            $table->string('pending_email', 254)->nullable();
            $table->index(['pilot_region_id', 'pilot_local_unit_id']);
        });
        Schema::table('access_assignments', function (Blueprint $table): void {
            $table->boolean('pilot_grant')->default(false);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('pilot_provisioned_by')->exists() ||
            DB::table('access_assignments')->where('pilot_grant', true)->exists()) {
            throw new RuntimeException('Preserve as contas e o histórico de atribuições do piloto antes da reversão.');
        }
        Schema::table('access_assignments', fn (Blueprint $table) => $table->dropColumn('pilot_grant'));
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['pilot_region_id', 'pilot_local_unit_id']);
            $table->dropConstrainedForeignId('pilot_provisioned_by');
            $table->dropConstrainedForeignId('pilot_region_id');
            $table->dropConstrainedForeignId('pilot_local_unit_id');
            $table->dropColumn('pending_email');
        });
    }
};
