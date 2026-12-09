<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_topics', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('region_id');
            $table->foreignId('local_unit_id');
            $table->foreignId('classroom_id');
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('access_assignments')->restrictOnDelete();
            $table->string('title', 140);
            $table->text('body');
            $table->timestampTz('published_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampTz('hidden_at')->nullable();
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'classroom_topics_scope_fk')
                ->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
            $table->index(['classroom_id', 'id']);
        });
        DB::statement('ALTER TABLE classroom_topics ADD CONSTRAINT classroom_topics_content
            CHECK (char_length(title) BETWEEN 1 AND 140 AND char_length(body) BETWEEN 1 AND 4000)');

        Schema::create('topic_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('topic_id')->constrained('classroom_topics')->restrictOnDelete();
            $table->foreignId('family_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('guardian_link_id')->constrained('guardian_links')->restrictOnDelete();
            $table->timestampTz('last_message_at');
            $table->unique(['topic_id', 'family_user_id', 'guardian_link_id'], 'topic_conversations_family_key');
            $table->unique(['id', 'topic_id']);
            $table->index(['family_user_id', 'guardian_link_id', 'last_message_at']);
        });

        Schema::create('topic_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id');
            $table->foreignId('conversation_id');
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->nullable()->constrained('access_assignments')->restrictOnDelete();
            $table->uuid('request_key');
            $table->text('body');
            $table->timestampTz('sent_at');
            $table->timestampTz('hidden_at')->nullable();
            $table->foreign(['conversation_id', 'topic_id'], 'topic_messages_conversation_fk')
                ->references(['id', 'topic_id'])->on('topic_conversations')->restrictOnDelete();
            $table->unique(['conversation_id', 'author_id', 'request_key'], 'topic_messages_request_key');
            $table->unique(['id', 'topic_id']);
            $table->index(['conversation_id', 'id']);
        });

        Schema::create('topic_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('topic_id')->constrained('classroom_topics')->restrictOnDelete();
            $table->foreignId('message_id')->nullable();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reporter_guardian_link_id')->nullable()->constrained('guardian_links')->restrictOnDelete();
            $table->foreignId('reporter_assignment_id')->nullable()->constrained('access_assignments')->restrictOnDelete();
            $table->string('reason', 24);
            $table->text('details')->nullable();
            $table->timestampTz('submitted_at');
            $table->string('decision', 12)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('review_assignment_id')->nullable()->constrained('access_assignments')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreign(['message_id', 'topic_id'], 'topic_reports_message_fk')
                ->references(['id', 'topic_id'])->on('topic_messages')->restrictOnDelete();
            $table->index(['topic_id', 'reviewed_at', 'id']);
        });
        DB::statement('ALTER TABLE topic_reports ADD CONSTRAINT topic_reports_by_account
            UNIQUE NULLS NOT DISTINCT (topic_id, message_id, reporter_id)');
        DB::statement("ALTER TABLE topic_reports ADD CONSTRAINT topic_reports_shape CHECK (
            num_nonnulls(reporter_guardian_link_id, reporter_assignment_id) = 1
            AND reason IN ('privacy', 'conduct', 'inappropriate', 'other')
            AND (num_nonnulls(decision, reviewed_by, review_assignment_id, reviewed_at) = 0
                OR (num_nonnulls(decision, reviewed_by, review_assignment_id, reviewed_at) = 4
                    AND decision IN ('keep', 'hide') AND reviewed_at >= submitted_at))
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_reports');
        Schema::dropIfExists('topic_messages');
        Schema::dropIfExists('topic_conversations');
        Schema::dropIfExists('classroom_topics');
    }
};
