<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The installer's new days, which wait with a changed schedule until the client approves it. */
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->date('installer_starts_on')->nullable();
            $table->date('installer_ends_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schedules', fn (Blueprint $table) => $table->dropColumn(['installer_starts_on', 'installer_ends_on']));
    }
};
