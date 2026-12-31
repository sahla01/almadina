
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('container_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('container_id')
                ->constrained('containers')
                ->cascadeOnDelete();

            $table->foreignId('catalog_id')
                ->constrained('catalogs')
                ->restrictOnDelete();

            // Example: ["4", "9", "15"]
            $table->json('colour_codes');

            $table->unsignedInteger('rolls')->default(0);

            $table->timestamps();

            $table->index(['container_id', 'catalog_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('container_items');
    }
};
