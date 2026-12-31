<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalogs', function (Blueprint $table) {
            $table->integer('total_colour_count')
                ->default(25)
                ->after('code')
                ->change();

            $table->boolean('priority')
                ->default(false)
                ->after('total_colour_count');
        });
    }

    public function down(): void
    {
        Schema::table('catalogs', function (Blueprint $table) {
            $table->dropColumn('priority');
        });
    }
};
