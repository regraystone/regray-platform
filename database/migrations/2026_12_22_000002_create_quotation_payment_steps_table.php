<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The order a client pays a quotation in. The first step is the initial
 * payment, and the last is always what is left, so its value stays empty.
 * Replaces the single initial payment on the quotation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_payment_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 60);
            $table->string('value_type', 10);
            $table->decimal('value', 14, 2)->nullable();
            $table->timestamps();

            $table->unique(['quotation_id', 'position']);
        });

        $now = now();

        foreach (DB::table('quotations')->orderBy('id')->get(['id', 'initial_payment_type', 'initial_payment_value']) as $quotation) {
            $isFull = $quotation->initial_payment_type === 'percent' && (float) $quotation->initial_payment_value >= 100;
            $steps = $isFull
                ? [['Full payment', 'percent', null]]
                : [['Initial payment', $quotation->initial_payment_type, $quotation->initial_payment_value], ['After completion', 'percent', null]];

            foreach ($steps as $index => [$name, $type, $value]) {
                DB::table('quotation_payment_steps')->insert([
                    'quotation_id' => $quotation->id, 'position' => $index + 1, 'name' => $name, 'value_type' => $type, 'value' => $value,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn(['initial_payment_type', 'initial_payment_value']);
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->string('initial_payment_type', 10)->default('percent');
            $table->decimal('initial_payment_value', 14, 2)->nullable();
        });

        Schema::dropIfExists('quotation_payment_steps');
    }
};
