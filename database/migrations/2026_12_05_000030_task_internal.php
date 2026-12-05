<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Tasks for the internal team (no customer): task_for = 'internal', with the item (name, barcode or serial) the work is about. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            if (!Schema::hasColumn('tasks', 'task_for')) {
                $t->string('task_for', 10)->default('customer');
            }
            if (!Schema::hasColumn('tasks', 'item_ref')) {
                $t->string('item_ref', 150)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            foreach (['task_for', 'item_ref'] as $c) {
                if (Schema::hasColumn('tasks', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
