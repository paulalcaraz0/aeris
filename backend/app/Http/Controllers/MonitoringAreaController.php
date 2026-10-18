<?php

namespace App\Http\Controllers;

use App\Models\MonitoringArea;
use Illuminate\Http\Request;

class MonitoringAreaController extends Controller
{
    public function index()
    {
        return MonitoringArea::with('densityThresholds')->latest()->get();
    }

    public function store(Request $request)
    {
        return response()->json(MonitoringArea::create($request->validate(['name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string'], 'is_active' => ['sometimes', 'boolean']])), 201);
    }

    public function update(Request $request, MonitoringArea $monitoringArea)
    {
        $monitoringArea->update($request->validate(['name' => ['sometimes', 'string', 'max:255'], 'description' => ['nullable', 'string'], 'is_active' => ['sometimes', 'boolean']]));

        return $monitoringArea;
    }

    public function destroy(MonitoringArea $monitoringArea)
    {
        abort_if($monitoringArea->videoUploads()->where('status', 'processing')->exists(), 409, 'Wait for this area’s analyses to finish before removing it.');
        $monitoringArea->delete();

        return response()->noContent();
    }
}
