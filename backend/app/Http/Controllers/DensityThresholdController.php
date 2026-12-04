<?php

namespace App\Http\Controllers;

use App\Models\DensityThreshold;
use Illuminate\Http\Request;

class DensityThresholdController extends Controller
{
    public function index() { return DensityThreshold::with('monitoringArea')->orderBy('monitoring_area_id')->orderBy('minimum_count')->get(); }
    public function store(Request $request) { return response()->json(DensityThreshold::create($this->validated($request)), 201); }
    public function update(Request $request, DensityThreshold $densityThreshold) { $densityThreshold->update($this->validated($request, false)); return $densityThreshold; }
    public function destroy(DensityThreshold $densityThreshold) { $densityThreshold->delete(); return response()->noContent(); }
    private function validated(Request $request, bool $required = true): array { $rule = $required ? 'required' : 'sometimes'; return $request->validate(['monitoring_area_id' => ['nullable', 'exists:monitoring_areas,id'], 'classification' => [$rule, 'in:Low,Medium,High'], 'minimum_count' => [$rule, 'integer', 'min:0'], 'maximum_count' => ['nullable', 'integer', 'min:0'], 'is_active' => ['sometimes', 'boolean']]); }
}
