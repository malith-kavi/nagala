<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * group_id ties together the bookings one guest made for several cottages at once: every
     * booking in the group, the first (lead) one included, holds the lead's id, and the group
     * shares one room bill on the lead. A booking on its own keeps null.
     *
     * The discount given on the room price when the booking was made. total_price stays what
     * the guest pays (after the discount); the full price is total_price + discount_amount.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->after('package_id')->constrained('bookings')->nullOnDelete();
            $table->string('discount_type', 10)->nullable()->after('rate_per_night');
            $table->unsignedInteger('discount_value')->default(0)->after('discount_type');
            $table->unsignedInteger('discount_amount')->default(0)->after('discount_value');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
            $table->dropColumn(['discount_type', 'discount_value', 'discount_amount']);
        });
    }
};
