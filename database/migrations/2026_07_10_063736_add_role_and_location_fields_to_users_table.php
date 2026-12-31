<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->nullable()->after('id'); // Super Admin, Admin (no branch restriction), Manager, SalesMen, Warehouse.
            $table->foreignId('country_id')->nullable()->after('role')->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('country_id')->constrained()->nullOnDelete();
            $table->string('phone')->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('password')->index();
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('country_id');
            $table->dropColumn(['role', 'phone', 'is_active', 'last_login_at']);
        });
    }
};
