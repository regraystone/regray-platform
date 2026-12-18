<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The finished projects on the website (its Blogs), with their photos,
     * categories and the stones used.
     */
    public function up(): void
    {
        Schema::create('project_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 100);
            $table->foreignId('image_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('finished_projects', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 150)->unique();
            $table->string('name', 150);
            // The blog post's title, such as "Perfect B: a sweeping backlit bar wall".
            $table->string('headline')->nullable();
            $table->unsignedSmallInteger('completed_year');
            $table->string('location');
            $table->text('overview');
            $table->foreignId('cover_file_id')->constrained('files')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['published_at', 'completed_year']);
        });

        Schema::create('finished_project_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finished_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['finished_project_id', 'position']);
        });

        Schema::create('finished_project_category', function (Blueprint $table) {
            $table->foreignId('finished_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_category_id')->constrained()->restrictOnDelete();

            $table->primary(['finished_project_id', 'project_category_id']);
            $table->index('project_category_id');
        });

        Schema::create('finished_project_product', function (Blueprint $table) {
            $table->foreignId('finished_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();

            $table->primary(['finished_project_id', 'product_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finished_project_product');
        Schema::dropIfExists('finished_project_category');
        Schema::dropIfExists('finished_project_images');
        Schema::dropIfExists('finished_projects');
        Schema::dropIfExists('project_categories');
    }
};
