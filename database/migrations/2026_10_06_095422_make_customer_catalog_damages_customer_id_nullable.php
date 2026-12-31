<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_catalog_damages', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('customer_catalog_damages')->whereNull('customer_id')->exists()) {
            throw new RuntimeException('Cannot make customer_id required while salesman damage/loss records exist.');
        }

        Schema::table('customer_catalog_damages', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable(false)->change();
        });
    }
};
