<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * usd_rate: the LKR to USD rate entered on a bill, so its total can also be shown in dollars.
     * is_advance: a payment taken before checkout as an advance, labelled so on the bill.
     */
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->decimal('usd_rate', 10, 2)->nullable()->after('paid_amount');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('is_advance')->default(false)->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn('usd_rate');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('is_advance');
        });
    }
};
