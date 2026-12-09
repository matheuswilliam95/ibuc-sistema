<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcement_versions', function (Blueprint $table) {
            $table->boolean('requires_acknowledgement')->default(false);
            $table->uuid('publication_key')->nullable()->unique();
        });
        DB::statement('UPDATE announcement_versions v SET publication_key = a.public_id
            FROM announcements a WHERE a.id = v.announcement_id AND v.number = 1');
        DB::statement('UPDATE announcement_versions SET publication_key = gen_random_uuid() WHERE publication_key IS NULL');
        DB::statement('ALTER TABLE announcement_versions ALTER COLUMN publication_key SET NOT NULL');

        Schema::create('acknowledgement_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('announcement_versions')->restrictOnDelete();
            $table->foreignId('dependent_person_id')->nullable()->constrained('people')->restrictOnDelete();
            $table->foreignId('staff_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unique(['version_id', 'dependent_person_id'], 'acknowledgement_by_dependent');
            $table->unique(['version_id', 'staff_user_id'], 'acknowledgement_by_staff');
        });
        DB::statement('ALTER TABLE acknowledgement_obligations ADD CONSTRAINT acknowledgement_subject
            CHECK (num_nonnulls(dependent_person_id, staff_user_id) = 1)');

        Schema::create('acknowledgement_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obligation_id')->constrained('acknowledgement_obligations')->restrictOnDelete();
            $table->foreignId('delivery_id')->constrained('announcement_deliveries')->restrictOnDelete();
            $table->foreignId('guardian_link_id')->nullable()->constrained('guardian_links')->restrictOnDelete();
            $table->foreignId('assignment_id')->nullable()->constrained('access_assignments')->restrictOnDelete();
            $table->jsonb('scope_keys');
            $table->index(['delivery_id', 'guardian_link_id']);
            $table->index(['delivery_id', 'assignment_id']);
            $table->unique(['obligation_id', 'delivery_id', 'guardian_link_id'], 'acknowledgement_family_participants');
            $table->unique(['obligation_id', 'delivery_id', 'assignment_id'], 'acknowledgement_staff_participants');
        });
        DB::statement('ALTER TABLE acknowledgement_participants ADD CONSTRAINT acknowledgement_participant_context
            CHECK (num_nonnulls(guardian_link_id, assignment_id) = 1)');

        Schema::create('acknowledgement_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obligation_id')->constrained('acknowledgement_obligations')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('acknowledgement_participants')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at');
            $table->unique(['obligation_id', 'actor_id'], 'acknowledgement_receipt_actor');
        });

        Schema::create('acknowledgement_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obligation_id')->constrained('acknowledgement_obligations')->restrictOnDelete();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->uuid('request_key');
            $table->timestampTz('sent_at');
            $table->unique(['obligation_id', 'operator_id', 'request_key'], 'acknowledgement_reminder_request');
        });

        Schema::create('acknowledgement_reminder_recipients', function (Blueprint $table) {
            $table->foreignId('reminder_id')->constrained('acknowledgement_reminders')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('acknowledgement_participants')->restrictOnDelete();
            $table->primary(['reminder_id', 'participant_id'], 'acknowledgement_reminder_recipients_pk');
            $table->index('participant_id', 'acknowledgement_reminder_participant_idx');
        });

        Schema::create('acknowledgement_phone_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obligation_id')->constrained('acknowledgement_obligations')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('acknowledgement_participants')->restrictOnDelete();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->uuid('request_key');
            $table->string('outcome', 24);
            $table->timestampTz('recorded_at');
            $table->unique(['obligation_id', 'operator_id', 'request_key'], 'acknowledgement_phone_request');
        });
        DB::statement("ALTER TABLE acknowledgement_phone_calls ADD CONSTRAINT acknowledgement_phone_outcome
            CHECK (outcome IN ('no_contact', 'message_left', 'guidance_given', 'awareness_declared'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('acknowledgement_phone_calls');
        Schema::dropIfExists('acknowledgement_reminder_recipients');
        Schema::dropIfExists('acknowledgement_reminders');
        Schema::dropIfExists('acknowledgement_receipts');
        Schema::dropIfExists('acknowledgement_participants');
        Schema::dropIfExists('acknowledgement_obligations');
        Schema::table('announcement_versions', function (Blueprint $table) {
            $table->dropColumn(['requires_acknowledgement', 'publication_key']);
        });
    }
};
