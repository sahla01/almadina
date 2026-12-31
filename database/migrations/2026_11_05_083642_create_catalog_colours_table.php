<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_colours', function (Blueprint $table) {
            $table->id();

            $table->foreignId('catalog_id')
                ->constrained('catalogs')
                ->cascadeOnDelete();

            $table->string('colour_code', 100);
            $table->string('status')->default('active')->index();
            $table->timestamps();

            $table->unique(
                ['catalog_id', 'colour_code'],
                'catalog_colour_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_colours');
    }
};
