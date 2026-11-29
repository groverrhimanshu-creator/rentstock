<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Items without a barcode (by quantity) can go out on rent.
 *  - rental_lines.qty_back: how many of a quantity line have come back.
 *  - rental_lines.src_line_id: on a rental invoice, the challan line it bills (so a quantity line is not billed twice for the same days).
 *  - rental_qty_returns: every return of a quantity line (how many, when), used to bill the right number of days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_lines', function (Blueprint $t) {
            if (!Schema::hasColumn('rental_lines', 'qty_back')) {
                $t->unsignedInteger('qty_back')->default(0);
            }
            if (!Schema::hasColumn('rental_lines', 'src_line_id')) {
                $t->unsignedBigInteger('src_line_id')->nullable()->index();
            }
        });
        if (!Schema::hasTable('rental_qty_returns')) {
            Schema::create('rental_qty_returns', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('rental_line_id')->index();
                $t->unsignedBigInteger('return_id')->index();
                $t->unsignedInteger('qty');
                $t->string('cond', 10)->default('Good');
                $t->string('reason', 100)->default('');
                $t->string('note', 255)->default('');
                $t->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_qty_returns');
        Schema::table('rental_lines', function (Blueprint $t) {
            if (Schema::hasColumn('rental_lines', 'src_line_id')) {
                $t->dropColumn('src_line_id');
            }
            if (Schema::hasColumn('rental_lines', 'qty_back')) {
                $t->dropColumn('qty_back');
            }
        });
    }
};
