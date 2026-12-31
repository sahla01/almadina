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
        Schema::create('customer_catalog_damages', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('salesman_id')->nullable()->constrained('salesmen')->nullOnDelete();
            $table->foreignId('catalog_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_batch_id')->nullable()->constrained('catalog_batches')->nullOnDelete();
            $table->string('type')->default('damaged')->index(); // damaged, lost
            $table->unsignedInteger('quantity');
            $table->string('status')->default('reported')->index(); // reported, handed_over
            $table->timestamp('reported_at')->useCurrent();
            $table->timestamp('handed_over_at')->nullable();
            $table->foreignId('handed_over_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'type']);
            $table->index(['status', 'reported_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_catalog_damages');
    }
};
