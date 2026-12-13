<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // A second nightly rate for stays sold through Booking.com, and a record of where each booking came from.
    public function up(): void
    {
        Schema::table('cottages', function (Blueprint $table) {
            $table->unsignedInteger('booking_com_price_per_night')->nullable()->after('price_per_night');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('source', 20)->default('local')->index()->after('status');
            $table->unsignedInteger('rate_per_night')->nullable()->after('total_price');
            $table->string('external_reference', 60)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'rate_per_night', 'external_reference']);
        });

        Schema::table('cottages', function (Blueprint $table) {
            $table->dropColumn('booking_com_price_per_night');
        });
    }
};
