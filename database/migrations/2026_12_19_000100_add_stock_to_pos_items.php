<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Till items can keep a stock count (bottled drinks, packets…); the rest, like cooked food, are not counted.
     * Every change to a count is a movement, so the stock on any past day can be worked out.
     */
    public function up(): void
    {
        Schema::table('pos_items', function (Blueprint $table) {
            $table->boolean('track_stock')->default(false)->after('price');
            // Signed: a sale is never refused, so a count that was not kept up to date can go below zero.
            $table->integer('stock')->default(0)->after('track_stock');
        });

        Schema::create('pos_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->integer('quantity');
            $table->foreignId('bill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('bill_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['pos_item_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_stock_movements');

        Schema::table('pos_items', function (Blueprint $table) {
            $table->dropColumn(['track_stock', 'stock']);
        });
    }
};
