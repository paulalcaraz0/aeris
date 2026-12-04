<?php

namespace App\Services;

use App\Models\DensityThreshold;

class DensityClassifier
{
    public function classify(int $count, ?int $monitoringAreaId = null): string
    {
        $query = DensityThreshold::query()->where('is_active', true);
        if ($monitoringAreaId !== null) {
            $areaThresholds = (clone $query)->where('monitoring_area_id', $monitoringAreaId)->orderBy('minimum_count')->get();
            if ($areaThresholds->isNotEmpty()) {
                return $this->match($count, $areaThresholds);
            }
        }

        $globalThresholds = $query->whereNull('monitoring_area_id')->orderBy('minimum_count')->get();
        if ($globalThresholds->isNotEmpty()) {
            return $this->match($count, $globalThresholds);
        }

        return match (true) {
            $count >= 10 => 'High',
            $count >= 5 => 'Medium',
            default => 'Low',
        };
    }

    private function match(int $count, $thresholds): string
    {
        foreach ($thresholds as $threshold) {
            if ($count >= $threshold->minimum_count && ($threshold->maximum_count === null || $count <= $threshold->maximum_count)) {
                return $threshold->classification;
            }
        }

        return 'Low';
    }
}
