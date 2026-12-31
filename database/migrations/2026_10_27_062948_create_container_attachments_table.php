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
        Schema::create('container_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('container_id')
                ->constrained('containers')
                ->cascadeOnDelete();

            $table->string('file_path');
            $table->string('original_name');
            $table->string('file_type', 10); // image or pdf
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('container_attachments');
    }
};
