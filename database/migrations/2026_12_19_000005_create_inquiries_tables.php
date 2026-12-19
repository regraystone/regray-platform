<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * An inquiry holds one to five projects at the same site. Its status is kept
 * on the inquiry and, with who set it and why, in inquiry_status_history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('source', 20);
            $table->string('property_type', 20)->nullable();
            $table->string('delivery_method', 20);
            $table->date('target_date')->nullable();
            $table->string('status', 30);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'status']);
            $table->index('status');
        });

        // The site address as it was when the inquiry was sent. None for pickup.
        Schema::create('inquiry_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('barangay_code', 9);
            $table->string('postal_code', 4)->nullable();
            $table->string('house_number', 100)->nullable();
            $table->string('street', 150);
            $table->string('landmark')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->timestamps();

            $table->foreign('barangay_code')->references('code')->on('ph_barangays')->restrictOnDelete();
        });

        Schema::create('inquiry_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 150);
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            // Where the stone goes, when the service asks: a service marked as an application.
            $table->foreignId('application_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->boolean('wants_stone_advice')->default(false);
            $table->text('notes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['inquiry_id', 'position']);
        });

        Schema::create('inquiry_project_brands', function (Blueprint $table) {
            $table->foreignId('inquiry_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained()->restrictOnDelete();

            $table->primary(['inquiry_project_id', 'brand_id']);
        });

        Schema::create('inquiry_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('finish_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('edge_profile_id')->nullable()->constrained()->restrictOnDelete();
            // In centimetres, except the thickness in millimetres.
            $table->decimal('width', 8, 2)->nullable();
            $table->decimal('length', 8, 2)->nullable();
            $table->decimal('thickness', 6, 2)->nullable();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->index('inquiry_project_id');
        });

        Schema::create('inquiry_project_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->timestamps();

            $table->index('inquiry_project_id');
        });

        Schema::create('inquiry_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 20);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamp('removed_at')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['inquiry_id', 'role']);
            $table->index(['user_id', 'removed_at']);
        });

        // Marketing's decision. One per inquiry.
        Schema::create('inquiry_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('decision', 20);
            $table->text('reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at');
            $table->timestamps();

            $table->index(['decision', 'decided_at']);
        });

        Schema::create('inquiry_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index('inquiry_id');
        });

        Schema::create('inquiry_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30);
            $table->text('reason')->nullable();
            // Empty when the system set it.
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');

            $table->index(['inquiry_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        foreach (['inquiry_status_history', 'inquiry_notes', 'inquiry_decisions', 'inquiry_staff', 'inquiry_project_files', 'inquiry_items', 'inquiry_project_brands', 'inquiry_projects', 'inquiry_addresses', 'inquiries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
