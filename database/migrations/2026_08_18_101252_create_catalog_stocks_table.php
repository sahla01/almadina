<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('stock_number')->unique();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->date('distribution_date')->nullable()->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('catalog_batches', function (Blueprint $table) {
            $table->foreignId('catalog_stock_id')
                ->nullable()
                ->after('id')
                ->constrained('catalog_stocks')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('catalog_stock_id');
        });

        Schema::dropIfExists('catalog_stocks');
    }
};
