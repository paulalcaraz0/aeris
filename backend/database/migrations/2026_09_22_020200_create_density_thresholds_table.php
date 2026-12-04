<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('density_thresholds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monitoring_area_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('classification');
            $table->unsignedInteger('minimum_count');
            $table->unsignedInteger('maximum_count')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['monitoring_area_id', 'classification']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('density_thresholds');
    }
};
