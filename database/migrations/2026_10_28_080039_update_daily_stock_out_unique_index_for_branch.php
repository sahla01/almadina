<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_stock_out_updates', function (Blueprint $table) {
            // Preserve an index for the catalog foreign key.
            $table->index(
                'catalog_id',
                'daily_stock_out_catalog_fk_index'
            );
        });

        Schema::table('daily_stock_out_updates', function (Blueprint $table) {
            // Remove the old catalog + date unique index.
            $table->dropUnique('daily_stock_catalog_date_unique');

            // Allow one record per branch, catalog and date.
            $table->unique(
                ['branch_id', 'catalog_id', 'update_date'],
                'daily_stock_branch_catalog_date_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('daily_stock_out_updates', function (Blueprint $table) {
            $table->dropUnique(
                'daily_stock_branch_catalog_date_unique'
            );

            $table->unique(
                ['catalog_id', 'update_date'],
                'daily_stock_catalog_date_unique'
            );

            $table->dropIndex('daily_stock_out_catalog_fk_index');
        });
    }
};
