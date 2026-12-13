<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The menu price of an item whose price the cashier changed for one order, so the bill
     * shows what was overridden. Null when the line was sold at the menu price.
     */
    public function up(): void
    {
        Schema::table('bill_items', function (Blueprint $table) {
            $table->unsignedInteger('list_price')->nullable()->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('bill_items', function (Blueprint $table) {
            $table->dropColumn('list_price');
        });
    }
};
