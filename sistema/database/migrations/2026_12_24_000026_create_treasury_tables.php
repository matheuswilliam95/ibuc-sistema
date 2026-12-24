<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('local_unit_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('normalized_name', 160);
            $table->string('cnpj', 14)->nullable();
            $table->string('contact', 120)->nullable();
            $table->string('phone', 24)->nullable();
            $table->string('email', 160)->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['id', 'local_unit_id'], 'treasury_supplier_scope');
            $table->unique(['local_unit_id', 'cnpj']);
            $table->index(['local_unit_id', 'normalized_name']);
        });

        Schema::create('treasury_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('local_unit_id')->constrained()->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('name', 120);
            $table->string('normalized_name', 120);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['id', 'local_unit_id'], 'treasury_option_scope');
            $table->unique(['local_unit_id', 'kind', 'normalized_name'], 'treasury_option_name');
        });

        Schema::create('treasury_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('local_unit_id');
            $table->foreignId('region_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('submission_key');
            $table->string('kind', 12);
            $table->string('status', 12)->default('draft');
            $table->string('description', 250)->nullable();
            $table->foreignId('supplier_id')->nullable();
            $table->string('supplier_name', 160)->nullable();
            $table->foreignId('category_id')->nullable();
            $table->string('category_name', 120)->nullable();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->date('incurred_on')->nullable();
            $table->date('due_on')->nullable();
            $table->unsignedSmallInteger('area')->nullable();
            $table->string('event_name', 140)->nullable();
            $table->unsignedBigInteger('module_offering_id')->nullable();
            $table->unsignedBigInteger('module_edition_id')->nullable();
            $table->text('notes')->nullable();
            $table->text('document_exception')->nullable();
            $table->timestampsTz();
            $table->foreign(['local_unit_id', 'region_id'])->references(['id', 'region_id'])->on('local_units')->restrictOnDelete();
            $table->foreign(['supplier_id', 'local_unit_id'])->references(['id', 'local_unit_id'])->on('treasury_suppliers')->restrictOnDelete();
            $table->foreign(['category_id', 'local_unit_id'])->references(['id', 'local_unit_id'])->on('treasury_options')->restrictOnDelete();
            $table->foreign(['module_offering_id', 'module_edition_id', 'region_id', 'local_unit_id'], 'treasury_expense_offering')
                ->references(['id', 'curriculum_edition_id', 'region_id', 'local_unit_id'])->on('module_offerings')->restrictOnDelete();
            $table->unique(['id', 'local_unit_id'], 'treasury_expense_scope');
            $table->unique(['local_unit_id', 'submission_key']);
            $table->index(['local_unit_id', 'status', 'incurred_on']);
            $table->index(['local_unit_id', 'due_on']);
        });

        Schema::create('treasury_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id');
            $table->foreignId('local_unit_id');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('account_id');
            $table->string('account_name', 120);
            $table->string('method', 20);
            $table->uuid('submission_key');
            $table->unsignedBigInteger('amount_cents');
            $table->date('paid_on');
            $table->string('status', 12)->default('paid');
            $table->date('reversed_on')->nullable();
            $table->timestampsTz();
            $table->foreign(['expense_id', 'local_unit_id'])->references(['id', 'local_unit_id'])->on('treasury_expenses')->restrictOnDelete();
            $table->foreign(['account_id', 'local_unit_id'])->references(['id', 'local_unit_id'])->on('treasury_options')->restrictOnDelete();
            $table->unique(['id', 'expense_id', 'local_unit_id'], 'treasury_payment_scope');
            $table->unique(['expense_id', 'submission_key']);
            $table->index(['local_unit_id', 'paid_on']);
            $table->index(['local_unit_id', 'reversed_on']);
        });

        Schema::create('treasury_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id');
            $table->foreignId('local_unit_id');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->uuid('submission_key');
            $table->string('status', 12)->default('pending');
            $table->string('kind', 12)->nullable();
            $table->string('number', 60)->nullable();
            $table->string('series', 20)->nullable();
            $table->string('issuer', 160)->nullable();
            $table->string('issuer_tax_id', 14)->nullable();
            $table->string('recipient_tax_id', 14)->nullable();
            $table->string('access_key', 44)->nullable();
            $table->string('number_identity', 64)->nullable();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->date('issued_on')->nullable();
            $table->timestampsTz();
            $table->foreign(['expense_id', 'local_unit_id'])->references(['id', 'local_unit_id'])->on('treasury_expenses')->restrictOnDelete();
            $table->unique(['id', 'expense_id', 'local_unit_id'], 'treasury_document_scope');
            $table->unique(['expense_id', 'submission_key']);
            $table->index(['local_unit_id', 'status']);
        });

        Schema::create('treasury_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id');
            $table->foreignId('local_unit_id');
            $table->foreignId('document_id')->nullable();
            $table->foreignId('payment_id')->nullable();
            $table->string('path', 140)->unique();
            $table->string('mime', 40);
            $table->string('extension', 4);
            $table->string('sha256', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->timestampsTz();
            $table->foreign(['document_id', 'expense_id', 'local_unit_id'], 'treasury_file_document')
                ->references(['id', 'expense_id', 'local_unit_id'])->on('treasury_documents')->restrictOnDelete();
            $table->foreign(['payment_id', 'expense_id', 'local_unit_id'], 'treasury_file_payment')
                ->references(['id', 'expense_id', 'local_unit_id'])->on('treasury_payments')->restrictOnDelete();
            $table->unique(['document_id', 'sha256']);
            $table->unique(['payment_id', 'sha256']);
            $table->index(['local_unit_id', 'sha256']);
        });

        Schema::create('treasury_expense_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained('treasury_expenses')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 100);
            $table->string('reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['expense_id', 'id']);
        });

        DB::statement("CREATE UNIQUE INDEX treasury_one_effective_payment ON treasury_payments (expense_id) WHERE status IN ('paid', 'reversed')");
        DB::statement("CREATE UNIQUE INDEX treasury_document_key ON treasury_documents (local_unit_id, access_key) WHERE status <> 'rejected'");
        DB::statement("CREATE UNIQUE INDEX treasury_document_number ON treasury_documents (local_unit_id, number_identity) WHERE status <> 'rejected'");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE treasury_expenses ADD CONSTRAINT treasury_expense_state CHECK (
                kind IN ('expense', 'purchase') AND status IN ('draft', 'open', 'paid', 'cancelled', 'reversed')
                AND (amount_cents IS NULL OR amount_cents > 0)
                AND (status = 'draft' OR (amount_cents IS NOT NULL AND incurred_on IS NOT NULL AND description IS NOT NULL
                    AND category_id IS NOT NULL AND (kind = 'expense' OR supplier_id IS NOT NULL)))
                AND ((module_offering_id IS NULL) = (module_edition_id IS NULL)))");
            DB::statement("ALTER TABLE treasury_payments ADD CONSTRAINT treasury_payment_state CHECK (
                status IN ('paid', 'reversed', 'invalidated') AND amount_cents > 0
                AND ((status = 'reversed') = (reversed_on IS NOT NULL))
                AND (reversed_on IS NULL OR reversed_on >= paid_on))");
            DB::statement("ALTER TABLE treasury_documents ADD CONSTRAINT treasury_document_state CHECK (
                status IN ('pending', 'accepted', 'rejected') AND (amount_cents IS NULL OR amount_cents > 0)
                AND (status <> 'accepted' OR (amount_cents IS NOT NULL AND issued_on IS NOT NULL AND issuer IS NOT NULL AND kind IS NOT NULL)))");
            DB::statement('ALTER TABLE treasury_files ADD CONSTRAINT treasury_file_owner CHECK ((document_id IS NULL) <> (payment_id IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_expense_events');
        Schema::dropIfExists('treasury_files');
        Schema::dropIfExists('treasury_documents');
        Schema::dropIfExists('treasury_payments');
        Schema::dropIfExists('treasury_expenses');
        Schema::dropIfExists('treasury_options');
        Schema::dropIfExists('treasury_suppliers');
    }
};
