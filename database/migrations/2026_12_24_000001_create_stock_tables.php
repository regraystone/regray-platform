<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The inventory: where stock is kept, the stock itself, every change to
     * it, and the stone and finished furniture clients are waiting for.
     */
    public function up(): void
    {
        Schema::create('stock_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });

        // One row per natural stone slab, or one per kind of other stone or supply. Never furniture.
        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // The catalog size it is, which holds its low-stock level.
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('finish_id')->nullable()->constrained()->restrictOnDelete();
            // A slab's own size, in metres, and its thickness in millimetres.
            $table->decimal('width', 6, 2)->nullable();
            $table->decimal('length', 6, 2)->nullable();
            $table->decimal('thickness', 5, 1)->nullable();
            // What other stone is counted in: sqm, lm or pc. A slab is one, a supply is counted as it is sold.
            $table->string('unit', 5)->nullable();
            $table->string('code', 20)->nullable()->unique();
            $table->foreignId('stock_location_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('photo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->timestamps();

            $table->index('product_id');
            $table->index('product_variant_id');
        });

        // Its state is never stored: it comes from these.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('inquiry_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_supply_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('quantity', 10, 2);
            $table->string('reason', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('moved_at');

            $table->index(['stock_item_id', 'type']);
            $table->index('inquiry_item_id');
            $table->index('project_supply_id');
            $table->index('moved_at');
        });

        Schema::create('preorders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->timestamp('ordered_at')->nullable();
            $table->date('expected_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamps();

            $table->index('inquiry_item_id');
            $table->index(['arrived_at', 'expected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preorders');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_items');
        Schema::dropIfExists('stock_locations');
    }
};
