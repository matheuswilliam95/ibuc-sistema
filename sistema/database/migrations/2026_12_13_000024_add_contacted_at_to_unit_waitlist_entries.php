<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_waitlist_entries', function (Blueprint $table): void {
            $table->timestampTz('contacted_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('unit_waitlist_entries', function (Blueprint $table): void {
            $table->dropColumn('contacted_at');
        });
    }
};
