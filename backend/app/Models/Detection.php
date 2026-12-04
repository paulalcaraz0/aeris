<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Detection extends Model
{
    use HasFactory;

    protected $fillable = ['analysis_result_id', 'object_class', 'confidence', 'frame_number', 'grid_row', 'grid_column', 'bounding_box', 'track_id'];

    protected function casts(): array
    {
        return ['confidence' => 'float', 'bounding_box' => 'array'];
    }

    public function analysisResult(): BelongsTo
    {
        return $this->belongsTo(AnalysisResult::class);
    }
}
