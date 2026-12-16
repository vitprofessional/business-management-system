<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 2: a second business could not save Settings or a Transaction Detail
 * with a name the first business already used, because the unique index
 * covered the whole table. Make it unique per business instead.
 */
return new class extends Migration
{
    private function hasIndex(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['name'] === $name) {
                return true;
            }
        }
        return false;
    }

    public function up(): void
    {
        if ($this->hasIndex('configs', 'configs_key_unique')) {
            Schema::table('configs', fn (Blueprint $t) => $t->dropUnique('configs_key_unique'));
        }
        if (!$this->hasIndex('configs', 'configs_business_key_unique')) {
            Schema::table('configs', fn (Blueprint $t) => $t->unique(['business_id', 'key'], 'configs_business_key_unique'));
        }

        if (Schema::hasTable('transaction_details')) {
            if ($this->hasIndex('transaction_details', 'transaction_details_name_unique')) {
                Schema::table('transaction_details', fn (Blueprint $t) => $t->dropUnique('transaction_details_name_unique'));
            }
            if (!$this->hasIndex('transaction_details', 'transaction_details_business_name_unique')) {
                Schema::table('transaction_details', fn (Blueprint $t) => $t->unique(['business_id', 'name'], 'transaction_details_business_name_unique'));
            }
        }
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $t) {
            $t->dropUnique('configs_business_key_unique');
            $t->unique('key');
        });
        if (Schema::hasTable('transaction_details')) {
            Schema::table('transaction_details', function (Blueprint $t) {
                $t->dropUnique('transaction_details_business_name_unique');
                $t->unique('name');
            });
        }
    }
};
