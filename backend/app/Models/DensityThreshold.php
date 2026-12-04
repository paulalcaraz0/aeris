<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DensityThreshold extends Model
{
    use HasFactory;

    protected $fillable = ['monitoring_area_id', 'classification', 'minimum_count', 'maximum_count', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function monitoringArea(): BelongsTo { return $this->belongsTo(MonitoringArea::class); }
}
