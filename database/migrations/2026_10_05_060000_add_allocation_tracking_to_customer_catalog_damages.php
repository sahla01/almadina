<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_allocations', function (Blueprint $table) {
            $table->unsignedInteger('damaged_quantity')->default(0)->after('consumed_quantity');
        });

        Schema::table('customer_catalog_damages', function (Blueprint $table) {
            $table->foreignId('catalog_allocation_id')
                ->nullable()
                ->after('catalog_batch_id')
                ->constrained('catalog_allocations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_catalog_damages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('catalog_allocation_id');
        });

        Schema::table('catalog_allocations', function (Blueprint $table) {
            $table->dropColumn('damaged_quantity');
        });
    }
};
