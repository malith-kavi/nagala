<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // A photo for each till item, stored in public/uploads/pos-items and shown on the New sale cards.
    public function up(): void
    {
        Schema::table('pos_items', function (Blueprint $table) {
            $table->string('cover_image')->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('pos_items', function (Blueprint $table) {
            $table->dropColumn('cover_image');
        });
    }
};
