<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The questions each service asks about a project, such as the shape of a
 * table, and the answers on an inquiry. Kept from Regray.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_fields', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            // choice, number, text or boolean.
            $table->string('answer_type', 20);
            $table->string('hint')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('detail_field_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('detail_field_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 100);
            $table->string('name', 150);
            $table->text('description')->nullable();
            // Asks to describe it, as "Custom shape" does.
            $table->boolean('is_custom')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['detail_field_id', 'slug']);
        });

        Schema::create('service_detail_fields', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('detail_field_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->primary(['service_id', 'detail_field_id']);
        });

        Schema::create('inquiry_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('detail_field_id')->constrained()->restrictOnDelete();
            $table->foreignId('option_id')->nullable()->constrained('detail_field_options')->restrictOnDelete();
            // The words or number typed, or what a custom option means.
            $table->string('value', 500)->nullable();
            $table->timestamps();

            $table->unique(['inquiry_project_id', 'detail_field_id']);
        });
    }

    public function down(): void
    {
        foreach (['inquiry_answers', 'service_detail_fields', 'detail_field_options', 'detail_fields'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
