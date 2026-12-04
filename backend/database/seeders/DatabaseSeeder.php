<?php

namespace Database\Seeders;

use App\Models\DensityThreshold;
use App\Models\MonitoringArea;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $area = MonitoringArea::updateOrCreate(['name' => 'BSU Alangilan Campus'], ['description' => 'Default monitoring area for the campus.', 'is_active' => true]);
        foreach ([['Low', 0, 4], ['Medium', 5, 9], ['High', 10, null]] as [$classification, $minimum, $maximum]) {
            DensityThreshold::updateOrCreate(['monitoring_area_id' => $area->id, 'classification' => $classification], ['minimum_count' => $minimum, 'maximum_count' => $maximum, 'is_active' => true]);
        }
    }
}
