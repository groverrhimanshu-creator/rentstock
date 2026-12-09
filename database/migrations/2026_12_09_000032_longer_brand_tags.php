<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Brand tags / serial numbers: a tag can be up to 255 characters, and a purchase line can hold thousands of tags. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('devices', 'brand_tag')) {
            Schema::table('devices', fn (Blueprint $t) => $t->string('brand_tag', 255)->default('')->change());
        }
        foreach ([['purchase_lines', 'brand_tags'], ['sale_lines', 'serials'], ['rental_lines', 'serials']] as [$tbl, $col]) {
            if (Schema::hasColumn($tbl, $col)) {
                Schema::table($tbl, fn (Blueprint $t) => $t->mediumText($col)->nullable()->change());
            }
        }
    }

    public function down(): void
    {
    }
};
