<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* The Operations Coordinator's job order, once for each inquiry. See App\Services\JobOrderService. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('number', 20)->unique();
            // Needed to submit it. A draft can be saved without one.
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            // Empty while it is a draft.
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
        });

        Schema::create('job_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_order_id')->constrained()->cascadeOnDelete();
            // The line of the approved quotation it comes from, so a revision shows what changed.
            $table->foreignId('quotation_item_id')->nullable()->constrained()->nullOnDelete();
            // Empty for an item Sales added, such as a sink cut-out.
            $table->foreignId('inquiry_item_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->text('cutting_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_order_items');
        Schema::dropIfExists('job_orders');
    }
};
