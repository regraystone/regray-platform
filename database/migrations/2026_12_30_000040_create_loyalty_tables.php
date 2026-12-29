<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The tiers and benefits start as the Rewards page listed them, so the website stays the same. */
    public function up(): void
    {
        Schema::create('loyalty_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->decimal('lifetime_from', 14, 2);
            $table->decimal('rate', 5, 2);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX loyalty_tiers_from_unique ON loyalty_tiers (lifetime_from) WHERE archived_at IS NULL');

        Schema::create('loyalty_benefits', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('loyalty_tier_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('loyalty_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('inquiry_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 10);
            // Below 0 for points used or removed.
            $table->integer('points');
            $table->decimal('point_value', 8, 2);
            $table->timestamp('created_at');
            $table->index(['client_id', 'id']);
        });
        DB::statement("ALTER TABLE loyalty_entries ADD CONSTRAINT loyalty_entries_type_check CHECK (type IN ('earned', 'used', 'returned', 'removed', 'opening'))");
        DB::statement("CREATE UNIQUE INDEX loyalty_entries_opening_unique ON loyalty_entries (client_id) WHERE type = 'opening'");

        $times = ['created_at' => now(), 'updated_at' => now()];

        foreach ([
            ['Silver', 0, 1, ['Member-exclusive promotions', 'Complimentary storage']],
            ['Gold', 1_000_000, 1.5, ['Cross-brand discounts', 'Extended price validity']],
            ['Platinum', 5_000_000, 2, ['Lifetime maintenance discounts']],
            ['Black', 10_000_000, 3, ['Complimentary maintenance', 'Free additional 2-year warranty']],
        ] as [$name, $from, $rate, $benefits]) {
            $tier = DB::table('loyalty_tiers')->insertGetId(['name' => $name, 'lifetime_from' => $from, 'rate' => $rate, ...$times]);

            foreach ($benefits as $benefit) {
                DB::table('loyalty_benefits')->insert(['name' => $benefit, 'loyalty_tier_id' => $tier, ...$times]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_entries');
        Schema::dropIfExists('loyalty_benefits');
        Schema::dropIfExists('loyalty_tiers');
    }
};
