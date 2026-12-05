<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Serial numbers (brand tags) of the no-barcode pieces put on a challan. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('rental_lines', 'serials')) {
            Schema::table('rental_lines', fn (Blueprint $t) => $t->text('serials')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('rental_lines', 'serials')) {
            Schema::table('rental_lines', fn (Blueprint $t) => $t->dropColumn('serials'));
        }
    }
};
