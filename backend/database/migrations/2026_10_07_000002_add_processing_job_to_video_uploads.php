<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_uploads', fn (Blueprint $table) => $table->string('processing_job_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('video_uploads', fn (Blueprint $table) => $table->dropColumn('processing_job_id'));
    }
};
