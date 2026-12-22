<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What the inquiry form needs to ask what Regray's Inquire page asks: how a
 * service reaches the client, what it includes and the stone types it is
 * made from; questions answered on each stone row or once per project; a
 * library of choices, each written once and offered for some services or
 * all; suggested answers; and the units and backlit answer of a stone row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            // delivery_or_pickup asks Delivery or Pickup; installed asks for the site.
            $table->string('fulfillment', 20)->default('delivery_or_pickup');
            $table->string('delivery_note', 500)->nullable();
            $table->string('schedule_note', 500)->nullable();
            // The fewest days from today the client may ask for it.
            $table->unsignedSmallInteger('lead_days')->nullable();
            $table->boolean('offers_backlit')->default(false);
            $table->boolean('asks_property_type')->default(true);
        });

        Schema::create('service_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('text');
            $table->timestamps();

            $table->unique(['service_id', 'position']);
        });

        Schema::create('service_stone_types', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stone_type_id')->constrained()->cascadeOnDelete();

            $table->primary(['service_id', 'stone_type_id']);
            $table->index('stone_type_id');
        });

        Schema::table('detail_fields', function (Blueprint $table) {
            // stone: answered on each stone row. project: once for the project.
            $table->string('scope', 10)->default('project');
            // Takes an answer of its own besides the suggestions.
            $table->boolean('allows_custom')->default(false);
            $table->string('custom_label', 50)->nullable();
            $table->string('custom_hint', 150)->nullable();
            $table->dropColumn('hint');
        });

        Schema::create('choices', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->string('description')->nullable();
            $table->foreignId('image_file_id')->nullable()->constrained('files')->nullOnDelete();
            // custom asks to describe it, advisory asks Regray to advise, stone is "Same as stone".
            $table->string('kind', 10)->nullable();
            // How a table of this shape is measured: diameter or width_length.
            $table->string('size_kind', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('choice_services', function (Blueprint $table) {
            $table->foreignId('choice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();

            $table->primary(['choice_id', 'service_id']);
            $table->index('service_id');
        });

        // An option becomes a question's listing of a library choice.
        DB::statement(<<<'SQL'
            INSERT INTO choices (slug, name, description, kind, sort_order, created_at, updated_at)
            SELECT DISTINCT ON (slug) slug, name, description,
                CASE WHEN is_custom THEN 'custom' WHEN slug = 'not-sure' THEN 'advisory' END,
                sort_order, now(), now()
            FROM detail_field_options ORDER BY slug, id
            SQL);

        Schema::table('detail_field_options', function (Blueprint $table) {
            $table->foreignId('choice_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('archived_at')->nullable();
        });

        DB::statement('UPDATE detail_field_options SET choice_id = choices.id FROM choices WHERE choices.slug = detail_field_options.slug');
        DB::statement('UPDATE detail_field_options SET archived_at = now() WHERE NOT is_active');

        Schema::table('detail_field_options', function (Blueprint $table) {
            $table->dropUnique(['detail_field_id', 'slug']);
            $table->dropColumn(['slug', 'name', 'description', 'is_custom', 'is_active']);
            $table->foreignId('choice_id')->nullable(false)->change();
            $table->unique(['detail_field_id', 'choice_id']);
        });

        Schema::create('detail_field_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('detail_field_id')->constrained()->cascadeOnDelete();
            $table->string('value', 100);
            // Shown beside it, such as the table size a number of seaters takes.
            $table->string('note', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['detail_field_id', 'value']);
        });

        // An inquiry whose projects are all installed asks no delivery method.
        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('delivery_method', 20)->nullable()->change();
        });

        Schema::table('inquiry_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('size_unit', 5)->nullable();
            $table->string('thickness_unit', 5)->nullable();
            // Asked only when the service offers it and the stone's type can be.
            $table->boolean('is_backlit')->nullable();
            // Asked only by the services that ask how many pieces.
            $table->unsignedInteger('quantity')->nullable()->change();
        });

        // Sizes were in centimetres and thicknesses in millimetres until now.
        DB::statement("UPDATE inquiry_items SET size_unit = 'cm' WHERE width IS NOT NULL");
        DB::statement("UPDATE inquiry_items SET thickness_unit = 'mm' WHERE thickness IS NOT NULL");
    }

    public function down(): void
    {
        Schema::table('inquiry_items', function (Blueprint $table) {
            $table->dropColumn(['position', 'size_unit', 'thickness_unit', 'is_backlit']);
        });

        Schema::dropIfExists('detail_field_suggestions');

        Schema::table('detail_field_options', function (Blueprint $table) {
            $table->string('slug', 100)->nullable();
            $table->string('name', 150)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_custom')->default(false);
            $table->boolean('is_active')->default(true);
        });

        DB::statement("UPDATE detail_field_options SET slug = c.slug, name = c.name, description = c.description, is_custom = (c.kind = 'custom'), is_active = detail_field_options.archived_at IS NULL FROM choices c WHERE c.id = detail_field_options.choice_id");

        Schema::table('detail_field_options', function (Blueprint $table) {
            $table->dropUnique(['detail_field_id', 'choice_id']);
            $table->dropConstrainedForeignId('choice_id');
            $table->dropColumn('archived_at');
            $table->unique(['detail_field_id', 'slug']);
        });

        Schema::dropIfExists('choice_services');
        Schema::dropIfExists('choices');

        Schema::table('detail_fields', function (Blueprint $table) {
            $table->dropColumn(['scope', 'allows_custom', 'custom_label', 'custom_hint']);
            $table->string('hint')->nullable();
        });

        Schema::dropIfExists('service_stone_types');
        Schema::dropIfExists('service_features');

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['fulfillment', 'delivery_note', 'schedule_note', 'lead_days', 'offers_backlit', 'asks_property_type']);
        });
    }
};
