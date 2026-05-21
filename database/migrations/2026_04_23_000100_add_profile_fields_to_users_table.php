<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 20)->default('resident')->after('password');
            $table->string('apartment_number', 20)->nullable()->after('role');
            $table->unsignedInteger('floor')->nullable()->after('apartment_number');
            $table->decimal('area_m2', 8, 2)->nullable()->after('floor');
            $table->string('phone', 30)->nullable()->after('area_m2');
            $table->boolean('is_active')->default(true)->after('phone');

            $table->index(['role', 'apartment_number']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role', 'apartment_number']);
            $table->dropColumn([
                'role',
                'apartment_number',
                'floor',
                'area_m2',
                'phone',
                'is_active',
            ]);
        });
    }
};
