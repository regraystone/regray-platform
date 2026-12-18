<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The small reference tables kept from Regray: stone types with their
     * finishes, edge profiles, applications and care tips, and the sizes,
     * thicknesses and furniture types products come in.
     */
    public function up(): void
    {
        Schema::create('stone_types', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->text('description');
            $table->foreignId('image_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->boolean('is_backlit')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        foreach (['finishes', 'edge_profiles'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name', 50)->unique();
                $table->string('description')->nullable();
                $table->foreignId('image_file_id')->nullable()->constrained('files')->nullOnDelete();
                // The "advise me" answer of the inquiry form, never shown on a stone page.
                $table->boolean('is_advisory')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->timestamps();
        });

        Schema::create('care_tips', function (Blueprint $table) {
            $table->id();
            $table->string('tip')->unique();
            $table->timestamps();
        });

        foreach ([
            'finish_stone_type' => 'finish_id',
            'edge_profile_stone_type' => 'edge_profile_id',
            'application_stone_type' => 'application_id',
            'care_tip_stone_type' => 'care_tip_id',
        ] as $pivot => $foreignKey) {
            Schema::create($pivot, function (Blueprint $table) use ($foreignKey) {
                $table->foreignId('stone_type_id')->constrained()->cascadeOnDelete();
                $table->foreignId($foreignKey)->constrained()->restrictOnDelete();
                $table->unsignedSmallInteger('sort_order');

                $table->primary(['stone_type_id', $foreignKey]);
                $table->index($foreignKey);
            });
        }

        Schema::create('sizes', function (Blueprint $table) {
            $table->id();
            $table->decimal('width', 8, 2);
            $table->decimal('length', 8, 2);
            $table->string('unit', 5);
            $table->timestamps();

            $table->unique(['width', 'length', 'unit']);
        });

        Schema::create('thicknesses', function (Blueprint $table) {
            $table->id();
            $table->decimal('value', 6, 2);
            $table->string('unit', 5);
            $table->timestamps();

            $table->unique(['value', 'unit']);
        });

        Schema::create('furniture_types', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 100)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('furniture_types');
        Schema::dropIfExists('thicknesses');
        Schema::dropIfExists('sizes');
        Schema::dropIfExists('care_tip_stone_type');
        Schema::dropIfExists('application_stone_type');
        Schema::dropIfExists('edge_profile_stone_type');
        Schema::dropIfExists('finish_stone_type');
        Schema::dropIfExists('care_tips');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('edge_profiles');
        Schema::dropIfExists('finishes');
        Schema::dropIfExists('stone_types');
    }
};
