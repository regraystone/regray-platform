<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Visits to the client's site, to check and measure it before the quotation.
 * A new date is a new row, so the client confirms it again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('visited_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['inquiry_id', 'starts_at']);
            $table->index('starts_at');
        });

        Schema::create('site_visit_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_visit_id')->constrained()->cascadeOnDelete();
            $table->string('decision', 20);
            $table->text('reason')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at');
            $table->foreignId('proof_file_id')->nullable()->constrained('files')->restrictOnDelete();

            $table->index('site_visit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visit_responses');
        Schema::dropIfExists('site_visits');
    }
};
