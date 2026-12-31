<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_dispatches', function (Blueprint $table) {
            $table->id();
             $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salesman_id')->constrained('salesmen')->cascadeOnDelete();
            $table->foreignId('catalog_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_allocation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamp('dispatched_at')->useCurrent()->index();
            $table->text('notes')->nullable();
             $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->timestamps();

            $table->index(['salesman_id', 'dispatched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_dispatches');
    }
};
