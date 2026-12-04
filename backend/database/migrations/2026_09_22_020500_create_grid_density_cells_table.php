<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('grid_density_cells', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('analysis_result_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('row');
            $table->unsignedTinyInteger('column');
            $table->unsignedInteger('detection_count')->default(0);
            $table->string('density_classification');
            $table->timestamps();
            $table->unique(['analysis_result_id', 'row', 'column']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grid_density_cells');
    }
};
