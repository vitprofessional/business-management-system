<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Investors: people whose money runs the business (the business capital).
 * Each gets a yearly profit % of their invested amount (÷ 12 each month). Every month that profit
 * is moved to a separate "profit reserve" and paid out from there (every 3 months).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investors', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('business_id')->index();
            $t->string('name');
            $t->string('phone', 50)->nullable();
            $t->decimal('profit_percent', 7, 3)->default(0); // yearly %
            $t->date('start_date');
            $t->string('note')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('investor_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('business_id')->index();
            $t->unsignedBigInteger('investor_id')->index();
            $t->date('date');
            // invest = money in, withdraw = capital returned,
            // reserve = month's profit set aside, payout = profit paid from the reserve
            $t->string('type', 20);
            $t->decimal('amount', 15, 2);
            $t->string('month', 7)->nullable();              // Y-m, for reserve rows
            $t->decimal('capital_used', 15, 2)->nullable();  // reserve rows: capital the profit was worked out on
            $t->decimal('percent_used', 7, 3)->nullable();   // reserve rows: % used
            $t->string('description')->nullable();
            $t->timestamps();
            $t->index(['investor_id', 'type', 'month']);
            $t->foreign('investor_id')->references('id')->on('investors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_entries');
        Schema::dropIfExists('investors');
    }
};
