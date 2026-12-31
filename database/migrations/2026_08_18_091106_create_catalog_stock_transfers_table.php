<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_number')->unique();
            $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->date('transfer_date')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['from_branch_id', 'transfer_date'], 'cst_from_date_idx');
            $table->index(['to_branch_id', 'transfer_date'], 'cst_to_date_idx');
        });

        Schema::create('catalog_stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_stock_transfer_id')
                ->constrained('catalog_stock_transfers')
                ->cascadeOnDelete();
            $table->foreignId('catalog_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->foreignId('destination_catalog_batch_id')->nullable();
            $table->foreign('destination_catalog_batch_id', 'csti_dest_batch_fk')
                ->references('id')
                ->on('catalog_batches')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['catalog_stock_transfer_id', 'catalog_id'], 'csti_transfer_catalog_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_stock_transfer_items');
        Schema::dropIfExists('catalog_stock_transfers');
    }
};
