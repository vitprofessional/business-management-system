<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One investor can put money in several times, each with its own date and yearly %.
 * Each such investment is kept separately; money records and monthly profit point at it.
 * Existing data: every earlier "Investment" record becomes its own investment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_investments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('business_id')->index();
            $t->unsignedBigInteger('investor_id')->index();
            $t->date('start_date');
            $t->decimal('profit_percent', 7, 3)->default(0); // yearly %
            $t->string('note')->nullable();
            $t->timestamps();
            $t->foreign('investor_id')->references('id')->on('investors')->cascadeOnDelete();
        });

        Schema::table('investor_entries', function (Blueprint $t) {
            $t->unsignedBigInteger('investment_id')->nullable()->after('investor_id')->index();
        });

        // Move existing records onto investments
        foreach (DB::table('investors')->get() as $inv) {
            foreach (DB::table('investor_entries')->where('investor_id', $inv->id)->where('type', 'invest')->orderBy('date')->orderBy('id')->get() as $e) {
                $iid = DB::table('investor_investments')->insertGetId([
                    'business_id' => $inv->business_id,
                    'investor_id' => $inv->id,
                    'start_date' => $e->date,
                    'profit_percent' => $inv->profit_percent,
                    'note' => $e->description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('investor_entries')->where('id', $e->id)->update(['investment_id' => $iid]);
            }
            // a capital return goes to the latest investment made on or before it
            foreach (DB::table('investor_entries')->where('investor_id', $inv->id)->where('type', 'withdraw')->get() as $w) {
                $iid = DB::table('investor_investments')->where('investor_id', $inv->id)->where('start_date', '<=', $w->date)
                    ->orderByDesc('start_date')->orderByDesc('id')->value('id')
                    ?? DB::table('investor_investments')->where('investor_id', $inv->id)->orderBy('id')->value('id');
                DB::table('investor_entries')->where('id', $w->id)->update(['investment_id' => $iid]);
            }
            // earlier "profit to reserve" rows stay as they are (whole investor, that month)
        }
    }

    public function down(): void
    {
        Schema::table('investor_entries', fn (Blueprint $t) => $t->dropColumn('investment_id'));
        Schema::dropIfExists('investor_investments');
    }
};
