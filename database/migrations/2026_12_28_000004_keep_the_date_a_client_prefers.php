<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A client who asks for another date says which one suits them. */
    public function up(): void
    {
        Schema::table('site_visit_responses', fn (Blueprint $table) => $table->timestamp('preferred_at')->nullable());
        Schema::table('schedule_responses', fn (Blueprint $table) => $table->date('preferred_on')->nullable());
    }

    public function down(): void
    {
        Schema::table('site_visit_responses', fn (Blueprint $table) => $table->dropColumn('preferred_at'));
        Schema::table('schedule_responses', fn (Blueprint $table) => $table->dropColumn('preferred_on'));
    }
};
