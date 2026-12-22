<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A billing statement is for one step of the payment schedule, or adds to an
 * initial payment that a revision raised. The old initial payment becomes the
 * first step and the old balance the last, as the steps migration made them.
 * A check counts once Accounting records it, so none is left clearing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->foreignId('quotation_payment_step_id')->nullable()->after('quotation_id')->constrained()->nullOnDelete();
        });

        DB::table('payment_requests')->where('type', 'initial')->update([
            'quotation_payment_step_id' => DB::raw('(select s.id from quotation_payment_steps s where s.quotation_id = payment_requests.quotation_id order by s.position asc limit 1)'),
            'type' => 'step',
        ]);
        DB::table('payment_requests')->where('type', 'balance')->update([
            'quotation_payment_step_id' => DB::raw('(select s.id from quotation_payment_steps s where s.quotation_id = payment_requests.quotation_id order by s.position desc limit 1)'),
            'type' => 'step',
        ]);
        DB::table('payments')->whereNull('confirmed_at')->where('method', 'check')->update(['confirmed_at' => DB::raw('received_at')]);
    }

    public function down(): void
    {
        DB::table('payment_requests')->where('type', 'step')->update(['type' => DB::raw("case when (select s.position from quotation_payment_steps s where s.id = payment_requests.quotation_payment_step_id) = 1 then 'initial' else 'balance' end")]);

        Schema::table('payment_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_payment_step_id');
        });
    }
};
