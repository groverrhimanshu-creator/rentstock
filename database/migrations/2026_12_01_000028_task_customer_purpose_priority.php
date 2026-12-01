<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Tasks: the customer the task is for, the purpose, the priority, and "given to everybody" (assigned_all: 1 = all staff, 2 = all admins). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            if (!Schema::hasColumn('tasks', 'customer_id')) {
                $t->unsignedBigInteger('customer_id')->nullable()->index();
            }
            if (!Schema::hasColumn('tasks', 'purpose')) {
                $t->string('purpose', 40)->nullable();
            }
            if (!Schema::hasColumn('tasks', 'priority')) {
                $t->string('priority', 10)->default('Normal');
            }
            if (!Schema::hasColumn('tasks', 'assigned_all')) {
                $t->unsignedTinyInteger('assigned_all')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            foreach (['customer_id', 'purpose', 'priority', 'assigned_all'] as $c) {
                if (Schema::hasColumn('tasks', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
