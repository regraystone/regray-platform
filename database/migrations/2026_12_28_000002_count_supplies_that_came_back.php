<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What came back of a supply after its release, which the order does not ask for again. */
    public function up(): void
    {
        Schema::table('project_supplies', fn (Blueprint $table) => $table->decimal('came_back', 10, 2)->default(0));
    }

    public function down(): void
    {
        Schema::table('project_supplies', fn (Blueprint $table) => $table->dropColumn('came_back'));
    }
};
