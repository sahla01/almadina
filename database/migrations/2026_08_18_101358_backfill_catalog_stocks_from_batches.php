<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $batches = DB::table('catalog_batches')
            ->whereNull('catalog_stock_id')
            ->orderBy('id')
            ->get();

        foreach ($batches as $batch) {
            $stockNumber = (string) $batch->batch_number;
            $suffix = 0;

            while (DB::table('catalog_stocks')->where('stock_number', $stockNumber)->exists()) {
                $suffix++;
                $stockNumber = $batch->batch_number.'-'.$suffix;
            }

            $stockId = DB::table('catalog_stocks')->insertGetId([
                'stock_number' => $stockNumber,
                'branch_id' => $batch->branch_id,
                'distribution_date' => $batch->distribution_date,
                'notes' => $batch->notes,
                'created_by' => $batch->created_by,
                'created_at' => $batch->created_at,
                'updated_at' => $batch->updated_at,
            ]);

            DB::table('catalog_batches')
                ->where('id', $batch->id)
                ->update(['catalog_stock_id' => $stockId]);
        }
    }

    public function down(): void
    {
        DB::table('catalog_batches')->update(['catalog_stock_id' => null]);
        DB::table('catalog_stocks')->delete();
    }
};
