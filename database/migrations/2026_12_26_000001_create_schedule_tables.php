<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The Project Coordinator's side: each version of an inquiry's schedule sent
 * to the client, the client's answer to it, and the requests to reassign an
 * installer. See App\Services\ScheduleService.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row for each version sent. An older one stays as the history.
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            // The delivery, or the pickup, with its length in hours.
            $table->timestamp('delivery_starts_at');
            $table->timestamp('delivery_ends_at');
            // Why the dates changed from the version before.
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['inquiry_id', 'version']);
        });

        Schema::create('schedule_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inquiry_project_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');

            $table->unique(['schedule_id', 'inquiry_project_id']);
        });

        // A Sunday or holiday the team works on that project.
        Schema::create('schedule_extra_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_project_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');

            $table->unique(['schedule_project_id', 'work_date']);
        });

        Schema::create('schedule_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('decision', 20);
            $table->string('reason', 500)->nullable();
            // Who recorded it for a client who answered outside the app.
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('responded_at');
            $table->foreignId('proof_file_id')->nullable()->constrained('files')->restrictOnDelete();
        });

        Schema::create('installer_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installer_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['installer_assignment_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installer_change_requests');
        Schema::dropIfExists('schedule_responses');
        Schema::dropIfExists('schedule_extra_days');
        Schema::dropIfExists('schedule_projects');
        Schema::dropIfExists('schedules');
    }
};
