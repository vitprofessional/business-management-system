<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The day's profit from the bank channel, typed in by hand (rates differ per deal). One row per day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_profits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('business_id');
            $t->date('date');
            $t->decimal('amount', 15, 2);   // can be negative for a loss
            $t->string('note')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_profits');
    }
};
