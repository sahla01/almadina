<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salesman_weekly_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salesman_id')->constrained('salesmen')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1=Mon … 7=Sun (ISO-8601)
            $table->foreignId('route_id')->constrained('routes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['salesman_id', 'day_of_week']);
            $table->index(['route_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salesman_weekly_routes');
    }
};
