<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Who agreed to which version of the Terms, and every change of the email
 * switch. Both are records: rows are added, never changed or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_document_id')->constrained()->restrictOnDelete();
            $table->string('source', 32);
            $table->ipAddress()->nullable();
            $table->timestamp('accepted_at');

            $table->index(['user_id', 'accepted_at']);
        });

        Schema::create('email_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('is_on');
            $table->string('source', 32);
            $table->ipAddress()->nullable();
            $table->timestamp('changed_at');

            $table->index(['user_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_preferences');
        Schema::dropIfExists('terms_acceptances');
    }
};
