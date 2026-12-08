<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_assignments', function (Blueprint $table) {
            $table->timestampTz('representation_designated_at')->nullable();
        });
        DB::statement("ALTER TABLE access_assignments ADD CONSTRAINT representation_designation_secretary
            CHECK (representation_designated_at IS NULL OR role = 'secretary')");

        Schema::table('guardian_links', function (Blueprint $table) {
            $table->string('kind', 20)->default('representative');
            $table->boolean('can_confirm')->default(false);
            $table->boolean('can_enroll')->default(false);
            $table->boolean('can_decide_image')->default(false);
            $table->boolean('can_authorize_pickup')->default(false);
            $table->boolean('can_pick_up')->default(false);
            $table->string('verification_reference', 40)->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('revocation_reference', 40)->nullable();
            $table->foreignId('sponsor_link_id')->nullable();
            $table->unique(['id', 'dependent_person_id'], 'guardian_links_id_dependent_unique');
        });
        Schema::table('guardian_links', function (Blueprint $table) {
            $table->foreign(['sponsor_link_id', 'dependent_person_id'], 'guardian_links_sponsor_dependent_fk')
                ->references(['id', 'dependent_person_id'])->on('guardian_links')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE guardian_links ADD CONSTRAINT guardian_links_kind_powers CHECK (
            (kind = 'representative' AND sponsor_link_id IS NULL)
            OR (kind IN ('emergency', 'pickup') AND sponsor_link_id IS NOT NULL AND sponsor_link_id <> id
                AND verification_reference IS NOT NULL
                AND NOT (can_view OR can_confirm OR can_enroll OR can_decide_image OR can_authorize_pickup)
                AND ((kind = 'emergency' AND NOT can_pick_up) OR (kind = 'pickup' AND can_pick_up AND ends_at IS NOT NULL))))");
        DB::statement("CREATE UNIQUE INDEX guardian_links_verified_representative_unique ON guardian_links (guardian_person_id, dependent_person_id)
            WHERE kind = 'representative' AND verification_reference IS NOT NULL AND status = 'verified' AND revoked_at IS NULL");

        Schema::create('representation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_request_id')->constrained()->restrictOnDelete();
            $table->string('dependent_code', 32);
            $table->string('status', 16)->default('pending');
            $table->foreignId('guardian_link_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('decision_reference', 40)->nullable();
            $table->timestampsTz();
            $table->index(['registration_request_id', 'id']);
        });
        DB::statement("ALTER TABLE representation_requests ADD CONSTRAINT representation_requests_review_shape CHECK (
            (status = 'pending' AND reviewed_by IS NULL AND reviewed_at IS NULL AND decision_reference IS NULL AND guardian_link_id IS NULL)
            OR (status IN ('approved', 'declined') AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND decision_reference IS NOT NULL
                AND ((status = 'approved' AND guardian_link_id IS NOT NULL) OR (status = 'declined' AND guardian_link_id IS NULL))))");
        DB::statement("CREATE UNIQUE INDEX representation_requests_pending_unique ON representation_requests (registration_request_id, dependent_code)
            WHERE status = 'pending'");

        Schema::create('representation_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('representation_request_id')->constrained()->restrictOnDelete();
            $table->string('power', 24);
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->string('opening_reference', 40);
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->string('resolution_reference', 40)->nullable();
            $table->string('outcome', 16)->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE representation_disputes ADD CONSTRAINT representation_disputes_valid CHECK (
            power IN ('review', 'view', 'confirm', 'enroll', 'image', 'authorize-pickup', 'pick-up')
            AND ((resolved_at IS NULL AND resolved_by IS NULL AND resolution_reference IS NULL AND outcome IS NULL)
                OR (resolved_at IS NOT NULL AND resolved_by IS NOT NULL AND resolution_reference IS NOT NULL AND outcome IS NOT NULL
                    AND ((power = 'review' AND outcome = 'reviewed') OR (power <> 'review' AND outcome IN ('restored', 'withdrawn'))))))");
        DB::statement('CREATE UNIQUE INDEX representation_disputes_open_unique ON representation_disputes (representation_request_id, power)
            WHERE resolved_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('representation_disputes');
        Schema::dropIfExists('representation_requests');
        DB::statement('DROP INDEX guardian_links_verified_representative_unique');
        DB::statement('ALTER TABLE guardian_links DROP CONSTRAINT guardian_links_kind_powers');
        Schema::table('guardian_links', function (Blueprint $table) {
            $table->dropForeign('guardian_links_sponsor_dependent_fk');
            $table->dropUnique('guardian_links_id_dependent_unique');
            $table->dropConstrainedForeignId('revoked_by');
            $table->dropColumn(['kind', 'can_confirm', 'can_enroll', 'can_decide_image', 'can_authorize_pickup',
                'can_pick_up', 'verification_reference', 'revocation_reference', 'sponsor_link_id']);
        });
        DB::statement('ALTER TABLE access_assignments DROP CONSTRAINT representation_designation_secretary');
        Schema::table('access_assignments', fn (Blueprint $table) => $table->dropColumn('representation_designated_at'));
    }
};
