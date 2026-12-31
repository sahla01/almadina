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
        Schema::table('catalog_allocations', function (Blueprint $table): void {
            $table->string('source_type')
                ->default('godown')
                ->index()
                ->after('catalog_batch_id');
        });

        DB::table('catalog_allocations')
            ->join('catalog_batches', 'catalog_batches.id', '=', 'catalog_allocations.catalog_batch_id')
            ->where('catalog_batches.batch_number', 'like', 'OPENING-RETURN-S%')
            ->update(['catalog_allocations.source_type' => 'opening_return']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('catalog_allocations', function (Blueprint $table): void {
            $table->dropIndex(['source_type']);
            $table->dropColumn('source_type');
        });
    }
};
