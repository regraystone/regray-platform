<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * What clients were asked to pay, what they paid and what went back. The
 * payment status, the amount paid and the balance are worked out from these,
 * not stored. See App\Support\PaymentLedger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('amount', 14, 2);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('billing_file_id')->nullable()->constrained('files')->restrictOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('quotation_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_request_id')->constrained()->restrictOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 14, 2);
            // The number on the receipt, transfer or check, or PayMongo's id of an online payment.
            $table->string('reference_number', 100)->nullable();
            $table->timestamp('received_at')->nullable();
            // Only a confirmed payment counts. A check is confirmed once it clears.
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('receipt_file_id')->nullable()->constrained('files')->restrictOnDelete();
            $table->foreignId('invoice_file_id')->nullable()->constrained('files')->restrictOnDelete();
            // A correction is a new row, which counts in place of the wrong one.
            $table->foreignId('corrects_payment_id')->nullable()->unique()->constrained('payments')->restrictOnDelete();
            $table->timestamps();

            $table->index('payment_request_id');
            $table->index('confirmed_at');
        });

        Schema::create('payment_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('checkout_session_id', 100)->nullable()->unique();
            $table->text('checkout_url')->nullable();
            $table->string('status', 20);
            $table->string('card_brand', 30)->nullable();
            $table->string('card_last4', 4)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['status', 'expires_at']);
        });

        Schema::create('paymongo_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 100)->unique();
            $table->string('type', 60);
            $table->jsonb('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('amount', 14, 2);
            $table->text('reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 20)->nullable();
            $table->text('decision_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index('quotation_id');
            $table->index('decision');
        });

        Schema::create('refund_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained()->restrictOnDelete();
            // The payment the money goes back from.
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 14, 2);
            // The number of the transfer or check, or PayMongo's id of the refund.
            $table->string('reference_number', 100)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            // Both empty while PayMongo is sending it.
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->foreignId('proof_file_id')->nullable()->constrained('files')->restrictOnDelete();
            $table->timestamps();

            $table->index('refund_id');
            $table->index('payment_id');
            $table->index('reference_number');
        });
    }

    public function down(): void
    {
        foreach (['refund_payments', 'refunds', 'paymongo_webhook_events', 'payment_checkouts', 'payments', 'payment_requests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
