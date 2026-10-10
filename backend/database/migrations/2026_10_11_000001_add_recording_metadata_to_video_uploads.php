<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_uploads', function (Blueprint $table): void {
            $table->json('recording_metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('video_uploads', fn (Blueprint $table) => $table->dropColumn('recording_metadata'));
    }
};
