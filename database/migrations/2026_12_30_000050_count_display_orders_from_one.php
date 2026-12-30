<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The Administrator reads and types these numbers, so the first item is 1 and not 0. The order stays the same. */
return new class extends Migration
{
    private const array TABLES = ['brands', 'edge_profiles', 'finishes', 'furniture_types', 'service_types', 'services', 'stone_types'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (DB::table($table)->where('sort_order', 0)->exists()) {
                DB::table($table)->increment('sort_order');
            }
        }
    }

    /** Either numbering shows the same order. */
    public function down(): void {}
};
