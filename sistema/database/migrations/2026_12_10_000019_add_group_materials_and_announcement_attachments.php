<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE private_files ALTER COLUMN local_unit_id DROP NOT NULL, ALTER COLUMN classroom_id DROP NOT NULL');
        Schema::table('private_files', function (Blueprint $table) {
            $table->string('audience', 12)->default('community');
            $table->foreign('region_id')->references('id')->on('regions')->restrictOnDelete();
            $table->foreign(['local_unit_id', 'region_id'], 'private_files_unit_scope_fk')
                ->references(['id', 'region_id'])->on('local_units')->restrictOnDelete();
            $table->unique(['id', 'region_id', 'format'], 'private_files_attachment_identity');
        });
        DB::statement("ALTER TABLE private_files ADD CONSTRAINT private_files_publication_scope CHECK (
            (classroom_id IS NULL OR local_unit_id IS NOT NULL)
            AND audience IN ('community', 'staff', 'families')
            AND (format = 'pdf' OR (classroom_id IS NOT NULL AND audience = 'community'))
        )");
        DB::statement('CREATE INDEX private_files_available_region_idx ON private_files (region_id, local_unit_id, classroom_id) WHERE withdrawn_at IS NULL');

        Schema::table('announcement_versions', function (Blueprint $table) {
            $table->string('kind', 12)->default('notice');
        });
        DB::statement("ALTER TABLE announcement_versions ADD CONSTRAINT announcement_versions_kind_check CHECK (kind IN ('notice', 'guidance'))");

        Schema::create('announcement_version_files', function (Blueprint $table) {
            $table->foreignId('version_id');
            $table->foreignId('private_file_id');
            $table->foreignId('region_id');
            $table->string('format', 4)->default('pdf');
            $table->primary(['version_id', 'private_file_id']);
            $table->foreign(['version_id', 'region_id'], 'announcement_version_files_version_fk')
                ->references(['id', 'region_id'])->on('announcement_versions')->restrictOnDelete();
            $table->foreign(['private_file_id', 'region_id', 'format'], 'announcement_version_files_file_fk')
                ->references(['id', 'region_id', 'format'])->on('private_files')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE announcement_version_files ADD CONSTRAINT announcement_version_files_pdf CHECK (format = 'pdf')");
    }

    public function down(): void
    {
        if (DB::table('private_files')->whereNull('classroom_id')->orWhere('audience', '<>', 'community')->exists()) {
            throw new RuntimeException('O esquema anterior não representa os escopos e públicos destes arquivos.');
        }

        Schema::dropIfExists('announcement_version_files');
        Schema::table('announcement_versions', fn (Blueprint $table) => $table->dropColumn('kind'));
        DB::statement('DROP INDEX private_files_available_region_idx');
        DB::statement('ALTER TABLE private_files DROP CONSTRAINT private_files_publication_scope');
        Schema::table('private_files', function (Blueprint $table) {
            $table->dropForeign(['region_id']);
            $table->dropForeign('private_files_unit_scope_fk');
            $table->dropUnique('private_files_attachment_identity');
            $table->dropColumn('audience');
        });
        DB::statement('ALTER TABLE private_files ALTER COLUMN local_unit_id SET NOT NULL, ALTER COLUMN classroom_id SET NOT NULL');
    }
};
