<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('account_number', 40)->nullable()->unique()->after('apartment_number');
            $table->string('address')->nullable()->after('account_number');
            $table->string('registration_status', 20)->default('approved')->after('is_active');
            $table->string('receipt_code', 20)->nullable()->after('registration_status');
            $table->timestamp('phone_verified_at')->nullable()->after('receipt_code');

            $table->index(['role', 'registration_status']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role', 'registration_status']);
            $table->dropUnique(['account_number']);
            $table->dropColumn([
                'account_number',
                'address',
                'registration_status',
                'receipt_code',
                'phone_verified_at',
            ]);
        });
    }
};
