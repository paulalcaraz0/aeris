<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GridDensityCell extends Model
{
    use HasFactory;

    protected $fillable = ['analysis_result_id', 'row', 'column', 'detection_count', 'density_classification'];

    public function analysisResult(): BelongsTo { return $this->belongsTo(AnalysisResult::class); }
}
