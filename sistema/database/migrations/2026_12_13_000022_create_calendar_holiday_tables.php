<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_municipalities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('ibge_code');
            $table->string('name', 120);
            $table->char('uf', 2);
            $table->timestampsTz();
            $table->unique(['region_id', 'ibge_code']);
        });

        Schema::create('calendar_holiday_catalog', function (Blueprint $table) {
            $table->string('location_key', 7)->primary();
            $table->jsonb('rules');
            $table->timestampTz('synced_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_holiday_catalog');
        Schema::dropIfExists('calendar_municipalities');
    }
};
