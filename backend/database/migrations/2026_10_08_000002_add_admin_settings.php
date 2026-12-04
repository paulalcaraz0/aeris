<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('dashboard_preferences')->nullable();
            $table->string('profile_photo_path')->nullable();
        });
        Schema::table('density_thresholds', fn (Blueprint $table) => $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('density_thresholds', fn (Blueprint $table) => $table->dropConstrainedForeignId('updated_by'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['dashboard_preferences', 'profile_photo_path']));
    }
};
