<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('opening_stock_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('opening_stock_id')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('catalog_id');
            $table->integer('quantity')->default(0);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('opening_stock_histories');
    }
};
