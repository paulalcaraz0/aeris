<?php

namespace App\Http\Controllers;

use App\Models\MonitoringArea;
use App\Models\VideoUpload;
use App\Services\DensityClassifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class UserDashboardController extends DashboardController
{
    protected function uploads(Request $request): Builder
    {
        return parent::uploads($request)->where('user_id', $request->user()->id);
    }

    protected function authorizeDetail(Request $request, VideoUpload $videoUpload): void
    {
        abort_unless($videoUpload->user_id === $request->user()->id, 403);
    }

    public function summary(Request $request)
    {
        $uploads = $this->uploads($request);
        $recent = (clone $uploads)->with(['monitoringArea', 'analysisResult'])->latest('submitted_at')->latest('id')->limit(5)->get();

        return [
            'total_uploads' => $request->user()->videoUploads()->count(),
            'completed_analyses' => $request->user()->videoUploads()->where('status', 'completed')->count(),
            'processing_analyses' => $request->user()->videoUploads()->where('status', 'processing')->count(),
            'filtered_uploads' => (clone $uploads)->count(),
            'recent_analyses' => $recent->map(fn ($upload) => $this->analysisRow($upload)),
            'latest_completed_id' => (clone $uploads)->where('status', 'completed')->latest('submitted_at')->latest('id')->value('id'),
            'scope' => 'personal',
        ];
    }


    public function analyses(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:uploaded,processing,completed,failed'],
            'density' => ['nullable', 'in:Low,Medium,High'],
            'date_range' => ['nullable', 'in:all,today,last7,last30'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->uploads($request)->with(['monitoringArea', 'analysisResult' => fn ($q) => $q->select(
            'id', 'video_upload_id', 'unique_pedestrians', 'unique_vehicles', 'total_frames_processed', 'overall_density', 'total_detections', 'tracking_method'
        )]);
        $range = $filters['date_range'] ?? 'all';
        if ($range !== 'all') {
            $days = $range === 'last30' ? 29 : ($range === 'last7' ? 6 : 0);
            $query->whereDate('submitted_at', '>=', now()->subDays($days)->toDateString())
                ->whereDate('submitted_at', '<=', now()->toDateString());
        }
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['search'])) {
            $term = trim($filters['search']);
            $query->where(function ($q) use ($term): void {
                $q->whereLike('original_filename', '%'.$term.'%')
                    ->orWhereLike('recording_metadata->title', '%'.$term.'%')
                    ->orWhereHas('monitoringArea', fn ($area) => $area->whereLike('name', '%'.$term.'%'));
                if (preg_match('/^(?:AER-)?0*(\d+)$/i', $term, $matches)) {
                    $q->orWhere('id', (int) $matches[1]);
                }
            });
        }
        $query->latest('submitted_at')->latest('id');
        $classifications = [];
        $sampleSummaries = [];
        if ($filters['density'] ?? null) {
            // Filter on the same peak-frame classification displayed by Results, before pagination.
            $matching = $query->get()->filter(function ($upload) use ($filters, &$classifications, &$sampleSummaries): bool {
                $sampleSummaries[$upload->id] = $this->historySample($upload, $classifications);
                return $sampleSummaries[$upload->id]['density'] === $filters['density'];
            })->values();
            $page = max(1, (int) $request->input('page', 1));
            $rows = new \Illuminate\Pagination\LengthAwarePaginator($matching->forPage($page, 12)->values(), $matching->count(), 12, $page,
                ['path' => $request->url(), 'query' => $request->query()]);
        } else {
            $rows = $query->paginate(12);
        }
        $rows->through(function ($upload) use (&$classifications, &$sampleSummaries): array {
            $sample = $sampleSummaries[$upload->id] ?? $this->historySample($upload, $classifications);
            $row = $this->analysisRow($upload);
            return array_merge($row, $sample, ['title' => $upload->recording_metadata['title'] ?? null,
                'unique_pedestrians' => $upload->status === 'completed' ? $row['unique_pedestrians'] : null,
                'unique_vehicles' => $upload->status === 'completed' ? $row['unique_vehicles'] : null]);
        });
        $own = $request->user()->videoUploads();
        return array_merge($rows->toArray(), ['statistics' => [
            'total' => (clone $own)->count(), 'completed' => (clone $own)->where('status', 'completed')->count(),
            'processing' => (clone $own)->where('status', 'processing')->count(),
            'queued' => (clone $own)->where('status', 'uploaded')->count(),
        ]]);
    }

    private function historySample(VideoUpload $upload, array &$classifications): array
    {
        $result = $upload->analysisResult;
        if ($upload->status !== 'completed' || ! $result) {
            return ['density' => null, 'sample_frame' => null];
        }
        $frame = $result->detections()->selectRaw('frame_number, count(*) as total')->groupBy('frame_number')
            ->orderByDesc('total')->orderBy('frame_number')->value('frame_number') ?? 0;
        $counts = $result->detections()->where('frame_number', $frame)->selectRaw('grid_row, grid_column, count(*) as total')
            ->groupBy('grid_row', 'grid_column')->get();
        $levels = ['Low' => 0, 'Medium' => 0, 'High' => 0];
        $classifier = app(DensityClassifier::class);
        for ($row = 0; $row < 8; $row++) {
            for ($column = 0; $column < 8; $column++) {
                $count = (int) ($counts->first(fn ($cell) => (int) $cell->grid_row === $row && (int) $cell->grid_column === $column)?->total ?? 0);
                $key = ($upload->monitoring_area_id ?? 'global').':'.$count;
                $level = $classifications[$key] ??= $classifier->classify($count, $upload->monitoring_area_id);
                $levels[$level]++;
            }
        }
        $dominant = 'Low';
        foreach ($levels as $level => $count) {
            if ($count > $levels[$dominant]) {
                $dominant = $level;
            }
        }
        return ['density' => $dominant, 'sample_frame' => (int) $frame];
    }

    public function areas(Request $request)
    {
        return MonitoringArea::orderBy('name')->get(['id', 'name', 'is_active']);
    }

    public function detail(Request $request, VideoUpload $videoUpload)
    {
        $request->validate(['frame' => ['nullable', 'integer', 'min:0']]);
        $detail = parent::detail($request, $videoUpload);
        $detail['upload']['recording_metadata'] = $videoUpload->recording_metadata;
        $detail['upload']['uploaded_by'] = $videoUpload->user?->name;
        $detail['upload']['processing_parameters'] = $videoUpload->processing_parameters;
        $result = $detail['analysis'];
        if (! $result) {
            return $detail;
        }

        $raw = $videoUpload->analysisResult()->first(['raw_summary'])?->raw_summary ?? [];
        $detail['media'] = array_merge($raw['video_metadata'] ?? [], ['total_frames' => $raw['total_frames'] ?? null]);
        $stride = max(1, (int) ($videoUpload->processing_parameters['frame_sample_rate'] ?? 10));
        $lastFrame = max(0, ((int) $result->total_frames_processed - 1) * $stride);
        // Show a real sampled frame separately from the stored clip-wide grid.
        $frame = $result->detections()->selectRaw('frame_number, count(*) as total')
            ->groupBy('frame_number')->orderByDesc('total')->orderBy('frame_number')->value('frame_number') ?? 0;
        if ($request->filled('frame')) {
            $frame = (int) $request->input('frame');
            abort_if($frame > $lastFrame || $frame % $stride !== 0, 422, 'Choose a valid sampled frame.');
        }
        $counts = $result->detections()->where('frame_number', $frame)->selectRaw('grid_row, grid_column, count(*) as total')
            ->groupBy('grid_row', 'grid_column')->get();
        $classifier = app(DensityClassifier::class);
        $cells = [];
        for ($row = 0; $row < 8; $row++) {
            for ($column = 0; $column < 8; $column++) {
                $count = (int) ($counts->first(fn ($cell) => (int) $cell->grid_row === $row && (int) $cell->grid_column === $column)?->total ?? 0);
                $cells[] = ['row' => $row, 'column' => $column, 'detection_count' => $count,
                    'density_classification' => $classifier->classify($count, $videoUpload->monitoring_area_id)];
            }
        }
        $detail['snapshot'] = ['frame' => (int) $frame, 'total_detections' => $counts->sum('total'), 'grid_cells' => $cells,
            'previous_frame' => $frame > 0 ? max(0, $frame - $stride) : null,
            'next_frame' => $frame < $lastFrame ? $frame + $stride : null,
            'detections' => $result->detections()->where('frame_number', $frame)->orderBy('id')
                ->get(['object_class', 'confidence', 'track_id', 'grid_row', 'grid_column', 'bounding_box']),
        ];

        return $detail;
    }
}
