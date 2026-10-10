<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analysis_results', function (Blueprint $table): void {
            $table->unsignedInteger('unique_pedestrians')->nullable();
            $table->unsignedInteger('unique_vehicles')->nullable();
            $table->unsignedInteger('total_frames_tracked')->nullable();
            $table->string('tracking_method')->nullable();
        });
        Schema::table('detections', function (Blueprint $table): void {
            $table->unsignedBigInteger('track_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('detections', fn (Blueprint $table) => $table->dropColumn('track_id'));
        Schema::table('analysis_results', fn (Blueprint $table) => $table->dropColumn(['unique_pedestrians', 'unique_vehicles', 'total_frames_tracked', 'tracking_method']));
    }
};
