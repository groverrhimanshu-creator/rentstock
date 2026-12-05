<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sale: serial numbers (brand tags) of the pieces sold from a no-barcode item, so the invoice shows which piece went to the customer. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sale_lines', 'serials')) {
            Schema::table('sale_lines', fn (Blueprint $t) => $t->text('serials')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sale_lines', 'serials')) {
            Schema::table('sale_lines', fn (Blueprint $t) => $t->dropColumn('serials'));
        }
    }
};
