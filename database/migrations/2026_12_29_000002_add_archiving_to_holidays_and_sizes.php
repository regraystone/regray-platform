<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Holidays, sizes and thicknesses are archived and brought back, like the rest of the Administrator's lists. */
return new class extends Migration
{
    private const array TABLES = ['holidays', 'sizes', 'thicknesses'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->timestamp('archived_at')->nullable());
        }

        // The date of an archived holiday can be used again.
        Schema::table('holidays', fn (Blueprint $table) => $table->dropUnique(['holiday_date']));
        DB::statement('create unique index holidays_holiday_date_unique on holidays (holiday_date) where archived_at is null');
    }

    public function down(): void
    {
        DB::statement('drop index holidays_holiday_date_unique');

        // Without the column an archived row would be back in use, and it was deleted before.
        foreach (self::TABLES as $name) {
            DB::table($name)->whereNotNull('archived_at')->delete();
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('archived_at'));
        }

        Schema::table('holidays', fn (Blueprint $table) => $table->unique('holiday_date'));
    }
};
