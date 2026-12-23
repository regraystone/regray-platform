<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The Installation Coordinator's side: the installers, who works on which
 * project, and the supplies the installers need. See App\Services\InstallerService.
 */
return new class extends Migration
{
    public function up(): void
    {
        // They have no login in this version.
        Schema::create('installers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('installer_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('installer_id')->constrained()->restrictOnDelete();
            $table->boolean('is_lead')->default(false);
            // The Project Coordinator sets these with the schedule.
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            // A past assignment stays, with why it ended.
            $table->timestamp('removed_at')->nullable();
            $table->string('removal_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['installer_id', 'removed_at']);
            $table->index(['inquiry_project_id', 'removed_at']);
        });

        // Internal: it never changes the quotation or the total. The release is a stock movement.
        Schema::create('project_supplies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->foreignId('added_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('inquiry_project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_supplies');
        Schema::dropIfExists('installer_assignments');
        Schema::dropIfExists('installers');
    }
};
