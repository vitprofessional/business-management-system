<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client transactions get a channel (cash / a bank account / a mobile number).
 * Bank and cash channels write a linked row into that account so it is entered once.
 * Mobile channels carry Agent/Personal and the profit worked out from the rate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->string('channel', 10)->nullable()->after('transaction_source');       // cash | bank | mobile
            $t->unsignedBigInteger('bank_account_id')->nullable()->after('channel');
            $t->unsignedBigInteger('mobile_account_id')->nullable()->after('bank_account_id');
            $t->string('mobile_mode', 10)->nullable()->after('mobile_account_id');   // agent | personal
            $t->decimal('profit_rate', 10, 4)->nullable()->after('mobile_mode');      // ৳ per 1,000
            $t->decimal('profit', 15, 2)->default(0)->after('profit_rate');
            $t->index(['business_id', 'date']);
        });
        Schema::table('bank_transactions', function (Blueprint $t) {
            $t->unsignedBigInteger('client_transaction_id')->nullable()->index();
        });
        Schema::table('daily_cash_records', function (Blueprint $t) {
            $t->unsignedBigInteger('client_transaction_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('daily_cash_records', fn (Blueprint $t) => $t->dropColumn('client_transaction_id'));
        Schema::table('bank_transactions', fn (Blueprint $t) => $t->dropColumn('client_transaction_id'));
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropIndex(['business_id', 'date']);
            $t->dropColumn(['channel', 'bank_account_id', 'mobile_account_id', 'mobile_mode', 'profit_rate', 'profit']);
        });
    }
};
