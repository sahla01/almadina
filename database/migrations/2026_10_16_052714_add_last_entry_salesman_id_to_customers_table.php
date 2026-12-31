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
        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('last_entry_salesman_id')
                ->nullable()
                ->after('salesman_id')
                ->constrained('salesmen')
                ->nullOnDelete();
        });

        $customers = DB::table('customers')->select('id', 'salesman_id', 'registered_by')->get();

        foreach ($customers as $customer) {
            $latestVisit = DB::table('visits')
                ->where('customer_id', $customer->id)
                ->orderByDesc('visit_date')
                ->orderByDesc('id')
                ->value('salesman_id');

            $latestDispatch = DB::table('catalog_dispatches')
                ->where('customer_id', $customer->id)
                ->orderByDesc('dispatched_at')
                ->orderByDesc('id')
                ->value('salesman_id');

            $salesmanId = $latestVisit ?: $latestDispatch;

            if (! $salesmanId && $customer->registered_by) {
                $salesmanId = DB::table('salesmen')->where('user_id', $customer->registered_by)->value('id');
            }

            if (! $salesmanId) {
                $salesmanId = $customer->salesman_id;
            }

            if ($salesmanId) {
                DB::table('customers')->where('id', $customer->id)->update([
                    'last_entry_salesman_id' => $salesmanId,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropForeign(['last_entry_salesman_id']);
            $table->dropColumn('last_entry_salesman_id');
        });
    }
};
