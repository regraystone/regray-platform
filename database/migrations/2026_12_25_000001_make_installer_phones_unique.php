<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A number belongs to one installer. Those without one are not compared. */
    public function up(): void
    {
        $shared = DB::table('installers')->whereNotNull('phone')->groupBy('phone')->havingRaw('count(*) > 1')
            ->selectRaw("phone, string_agg(name, ', ' order by id) as names")->get();

        // Which of them has the right number is for people to say.
        if ($shared->isNotEmpty()) {
            throw new RuntimeException('Give these installers their own phone number first: '.$shared->map(fn (object $row): string => "{$row->phone} ({$row->names})")->join('; ').'.');
        }

        Schema::table('installers', fn (Blueprint $table) => $table->unique('phone'));
    }

    public function down(): void
    {
        Schema::table('installers', fn (Blueprint $table) => $table->dropUnique(['phone']));
    }
};
