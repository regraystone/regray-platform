<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Who approves while the owner is away. See App\Services\ApprovalBackups. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('backup_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('starts_at');
            // The first moment they no longer approve.
            $table->timestamp('ends_at');
            $table->timestamps();

            $table->index(['backup_id', 'ends_at']);
            $table->index(['owner_id', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_backups');
    }
};
