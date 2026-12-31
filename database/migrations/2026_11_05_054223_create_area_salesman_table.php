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
        if (! Schema::hasTable('area_salesman')) {
            Schema::create('area_salesman', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('salesman_id')->constrained('salesmen')->cascadeOnDelete();
                $table->foreignId('area_id')->constrained('areas')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['salesman_id', 'area_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('area_salesman');
    }
};
