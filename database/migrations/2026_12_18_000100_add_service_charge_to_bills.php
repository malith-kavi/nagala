<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Service charge, a percentage of the bill after its discount. The rate is copied from the
     * settings when the bill is opened, so changing the setting never alters a bill already
     * rung up. Bills made before this have a rate of 0 and keep their totals.
     */
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->unsignedTinyInteger('service_charge_rate')->default(0)->after('discount_amount');
            $table->unsignedInteger('service_charge_amount')->default(0)->after('service_charge_rate');
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn(['service_charge_rate', 'service_charge_amount']);
        });
    }
};
