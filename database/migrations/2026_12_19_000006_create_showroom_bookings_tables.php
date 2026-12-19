<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_date')->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('showroom_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sales_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20);
            // What the client would like to see.
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
            $table->index(['sales_id', 'starts_at']);
            $table->index('lead_id');
        });

        // Each answer a sales person gave. A declined visit goes back to the lead owner.
        Schema::create('showroom_booking_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('showroom_booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 20);
            $table->text('reason')->nullable();
            // The time that was asked, since the visit can move afterwards.
            $table->timestamp('starts_at');
            $table->timestamp('responded_at');

            $table->index('showroom_booking_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showroom_booking_responses');
        Schema::dropIfExists('showroom_bookings');
        Schema::dropIfExists('holidays');
    }
};
