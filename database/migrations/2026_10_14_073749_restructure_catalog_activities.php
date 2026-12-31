<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pazhaya per-record table drop cheyyunnu (backfill command veendum fill cheyyum)
        Schema::dropIfExists('catalog_activities');

        // Oru submit = oru row
        Schema::create('catalog_activities', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable()->unique();
            $table->unsignedBigInteger('salesman_id')->index();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->string('source', 20)->index(); // customer | my_stock
            $table->timestamp('activity_at')->index();
            $table->timestamps();

            $table->index(['salesman_id', 'source', 'activity_at'], 'catalog_activities_list_index');
        });

        // Oro catalog-inte return / damage / loss lines
        Schema::create('catalog_activity_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_activity_id')
                ->constrained('catalog_activities')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('catalog_id')->index();
            $table->unsignedBigInteger('catalog_allocation_id')->nullable();
            $table->string('activity_type', 20)->index(); // return | damage | loss
            $table->unsignedInteger('quantity');
            $table->json('images')->nullable();
            $table->text('notes')->nullable();
            $table->string('recordable_type')->nullable();
            $table->unsignedBigInteger('recordable_id')->nullable();
            $table->timestamps();

            $table->unique(['recordable_type', 'recordable_id'], 'catalog_activity_items_recordable_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_activity_items');
        Schema::dropIfExists('catalog_activities');
    }
};
