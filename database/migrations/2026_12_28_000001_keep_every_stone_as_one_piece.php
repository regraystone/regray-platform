<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every stone is one piece with its own label and photos, and furniture
     * returned from an order is stock too. What Supply Operations adds to the
     * catalog waits for a check.
     */
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('needs_check')->default(false));

        Schema::table('stock_items', function (Blueprint $table) {
            $table->string('label', 150)->nullable();
            // In metres, for furniture.
            $table->decimal('height', 8, 2)->nullable();
            $table->string('condition', 20)->nullable();
            $table->string('condition_note', 500)->nullable();
            $table->foreignId('returned_inquiry_id')->nullable()->constrained('inquiries')->restrictOnDelete();
            $table->timestamp('archived_at')->nullable();
        });

        Schema::create('stock_item_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->restrictOnDelete();
            // The main photo is at 0.
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['stock_item_id', 'position']);
            $table->index('file_id');
        });

        DB::statement('insert into stock_item_photos (stock_item_id, file_id, position, created_at, updated_at)
            select id, photo_file_id, 0, created_at, updated_at from stock_items where photo_file_id is not null');
        Schema::table('stock_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('photo_file_id'));

        $counts = [];

        foreach (DB::table('stock_items')->join('products', 'products.id', '=', 'stock_items.product_id')->whereNotNull('stock_items.code')
            ->orderBy('stock_items.code')->get(['stock_items.id', 'stock_items.product_id', 'products.name']) as $slab) {
            $number = $counts[$slab->product_id] = ($counts[$slab->product_id] ?? 0) + 1;
            DB::table('stock_items')->where('id', $slab->id)->update(['label' => mb_substr($slab->name, 0, 130).' '.$this->roman($number)]);
        }

        // A stone counted by its unit waits as pieces now, unless its order already has some of it in that unit or was quoted by the piece. down() cannot tell the old quantity.
        DB::statement('update preorders set quantity = greatest(1, i.quantity) from inquiry_items i
            join stones s on s.product_id = i.product_id and s.size_note is not null
            where i.id = preorders.inquiry_item_id and preorders.arrived_at is null
            and not exists (select 1 from stock_movements m join stock_items k on k.id = m.stock_item_id where m.inquiry_item_id = i.id and k.unit is not null)
            and (select q.unit from quotation_items q join quotations t on t.id = q.quotation_id join quotation_responses r on r.quotation_id = t.id
                where q.inquiry_item_id = i.id and r.decision = \'approved\' order by t.revision desc limit 1) is distinct from \'pc\'');

        // Two people naming a piece at once cannot give the same label.
        DB::statement('create unique index stock_items_product_label_unique on stock_items (product_id, lower(label))');
    }

    /** Only the main photo of each piece goes back. */
    public function down(): void
    {
        Schema::table('stock_items', fn (Blueprint $table) => $table->foreignId('photo_file_id')->nullable()->constrained('files')->nullOnDelete());
        DB::statement('update stock_items set photo_file_id = p.file_id from stock_item_photos p where p.stock_item_id = stock_items.id and p.position = 0');
        Schema::dropIfExists('stock_item_photos');
        DB::statement('drop index if exists stock_items_product_label_unique');
        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('returned_inquiry_id');
            $table->dropColumn(['label', 'height', 'condition', 'condition_note', 'archived_at']);
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('needs_check'));
    }

    private function roman(int $number): string
    {
        $text = '';

        foreach (['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $letters => $value) {
            $text .= str_repeat($letters, intdiv($number, $value));
            $number %= $value;
        }

        return $text;
    }
};
