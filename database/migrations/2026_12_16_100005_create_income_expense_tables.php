<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily income and expenses of the business (rent, salary, bills, other income), by category.
 * Paid from / received into cash or a bank account: a linked row is written there (expense_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('business_id')->index();
            $t->string('type', 10);        // income | expense
            $t->string('name', 100);
            $t->timestamps();
            $t->unique(['business_id', 'type', 'name']);
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('business_id');
            $t->date('date');
            $t->string('type', 10);        // income | expense
            $t->unsignedBigInteger('category_id')->nullable();
            $t->decimal('amount', 15, 2);
            $t->string('channel', 10)->nullable();      // cash | bank | mobile
            $t->unsignedBigInteger('bank_account_id')->nullable();
            $t->unsignedBigInteger('mobile_account_id')->nullable();
            $t->string('description')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'date']);
        });

        Schema::table('bank_transactions', function (Blueprint $t) {
            $t->unsignedBigInteger('expense_id')->nullable()->index();
        });
        Schema::table('daily_cash_records', function (Blueprint $t) {
            $t->unsignedBigInteger('expense_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('daily_cash_records', fn (Blueprint $t) => $t->dropColumn('expense_id'));
        Schema::table('bank_transactions', fn (Blueprint $t) => $t->dropColumn('expense_id'));
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
