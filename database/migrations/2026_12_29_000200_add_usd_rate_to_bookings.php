<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * usd_rate: the LKR to USD rate entered with a front-desk booking, for a guest who wants the
     * price in dollars too. The booking's room bill takes it when it opens (at check-in or an advance).
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('usd_rate', 10, 2)->nullable()->after('discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('usd_rate');
        });
    }
};
