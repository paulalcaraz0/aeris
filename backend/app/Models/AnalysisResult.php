<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnalysisResult extends Model
{
    use HasFactory;

    protected $fillable = ['video_upload_id', 'overall_density', 'total_detections', 'total_frames_processed', 'average_confidence', 'model_name', 'raw_summary', 'unique_pedestrians', 'unique_vehicles', 'total_frames_tracked', 'tracking_method'];

    protected function casts(): array
    {
        return ['average_confidence' => 'float', 'raw_summary' => 'array', 'unique_pedestrians' => 'integer', 'unique_vehicles' => 'integer', 'total_frames_tracked' => 'integer'];
    }

    public function videoUpload(): BelongsTo
    {
        return $this->belongsTo(VideoUpload::class);
    }

    public function gridCells(): HasMany
    {
        return $this->hasMany(GridDensityCell::class);
    }

    public function detections(): HasMany
    {
        return $this->hasMany(Detection::class);
    }
}
