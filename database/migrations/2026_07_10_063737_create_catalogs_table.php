<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_category_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code')->unique(); // Manual Series Code entered by the user (Ex: 1001, 1002, etc.)
            $table->text('description')->nullable();
            $table->string('version')->nullable();
            $table->string('status')->default('active')->index();
            $table->string('image_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogs');
    }
};
