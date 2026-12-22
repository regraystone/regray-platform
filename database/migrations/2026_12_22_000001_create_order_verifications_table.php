<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* The Records Coordinator's check of a paid order, once for each inquiry. See App\Services\OrderVerificationService. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at');
            // For the Operations Coordinator and the roles after them.
            $table->text('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_verifications');
    }
};
