<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** There is one warehouse, so stock has no place. Rows that differed only by place become one, with every movement kept. */
    public function up(): void
    {
        $groups = DB::table('stock_items')->whereNull('code')
            ->selectRaw('min(id) as keep, product_id, finish_id, unit')
            ->groupBy('product_id', 'finish_id', 'unit')->havingRaw('count(*) > 1')->get();

        foreach ($groups as $group) {
            $extra = DB::table('stock_items')->whereNull('code')
                ->where('product_id', $group->product_id)->where('finish_id', $group->finish_id)->where('unit', $group->unit)
                ->where('id', '!=', $group->keep)->pluck('id');

            DB::table('stock_movements')->whereIn('stock_item_id', $extra)->update(['stock_item_id' => $group->keep]);
            DB::table('stock_items')->whereIn('id', $extra)->delete();
        }

        Schema::table('stock_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('stock_location_id'));
        Schema::dropIfExists('stock_locations');
    }

    /** The places themselves do not come back. */
    public function down(): void
    {
        Schema::create('stock_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });
        Schema::table('stock_items', fn (Blueprint $table) => $table->foreignId('stock_location_id')->nullable()->constrained()->restrictOnDelete());
    }
};
