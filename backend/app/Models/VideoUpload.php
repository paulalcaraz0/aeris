<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class VideoUpload extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'monitoring_area_id', 'original_filename', 'storage_path', 'mime_type', 'file_size', 'status', 'processing_parameters', 'submitted_at', 'processed_at', 'error_message', 'processing_job_id', 'processing_started_at', 'recording_metadata'];

    protected function casts(): array
    {
        return ['processing_parameters' => 'array', 'recording_metadata' => 'array', 'submitted_at' => 'datetime', 'processed_at' => 'datetime', 'processing_started_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function monitoringArea(): BelongsTo
    {
        return $this->belongsTo(MonitoringArea::class);
    }

    public function analysisResult(): HasOne
    {
        return $this->hasOne(AnalysisResult::class);
    }
}
