<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('detections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('analysis_result_id')->constrained()->cascadeOnDelete();
            $table->string('object_class');
            $table->decimal('confidence', 5, 4);
            $table->unsignedInteger('frame_number')->nullable();
            $table->unsignedTinyInteger('grid_row');
            $table->unsignedTinyInteger('grid_column');
            $table->json('bounding_box')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detections');
    }
};
