<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What Supply Operations adds is on the website right away, so what still
     * waits for a check is shown now. A returned piece they archived stays off.
     */
    public function up(): void
    {
        DB::statement("update products set is_active = true, updated_at = now()
            where needs_check and archived_at is null
            and not (type = 'furniture' and not exists (select 1 from stock_items s where s.product_id = products.id and s.archived_at is null))");
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('needs_check'));
    }

    /** What waited before cannot be told apart, so everything comes back as checked. */
    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('needs_check')->default(false));
    }
};
