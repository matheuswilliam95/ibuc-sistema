<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('local_unit_id')->constrained()->restrictOnDelete();
            $table->string('code', 36);
            $table->string('product', 100);
            $table->string('variant', 100);
            $table->string('pickup_location', 140);
            $table->unsignedInteger('on_hand');
            $table->unsignedInteger('reserved')->default(0);
            $table->unsignedInteger('version')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['local_unit_id', 'code']);
            $table->unique(['id', 'local_unit_id']);
            $table->index(['local_unit_id', 'active']);
        });
        DB::statement('ALTER TABLE material_variants ADD CONSTRAINT material_variant_balance CHECK (on_hand >= reserved AND reserved >= 0 AND version >= 0)');

        Schema::create('material_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('local_unit_id');
            $table->foreignId('material_variant_id');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('request_assignment_id')->nullable();
            $table->foreignId('guardian_link_id')->nullable();
            $table->foreignId('beneficiary_person_id')->nullable();
            $table->string('product', 100);
            $table->string('variant', 100);
            $table->string('pickup_location', 140);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('delivered_quantity')->default(0);
            $table->unsignedInteger('version')->default(0);
            $table->string('status', 12)->default('submitted');
            $table->timestampsTz();
            $table->foreign(['material_variant_id', 'local_unit_id'], 'material_order_variant_unit_fk')
                ->references(['id', 'local_unit_id'])->on('material_variants')->restrictOnDelete();
            $table->foreign(['request_assignment_id', 'requested_by'], 'material_order_assignment_fk')
                ->references(['id', 'user_id'])->on('access_assignments')->restrictOnDelete();
            $table->foreign(['guardian_link_id', 'beneficiary_person_id'], 'material_order_guardian_fk')
                ->references(['id', 'dependent_person_id'])->on('guardian_links')->restrictOnDelete();
            $table->index(['local_unit_id', 'status', 'id']);
            $table->index(['requested_by', 'id']);
        });
        DB::statement('ALTER TABLE material_orders ADD CONSTRAINT material_order_scope CHECK (
            (guardian_link_id IS NOT NULL AND beneficiary_person_id IS NOT NULL AND request_assignment_id IS NULL)
            OR (guardian_link_id IS NULL AND beneficiary_person_id IS NULL AND request_assignment_id IS NOT NULL))');
        DB::statement("ALTER TABLE material_orders ADD CONSTRAINT material_order_state CHECK (
            quantity > 0 AND delivered_quantity BETWEEN 0 AND quantity AND version >= 0
            AND ((status = 'submitted' AND version = 0 AND delivered_quantity = 0)
                OR (status IN ('confirmed', 'preparing', 'ready') AND version > 0 AND delivered_quantity = 0)
                OR (status = 'partial' AND version > 0 AND delivered_quantity > 0 AND delivered_quantity < quantity)
                OR (status = 'delivered' AND version > 0 AND delivered_quantity = quantity)
                OR (status = 'cancelled' AND version > 0 AND delivered_quantity < quantity)))");

        Schema::create('material_order_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_order_id')->constrained()->restrictOnDelete();
            $table->uuid('request_key');
            $table->unsignedInteger('version');
            $table->string('status', 12);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignment_id')->nullable();
            $table->foreignId('guardian_link_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestampTz('recorded_at');
            $table->unsignedInteger('quantity')->nullable();
            $table->text('receiver')->nullable();
            $table->text('reason')->nullable();
            $table->unique(['material_order_id', 'request_key']);
            $table->unique(['material_order_id', 'version']);
            $table->foreign(['assignment_id', 'actor_id'], 'material_change_assignment_fk')
                ->references(['id', 'user_id'])->on('access_assignments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE material_order_changes ADD CONSTRAINT material_change_state CHECK (
            version > 0 AND status IN ('confirmed', 'preparing', 'ready', 'partial', 'delivered', 'cancelled')
            AND ((assignment_id IS NULL) <> (guardian_link_id IS NULL))
            AND (guardian_link_id IS NULL OR status = 'cancelled')
            AND ((status IN ('partial', 'delivered') AND quantity IS NOT NULL AND quantity > 0 AND receiver IS NOT NULL)
                OR (status NOT IN ('partial', 'delivered') AND quantity IS NULL AND receiver IS NULL))
            AND ((status = 'cancelled') = (reason IS NOT NULL)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('material_order_changes');
        Schema::dropIfExists('material_orders');
        Schema::dropIfExists('material_variants');
    }
};
