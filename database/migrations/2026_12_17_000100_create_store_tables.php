<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Raw stock the cottage buys (rice, gas, cleaning supplies…). Purchases are only ever added.
        Schema::create('store_items', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('unit', 30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('store_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->unsignedInteger('cost');
            $table->date('purchased_on')->index();
            $table->string('supplier', 120)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_entries');
        Schema::dropIfExists('store_items');
    }
};
