<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_activities', function (Blueprint $table) {
            $table->id();

            $table->string('code')->nullable()->index();

            $table->unsignedBigInteger('salesman_id')->index();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->unsignedBigInteger('catalog_id')->index();

            // customer | my_stock
            $table->string('source', 20)->index();

            // return | damage | loss
            $table->string('activity_type', 20)->index();

            $table->unsignedInteger('quantity');
            $table->string('image_path')->nullable();
            $table->text('notes')->nullable();

            $table->timestamp('activity_at')->index();

            // Link to the original record (customer_catalog_returns,
            // salesman_catalog_returns, customer_catalog_damages)
            $table->string('recordable_type')->nullable();
            $table->unsignedBigInteger('recordable_id')->nullable();

            $table->timestamps();

            // Same original record can never be logged twice
            $table->unique(['recordable_type', 'recordable_id'], 'catalog_activities_recordable_unique');

            $table->index(['salesman_id', 'source', 'activity_type', 'activity_at'], 'catalog_activities_list_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_activities');
    }
};
