
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_stock_out_updates', function (Blueprint $table) {
            $table->id();

            $table->foreignId('catalog_id')
                ->constrained('catalogs')
                ->cascadeOnDelete();

            $table->date('update_date');

            $table->json('out_of_stock_codes');

            $table->text('notes')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();

            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['catalog_id', 'update_date'],
                'daily_stock_catalog_date_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_stock_out_updates');
    }
};
