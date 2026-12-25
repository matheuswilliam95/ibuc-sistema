<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_event_classrooms', function (Blueprint $table) {
            $table->unsignedBigInteger('event_id');
            $table->string('event_scope_key', 32);
            $table->unsignedBigInteger('classroom_id');
            $table->unsignedBigInteger('local_unit_id');
            $table->unsignedBigInteger('region_id');
            $table->primary(['event_id', 'classroom_id']);
            $table->index('classroom_id');
            $table->foreign(['event_id', 'event_scope_key'], 'calendar_event_classrooms_event_fk')
                ->references(['id', 'scope_key'])->on('calendar_events')->cascadeOnDelete();
            $table->foreign(['classroom_id', 'region_id', 'local_unit_id'], 'calendar_event_classrooms_classroom_fk')
                ->references(['id', 'region_id', 'local_unit_id'])->on('classrooms')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE calendar_event_classrooms ADD CONSTRAINT calendar_event_classrooms_unit_scope
            CHECK (event_scope_key = 'unit:' || local_unit_id::text)");
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_event_classrooms');
    }
};
