<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('simulator_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resource_type_id')->constrained()->cascadeOnDelete();
            $table->decimal('initial_reading', 12, 3)->default(0);
            $table->decimal('base_daily_usage', 10, 3)->default(0);
            $table->unsignedInteger('variation_percent')->default(10);
            $table->decimal('seasonality_factor', 5, 2)->default(1);
            $table->boolean('auto_enabled')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'resource_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulator_profiles');
    }
};
