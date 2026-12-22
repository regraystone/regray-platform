<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service types and services get the picture the Inquire page shows on their
 * card, and an archive date, as the data model has them.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['service_types', 'services'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->foreignId('image_file_id')->nullable()->after('name')->constrained('files')->nullOnDelete();
                $table->timestamp('archived_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['service_types', 'services'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('image_file_id');
                $table->dropColumn('archived_at');
            });
        }
    }
};
