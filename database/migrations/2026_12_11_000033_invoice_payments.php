<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Part payments received against a sale or rental invoice (the invoice's "paid" total is the sum). */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('invoice_payments')) {
            Schema::create('invoice_payments', function (Blueprint $t) {
                $t->id();
                $t->string('doc_kind', 10);
                $t->unsignedBigInteger('doc_id');
                $t->string('doc_no', 40)->default('');
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->decimal('amount', 12, 2);
                $t->date('paid_on');
                $t->string('mode', 20)->default('Cash');
                $t->string('note', 255)->default('');
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['doc_kind', 'doc_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
    }
};
