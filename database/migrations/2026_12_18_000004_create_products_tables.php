<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Everything that can be saved, quoted or stocked, with the details only
     * a stone or a piece of furniture has, its photos and the sizes it comes in.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // A supply has no brand.
            $table->foreignId('brand_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('name', 150);
            $table->string('slug', 150)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['type', 'is_active', 'sort_order']);
            $table->index('brand_id');
        });

        Schema::create('stones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('stone_type_id')->constrained()->restrictOnDelete();
            $table->string('origin');
            // How big the pieces run, for a stone sold without set sizes: "Diameter 15–40 cm".
            $table->string('size_note', 100)->nullable();
            $table->timestamps();

            $table->index('stone_type_id');
        });

        Schema::create('furniture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('furniture_type_id')->constrained()->restrictOnDelete();
            // Bought ready-made from a brand, so always a preorder.
            $table->boolean('is_finished')->default(false);
            $table->timestamps();

            $table->index('furniture_type_id');
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['product_id', 'position']);
        });

        // A product's details as its page lists them, such as "Table shape: Oval".
        Schema::create('product_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40);
            $table->string('value', 160);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['product_id', 'position']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('size_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('thickness_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('low_stock_level')->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['product_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_specs');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('furniture');
        Schema::dropIfExists('stones');
        Schema::dropIfExists('products');
    }
};
