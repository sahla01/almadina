<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            if (! Schema::hasColumn('containers', 'loading_date')) {
                $table->date('loading_date')->nullable();
            }

            if (! Schema::hasColumn('containers', 'branch')) {
                $table->string('branch', 100)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            if (Schema::hasColumn('containers', 'loading_date')) {
                $table->dropColumn('loading_date');
            }

            if (Schema::hasColumn('containers', 'branch')) {
                $table->dropColumn('branch');
            }
        });
    }
};
