<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customer_catalog_returns', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('salesman_id')->constrained('salesmen')->cascadeOnDelete();
            $table->foreignId('catalog_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_batch_id')->nullable()->constrained('catalog_batches')->nullOnDelete();
            $table->foreignId('catalog_allocation_id')->nullable()->constrained('catalog_allocations')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamp('returned_at')->useCurrent();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'catalog_id']);
            $table->index(['salesman_id', 'returned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_catalog_returns');
    }
};
