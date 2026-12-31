<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->convertTimezone('visits', 'visit_date', 'Asia/Kolkata', 'UTC');
        $this->convertTimezone('catalog_dispatches', 'dispatched_at', 'Asia/Kolkata', 'UTC');
    }

    public function down(): void
    {
        $this->convertTimezone('visits', 'visit_date', 'UTC', 'Asia/Kolkata');
        $this->convertTimezone('catalog_dispatches', 'dispatched_at', 'UTC', 'Asia/Kolkata');
    }

    private function convertTimezone(string $table, string $column, string $fromTimezone, string $toTimezone): void
    {
        DB::table($table)
            ->select(['id', $column])
            ->whereNotNull($column)
            ->orderBy('id')
            ->chunk(500, function ($rows) use ($table, $column, $fromTimezone, $toTimezone): void {
                foreach ($rows as $row) {
                    $timestamp = CarbonImmutable::parse($row->{$column}, $fromTimezone)
                        ->setTimezone($toTimezone)
                        ->format('Y-m-d H:i:s');

                    DB::table($table)
                        ->where('id', $row->id)
                        ->update([$column => $timestamp]);
                }
            });
    }
};
