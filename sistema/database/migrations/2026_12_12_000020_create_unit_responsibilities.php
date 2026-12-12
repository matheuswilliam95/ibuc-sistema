<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_responsibilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->foreignId('local_unit_id');
            $table->smallInteger('area');
            $table->foreignId('curriculum_edition_id')->nullable();
            $table->foreignId('level_id')->nullable();
            $table->bigInteger('level_key')->storedAs('coalesce(level_id, 0)');
            $table->smallInteger('member_count');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->string('decision_reference', 250)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->string('end_reason', 250)->nullable();
            $table->foreignId('previous_id')->nullable();
            $table->uuid('request_key')->unique();
            $table->char('request_fingerprint', 64);
            $table->timestampsTz();
            $table->foreign(['local_unit_id', 'region_id'])->references(['id', 'region_id'])->on('local_units')->restrictOnDelete();
            $table->foreign(['level_id', 'curriculum_edition_id', 'region_id'], 'responsibility_level_scope_fk')
                ->references(['id', 'curriculum_edition_id', 'region_id'])->on('levels')->restrictOnDelete();
            $table->unique(['id', 'local_unit_id', 'region_id'], 'responsibility_unit_key');
            $table->unique(['id', 'local_unit_id', 'region_id', 'area'], 'responsibility_unit_area_key');
            $table->unique(['id', 'area', 'level_key'], 'responsibility_area_level_key');
            $table->foreign(['previous_id', 'local_unit_id', 'region_id'], 'responsibility_previous_fk')
                ->references(['id', 'local_unit_id', 'region_id'])->on('unit_responsibilities')->restrictOnDelete();
            $table->unique(['id', 'local_unit_id', 'area', 'level_key', 'member_count'], 'responsibility_members_key');
            $table->index(['local_unit_id', 'area', 'level_id', 'starts_at', 'ends_at'], 'unit_responsibilities_by_area');
        });
        DB::statement('ALTER TABLE unit_responsibilities ADD CONSTRAINT responsibility_shape CHECK (
            area BETWEEN 1 AND 12 AND member_count IN (1, 2)
            AND ((area = 12 AND level_id IS NOT NULL AND curriculum_edition_id IS NOT NULL)
                OR (area <> 12 AND level_id IS NULL AND curriculum_edition_id IS NULL))
            AND (ends_at IS NULL OR starts_at < ends_at)
            AND ((approved_at IS NULL AND approved_by IS NULL AND decision_reference IS NULL)
                OR (approved_at IS NOT NULL AND approved_by IS NOT NULL AND decision_reference IS NOT NULL))
            AND ((ended_at IS NULL AND ended_by IS NULL AND end_reason IS NULL)
                OR (ended_at IS NOT NULL AND ended_by IS NOT NULL AND end_reason IS NOT NULL)))');

        Schema::create('unit_responsibility_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_responsibility_id');
            $table->foreignId('local_unit_id');
            $table->smallInteger('area');
            $table->bigInteger('level_key');
            $table->smallInteger('member_count');
            $table->smallInteger('position');
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestampsTz();
            $table->foreign(['unit_responsibility_id', 'local_unit_id', 'area', 'level_key', 'member_count'], 'responsibility_member_placement_fk')
                ->references(['id', 'local_unit_id', 'area', 'level_key', 'member_count'])->on('unit_responsibilities')->restrictOnDelete();
            $table->unique(['unit_responsibility_id', 'position'], 'responsibility_member_position_key');
            $table->unique(['unit_responsibility_id', 'user_id'], 'responsibility_member_user_key');
            $table->unique(['id', 'user_id', 'local_unit_id'], 'responsibility_member_account_key');
            $table->index(['user_id', 'unit_responsibility_id']);
        });
        DB::statement('ALTER TABLE unit_responsibility_members ADD COLUMN duty_period tstzrange');
        DB::statement('ALTER TABLE unit_responsibility_members ADD CONSTRAINT responsibility_member_position CHECK (
            position BETWEEN 1 AND member_count AND (duty_period IS NULL OR user_id IS NOT NULL))');
        // Point ranges keep the exclusion constraint on built-in GiST operators.
        DB::statement("ALTER TABLE unit_responsibility_members ADD CONSTRAINT responsibility_member_period_exclusion
            EXCLUDE USING gist (int8range(user_id, user_id, '[]') WITH &&,
                int8range(local_unit_id, local_unit_id, '[]') WITH &&,
                int4range(area, area, '[]') WITH &&, int8range(level_key, level_key, '[]') WITH &&,
                duty_period WITH &&) WHERE (duty_period IS NOT NULL)");

        Schema::table('classrooms', function (Blueprint $table) {
            $table->unique(['id', 'level_id'], 'classrooms_responsibility_level_key');
        });
        Schema::create('unit_responsibility_classrooms', function (Blueprint $table) {
            $table->foreignId('unit_responsibility_id');
            $table->foreignId('classroom_id');
            $table->foreignId('region_id');
            $table->foreignId('local_unit_id');
            $table->smallInteger('area');
            $table->foreignId('level_id')->nullable();
            $table->primary(['unit_responsibility_id', 'classroom_id']);
            $table->foreign(['unit_responsibility_id', 'local_unit_id', 'region_id', 'area'], 'responsibility_classroom_unit_fk')
                ->references(['id', 'local_unit_id', 'region_id', 'area'])->on('unit_responsibilities')->restrictOnDelete();
            $table->foreign(['unit_responsibility_id', 'area', 'level_id'], 'responsibility_classroom_designation_level_fk')
                ->references(['id', 'area', 'level_key'])->on('unit_responsibilities')->restrictOnDelete();
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'responsibility_classroom_scope_fk')
                ->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
            $table->foreign(['classroom_id', 'level_id'], 'responsibility_classroom_level_fk')
                ->references(['id', 'level_id'])->on('classrooms')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE unit_responsibility_classrooms ADD CONSTRAINT responsibility_classroom_shape
            CHECK ((area = 11 AND level_id IS NULL) OR (area = 12 AND level_id IS NOT NULL))');

        Schema::table('access_assignments', function (Blueprint $table) {
            $table->foreignId('unit_responsibility_member_id')->nullable()->index('assignments_responsibility_member_idx');
            $table->foreign(['unit_responsibility_member_id', 'user_id', 'local_unit_id'], 'assignment_responsibility_member_fk')
                ->references(['id', 'user_id', 'local_unit_id'])->on('unit_responsibility_members')->restrictOnDelete();
        });
        $this->assignmentRoles(true);

        Schema::table('staff_invitations', function (Blueprint $table) {
            $table->foreignId('unit_responsibility_member_id')->nullable()->constrained('unit_responsibility_members', indexName: 'staff_responsibility_member_fk')->restrictOnDelete();
            $table->index(['unit_responsibility_member_id', 'id'], 'staff_responsibility_member_latest_idx');
        });
        $this->invitationRoles(true);
    }

    public function down(): void
    {
        DB::statement('UPDATE account_links SET revoked_at = now() WHERE revoked_at IS NULL AND consumed_at IS NULL
            AND id IN (SELECT account_link_id FROM staff_invitations WHERE unit_responsibility_member_id IS NOT NULL)');
        DB::table('staff_invitations')->whereNotNull('unit_responsibility_member_id')->delete();
        $this->invitationRoles(false);
        Schema::table('staff_invitations', function (Blueprint $table) {
            $table->dropForeign('staff_responsibility_member_fk');
            $table->dropColumn('unit_responsibility_member_id');
        });

        DB::table('access_assignments')->where('role', 'unit_team')->delete();
        DB::statement("UPDATE access_assignments SET status = 'revoked', revoked_by = requested_by, revoked_at = now()
            WHERE unit_responsibility_member_id IS NOT NULL AND status <> 'revoked'");
        $this->assignmentRoles(false);
        Schema::table('access_assignments', function (Blueprint $table) {
            $table->dropForeign('assignment_responsibility_member_fk');
            $table->dropColumn('unit_responsibility_member_id');
        });
        Schema::dropIfExists('unit_responsibility_classrooms');
        DB::statement('ALTER TABLE classrooms DROP CONSTRAINT IF EXISTS classrooms_responsibility_level_key');
        Schema::dropIfExists('unit_responsibility_members');
        Schema::dropIfExists('unit_responsibilities');
    }

    private function assignmentRoles(bool $withTeam): void
    {
        $team = $withTeam ? "OR (role = 'unit_team' AND scope = 'unit' AND unit_responsibility_member_id IS NOT NULL)" : '';
        $member = $withTeam ? "AND (unit_responsibility_member_id IS NULL OR scope IN ('unit', 'classroom'))" : '';
        DB::statement('ALTER TABLE access_assignments DROP CONSTRAINT assignments_role_scope');
        DB::statement("ALTER TABLE access_assignments ADD CONSTRAINT assignments_role_scope CHECK ((
            (role = 'global_admin' AND scope = 'global') OR
            (role = 'regional_director' AND scope = 'region') OR
            (role IN ('local_director', 'secretary') AND scope = 'unit') OR
            (role IN ('coordinator', 'teacher', 'assistant') AND scope = 'classroom')
            $team) $member)");
    }

    private function invitationRoles(bool $withTeam): void
    {
        $ordinary = $withTeam ? 'AND unit_responsibility_member_id IS NULL' : '';
        $team = $withTeam ? "OR (role = 'unit_team' AND unit_responsibility_member_id IS NOT NULL
            AND classroom_id IS NULL AND replaces_assignment_id IS NULL)" : '';
        DB::statement('ALTER TABLE staff_invitations DROP CONSTRAINT staff_invitations_valid');
        DB::statement("ALTER TABLE staff_invitations ADD CONSTRAINT staff_invitations_valid CHECK (
            ((((role IN ('local_director', 'secretary') AND classroom_id IS NULL)
                OR (role IN ('coordinator', 'teacher', 'assistant') AND classroom_id IS NOT NULL)) $ordinary) $team)
            AND (ends_at IS NULL OR ends_at > starts_at)
            AND (replaces_assignment_id IS NULL OR ends_at IS NOT NULL))");
    }
};
