<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Customer: invoice type (GST or Bill of supply) and expected rental duration (Short term / Long term). New challans and invoices take them from the customer. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'bill_type')) {
            Schema::table('customers', fn (Blueprint $t) => $t->string('bill_type', 20)->default('GST'));
        }
        if (!Schema::hasColumn('customers', 'duration')) {
            Schema::table('customers', fn (Blueprint $t) => $t->string('duration', 20)->nullable());
        }
    }

    public function down(): void
    {
        foreach (['bill_type', 'duration'] as $c) {
            if (Schema::hasColumn('customers', $c)) {
                Schema::table('customers', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
