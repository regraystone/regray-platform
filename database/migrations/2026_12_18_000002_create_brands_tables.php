<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The brands on the website, with their facts, what they make and their
     * social links.
     */
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->string('tagline', 160)->nullable();
            $table->text('description')->nullable();
            $table->string('website_url')->nullable();
            $table->foreignId('logo_file_id')->constrained('files')->restrictOnDelete();
            $table->foreignId('cover_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('brand_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40);
            $table->string('value', 160);
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->unique(['brand_id', 'sort_order']);
        });

        Schema::create('brand_makes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->unique(['brand_id', 'sort_order']);
        });

        Schema::create('brand_socials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->string('url');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->unique(['brand_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_socials');
        Schema::dropIfExists('brand_makes');
        Schema::dropIfExists('brand_facts');
        Schema::dropIfExists('brands');
    }
};
