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
        $now = now()->toDateTimeString();

        DB::table('customer_catalog_damages')
            ->where('status', 'reported')
            ->update([
                'status' => 'handed_over',
                'handed_over_at' => DB::raw("COALESCE(handed_over_at, reported_at, created_at, '{$now}')"),
            ]);

        Schema::table('customer_catalog_damages', function (Blueprint $table) {
            $table->string('status')->default('handed_over')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_catalog_damages', function (Blueprint $table) {
            $table->string('status')->default('reported')->change();
        });
    }
};
