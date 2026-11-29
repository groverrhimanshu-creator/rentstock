<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sale return: items sold to a customer come back. A credit note (CN/...) is made. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sale_returns')) {
            Schema::create('sale_returns', function (Blueprint $t) {
                $t->id();
                $t->string('no', 30)->unique();                       // credit note number
                $t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
                $t->string('reason', 255)->default('');
                $t->string('notes', 255)->default('');
                $t->string('tax_mode', 6)->default('none');
                $t->decimal('taxable', 12, 2)->default(0);
                $t->decimal('cgst', 12, 2)->default(0);
                $t->decimal('sgst', 12, 2)->default(0);
                $t->decimal('igst', 12, 2)->default(0);
                $t->decimal('total', 12, 2)->default(0);
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('created_at')->useCurrent();
            });
            Schema::create('sale_return_lines', function (Blueprint $t) {
                $t->id();
                $t->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
                $t->unsignedBigInteger('sale_line_id');
                $t->foreignId('item_id')->constrained('items')->restrictOnDelete();
                $t->unsignedInteger('code')->nullable();
                $t->unsignedInteger('qty')->default(1);
                $t->decimal('price', 12, 2)->default(0);
                $t->decimal('gst_percent', 5, 2)->default(0);
                $t->string('hsn', 20)->default('');
                $t->string('cond', 10)->default('Good');
                $t->unsignedBigInteger('hist_id')->nullable();
            });
        }
        if (!Schema::hasColumn('sale_lines', 'qty_returned')) {
            Schema::table('sale_lines', fn (Blueprint $t) => $t->unsignedInteger('qty_returned')->default(0));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_lines');
        Schema::dropIfExists('sale_returns');
        if (Schema::hasColumn('sale_lines', 'qty_returned')) {
            Schema::table('sale_lines', fn (Blueprint $t) => $t->dropColumn('qty_returned'));
        }
    }
};
