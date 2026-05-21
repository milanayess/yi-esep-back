<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('meter_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resource_type_id')->constrained()->cascadeOnDelete();
            $table->date('reading_date');
            $table->decimal('reading_value', 12, 3);
            $table->decimal('volume', 12, 3)->default(0);
            $table->string('source', 20)->default('manual');
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'resource_type_id', 'reading_date']);
            $table->index(['reading_date', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_readings');
    }
};
