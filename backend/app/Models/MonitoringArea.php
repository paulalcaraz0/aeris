<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonitoringArea extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function videoUploads(): HasMany { return $this->hasMany(VideoUpload::class); }
    public function densityThresholds(): HasMany { return $this->hasMany(DensityThreshold::class); }
}
