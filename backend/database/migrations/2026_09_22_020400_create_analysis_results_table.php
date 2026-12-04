<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analysis_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('video_upload_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('overall_density');
            $table->unsignedInteger('total_detections')->default(0);
            $table->unsignedInteger('total_frames_processed')->default(0);
            $table->decimal('average_confidence', 5, 4)->nullable();
            $table->string('model_name')->nullable();
            $table->json('raw_summary')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analysis_results');
    }
};
