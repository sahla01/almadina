
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('containers', function (Blueprint $table) {
            $table->id();

            $table->string('container_no', 50)->unique();

            // Approximate arrival date
            $table->date('eta_date')->nullable();

            $table->enum('status', [
                'ordered',
                'loading',
                'at_sea',
                'at_port',
                'arrived',
            ])->default('ordered');

            $table->text('note')->nullable();

            $table->timestamp('arrived_at')->nullable();

            // Nullable updater ID. Add a foreign key if you confirm
            // which table stores your admin users.
            $table->unsignedBigInteger('updated_by')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('containers');
    }
};
