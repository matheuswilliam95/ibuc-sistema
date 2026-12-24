<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('levels', function (Blueprint $table) {
            $table->foreignId('parent_level_id')->nullable();
            $table->foreignId('local_unit_id')->nullable();
            $table->foreign(['parent_level_id', 'curriculum_edition_id', 'region_id'], 'levels_parent_scope_fk')
                ->references(['id', 'curriculum_edition_id', 'region_id'])->on('levels')->restrictOnDelete();
            $table->foreign(['local_unit_id', 'region_id'], 'levels_unit_scope_fk')
                ->references(['id', 'region_id'])->on('local_units')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE levels
                DROP CONSTRAINT levels_curriculum_edition_id_code_unique,
                DROP CONSTRAINT levels_curriculum_edition_id_position_unique,
                DROP CONSTRAINT levels_no_age_overlap,
                DROP CONSTRAINT levels_valid_identity,
                ADD CONSTRAINT levels_sublevel_placement CHECK (
                    (parent_level_id IS NULL AND local_unit_id IS NULL)
                    OR (parent_level_id <> id AND local_unit_id IS NOT NULL AND parent_level_id IS NOT NULL)
                ),
                ADD CONSTRAINT levels_valid_identity CHECK (
                    length(btrim(name)) BETWEEN 2 AND 120 AND (
                        (parent_level_id IS NULL AND code ~ '^[A-Z0-9][A-Z0-9_-]{1,39}$')
                        OR (parent_level_id IS NOT NULL AND code ~ '^[A-Z0-9][A-Z0-9._-]{1,39}$')
                    )
                ),
                ADD CONSTRAINT levels_no_age_overlap EXCLUDE USING gist (
                    int8range(curriculum_edition_id, curriculum_edition_id, '[]') WITH &&,
                    int4range(min_age::int, max_age::int, '[]') WITH &&
                ) WHERE (parent_level_id IS NULL),
                ADD CONSTRAINT levels_no_sublevel_age_overlap EXCLUDE USING gist (
                    int8range(parent_level_id, parent_level_id, '[]') WITH &&,
                    int8range(local_unit_id, local_unit_id, '[]') WITH &&,
                    int4range(min_age::int, max_age::int, '[]') WITH &&
                ) WHERE (parent_level_id IS NOT NULL);

            CREATE UNIQUE INDEX levels_edition_root_code_unique
                ON levels (curriculum_edition_id, code) WHERE parent_level_id IS NULL;
            CREATE UNIQUE INDEX levels_edition_root_position_unique
                ON levels (curriculum_edition_id, position) WHERE parent_level_id IS NULL;
            CREATE UNIQUE INDEX levels_edition_unit_sublevel_code_unique
                ON levels (curriculum_edition_id, local_unit_id, code) WHERE parent_level_id IS NOT NULL;
            CREATE UNIQUE INDEX levels_parent_unit_sublevel_position_unique
                ON levels (parent_level_id, local_unit_id, position) WHERE parent_level_id IS NOT NULL;

            CREATE FUNCTION ibuc_check_sublevel() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                main levels%ROWTYPE;
            BEGIN
                IF TG_OP = 'UPDATE' AND (NEW.parent_level_id, NEW.local_unit_id)
                    IS DISTINCT FROM (OLD.parent_level_id, OLD.local_unit_id) THEN
                    RAISE EXCEPTION 'levels_sublevel_placement_immutable' USING ERRCODE = '23514';
                END IF;

                IF NEW.parent_level_id IS NULL THEN
                    IF TG_OP = 'UPDATE' AND EXISTS (
                        SELECT 1 FROM levels WHERE parent_level_id = NEW.id
                            AND (min_age < NEW.min_age OR max_age > NEW.max_age)
                    ) THEN
                        RAISE EXCEPTION 'levels_parent_age_contains_sublevels' USING ERRCODE = '23514';
                    END IF;
                    RETURN NEW;
                END IF;

                SELECT * INTO main FROM levels WHERE id = NEW.parent_level_id
                    AND region_id = NEW.region_id AND curriculum_edition_id = NEW.curriculum_edition_id FOR UPDATE;
                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;
                IF main.parent_level_id IS NOT NULL THEN
                    RAISE EXCEPTION 'levels_parent_must_be_main_level' USING ERRCODE = '23514';
                END IF;
                IF NEW.min_age < main.min_age OR NEW.max_age > main.max_age THEN
                    RAISE EXCEPTION 'levels_sublevel_age_within_parent' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER levels_check_sublevel BEFORE INSERT OR UPDATE OF parent_level_id, local_unit_id, min_age, max_age
                ON levels FOR EACH ROW EXECUTE FUNCTION ibuc_check_sublevel();

            CREATE FUNCTION ibuc_check_level_unit() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM levels WHERE id = NEW.level_id AND local_unit_id IS NOT NULL
                    AND local_unit_id <> NEW.local_unit_id) THEN
                    RAISE EXCEPTION 'levels_sublevel_unit_mismatch' USING ERRCODE = '23503';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER classrooms_check_level_unit BEFORE INSERT OR UPDATE OF level_id, local_unit_id
                ON classrooms FOR EACH ROW EXECUTE FUNCTION ibuc_check_level_unit();
            CREATE TRIGGER responsibilities_check_level_unit BEFORE INSERT OR UPDATE OF level_id, local_unit_id
                ON unit_responsibilities FOR EACH ROW EXECUTE FUNCTION ibuc_check_level_unit();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('levels')->whereNotNull('parent_level_id')->exists()) {
            throw new RuntimeException('O esquema anterior não comporta os subníveis cadastrados. Preserve esses registros antes de reverter.');
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER classrooms_check_level_unit ON classrooms;
            DROP TRIGGER responsibilities_check_level_unit ON unit_responsibilities;
            DROP FUNCTION ibuc_check_level_unit();
            DROP TRIGGER levels_check_sublevel ON levels;
            DROP FUNCTION ibuc_check_sublevel();
            DROP INDEX levels_edition_root_code_unique, levels_edition_root_position_unique,
                levels_edition_unit_sublevel_code_unique, levels_parent_unit_sublevel_position_unique;
            ALTER TABLE levels DROP CONSTRAINT levels_no_age_overlap,
                DROP CONSTRAINT levels_no_sublevel_age_overlap, DROP CONSTRAINT levels_sublevel_placement,
                DROP CONSTRAINT levels_valid_identity, DROP CONSTRAINT levels_parent_scope_fk,
                DROP CONSTRAINT levels_unit_scope_fk;
            ALTER TABLE levels DROP COLUMN parent_level_id, DROP COLUMN local_unit_id,
                ADD CONSTRAINT levels_curriculum_edition_id_code_unique UNIQUE (curriculum_edition_id, code),
                ADD CONSTRAINT levels_curriculum_edition_id_position_unique UNIQUE (curriculum_edition_id, position),
                ADD CONSTRAINT levels_valid_identity CHECK (code ~ '^[A-Z0-9][A-Z0-9_-]{1,39}$' AND length(btrim(name)) BETWEEN 2 AND 120),
                ADD CONSTRAINT levels_no_age_overlap EXCLUDE USING gist (int8range(curriculum_edition_id, curriculum_edition_id, '[]') WITH &&,
                    int4range(min_age::int, max_age::int, '[]') WITH &&);
            SQL);
    }
};
