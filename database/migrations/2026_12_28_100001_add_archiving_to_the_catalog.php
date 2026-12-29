<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The catalog tables that keep a row something used, archived instead of deleted. */
    private const array ARCHIVED = [
        'brands', 'products', 'stone_types', 'finishes', 'edge_profiles', 'applications',
        'care_tips', 'furniture_types', 'detail_fields', 'finished_projects',
    ];

    /**
     * What Catalog administration needs: archiving, an on/off switch for
     * furniture types, and the table shape and base design of a piece of
     * furniture, picked from its service's questions.
     */
    public function up(): void
    {
        foreach (self::ARCHIVED as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->timestamp('archived_at')->nullable());
        }

        Schema::table('furniture_types', fn (Blueprint $table) => $table->boolean('is_active')->default(true));

        Schema::table('furniture', function (Blueprint $table) {
            $table->foreignId('table_shape_option_id')->nullable()->constrained('detail_field_options')->nullOnDelete();
            $table->foreignId('table_base_design_option_id')->nullable()->constrained('detail_field_options')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('furniture', function (Blueprint $table) {
            $table->dropConstrainedForeignId('table_base_design_option_id');
            $table->dropConstrainedForeignId('table_shape_option_id');
        });

        Schema::table('furniture_types', fn (Blueprint $table) => $table->dropColumn('is_active'));

        foreach (self::ARCHIVED as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('archived_at'));
        }
    }
};
