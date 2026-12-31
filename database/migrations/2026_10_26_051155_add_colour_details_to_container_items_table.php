<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('container_items', function (Blueprint $table) {
            if (! Schema::hasColumn('container_items', 'colour_details')) {
                $table->json('colour_details')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('container_items', function (Blueprint $table) {
            if (Schema::hasColumn('container_items', 'colour_details')) {
                $table->dropColumn('colour_details');
            }
        });
    }
};

