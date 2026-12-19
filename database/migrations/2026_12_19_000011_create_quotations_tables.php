<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * One row per revision (R1, R2, R3). Whether one is waiting, approved,
 * replaced or expired is worked out, not stored. See App\Models\Quotation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('source', 10);
            // A percentage of the projects' subtotal.
            $table->decimal('discount', 5, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(12);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('initial_payment_type', 10)->default('percent');
            $table->decimal('initial_payment_value', 14, 2)->nullable();
            $table->unsignedSmallInteger('valid_days')->default(30);
            // Counted from the day it is submitted, then from the owner's approval.
            $table->date('valid_until')->nullable();
            $table->string('letter_subject')->nullable();
            $table->text('opening_message')->nullable();
            $table->text('revision_reason')->nullable();
            $table->text('owner_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->unique(['inquiry_id', 'revision']);
            $table->index('submitted_at');
        });

        // The names are copied, since the inquiry can still change after a revision is sent.
        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inquiry_project_id')->nullable()->constrained()->nullOnDelete();
            // Empty for an item Sales added, such as a sink cut-out.
            $table->foreignId('inquiry_item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('project_name', 150);
            $table->string('name', 200);
            $table->string('details', 300)->nullable();
            $table->string('unit', 10);
            $table->decimal('quantity', 10, 2);
            // Empty in a draft until Sales enters it.
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->boolean('is_preorder')->default(false);
            $table->date('expected_on')->nullable();
            $table->timestamps();

            $table->index(['quotation_id', 'position']);
        });

        Schema::create('quotation_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inquiry_project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('description', 150)->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->index('quotation_id');
        });

        Schema::create('quotation_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('body');

            $table->index(['quotation_id', 'position']);
        });

        Schema::create('quotation_term_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('position');
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('quotation_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->timestamps();

            $table->index(['quotation_id', 'type']);
        });

        Schema::create('quotation_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('decision', 20);
            $table->text('reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at');

            $table->index('quotation_id');
        });

        Schema::create('quotation_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('decision', 20);
            $table->text('reason')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at');
            $table->foreignId('proof_file_id')->nullable()->constrained('files')->restrictOnDelete();

            $table->index('quotation_id');
        });

        Schema::create('message_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->unique()->constrained()->cascadeOnDelete();
            $table->morphs('subject');
        });
    }

    public function down(): void
    {
        foreach (['message_cards', 'quotation_responses', 'quotation_approvals', 'quotation_files', 'quotation_term_templates', 'quotation_terms', 'quotation_fees', 'quotation_items', 'quotations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
