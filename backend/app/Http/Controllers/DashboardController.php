<?php

namespace App\Http\Controllers;

use App\Models\AnalysisResult;
use App\Models\DensityThreshold;
use App\Models\MonitoringArea;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function summary(Request $request)
    {
        $uploads = $this->uploads($request);
        $completed = (clone $uploads)->where('status', 'completed');
        $recent = (clone $uploads)->with(['monitoringArea', 'analysisResult' => fn ($query) => $query->select('id', 'video_upload_id', 'overall_density', 'total_detections', 'total_frames_processed', 'model_name', 'unique_pedestrians', 'unique_vehicles', 'tracking_method')->withCount([
            'detections as pedestrians' => fn ($query) => $query->where('object_class', 'person'),
            'detections as vehicles' => fn ($query) => $query->whereIn('object_class', ['bicycle', 'car', 'motorcycle', 'bus', 'truck']),
        ])])->latest('submitted_at')->latest('id')->limit(5)->get();

        return [
            'total_users' => User::count(),
            'total_uploads' => (clone $uploads)->count(),
            'total_uploads_unfiltered' => VideoUpload::count(),
            'completed_analyses' => $completed->count(),
            'processing_analyses' => (clone $uploads)->where('status', 'processing')->count(),
            'pending_analyses' => (clone $uploads)->where('status', 'uploaded')->count(),
            'failed_analyses' => (clone $uploads)->where('status', 'failed')->count(),
            'density_breakdown' => AnalysisResult::query()->whereIn('video_upload_id', (clone $completed)->select('id'))->selectRaw('overall_density, count(*) as total')->groupBy('overall_density')->pluck('total', 'overall_density'),
            'recent_analyses' => $recent->map(fn ($upload) => $this->analysisRow($upload)),
            'processing_queue' => (clone $uploads)->where('status', 'processing')->with('monitoringArea')->oldest('submitted_at')->get()->map(fn ($upload) => $this->analysisRow($upload)),
            'scope' => 'workspace',
            'processor_mode' => config('services.ai.mode', 'demo'),
        ];
    }

    public function analyses(Request $request)
    {
        $request->validate(['search' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', 'in:uploaded,processing,completed,failed']]);
        $rows = $this->uploads($request)->with(['monitoringArea', 'analysisResult' => fn ($query) => $query->select('id', 'video_upload_id', 'overall_density', 'total_detections', 'total_frames_processed', 'model_name', 'unique_pedestrians', 'unique_vehicles', 'tracking_method')->withCount([
            'detections as pedestrians' => fn ($query) => $query->where('object_class', 'person'),
            'detections as vehicles' => fn ($query) => $query->whereIn('object_class', ['bicycle', 'car', 'motorcycle', 'bus', 'truck']),
        ])])->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = $request->string('search')->toString();
                $query->where(function ($query) use ($term) {
                    $query->where('original_filename', 'like', '%'.$term.'%');
                    if (preg_match('/^(?:AER-)?0*(\d+)$/i', $term, $matches)) {
                        $query->orWhere('id', (int) $matches[1]);
                    }
                });
            })->latest('submitted_at')->latest('id')->paginate(5);
        $rows->through(fn ($upload) => $this->analysisRow($upload));

        return $rows;
    }

    public function detail(Request $request, VideoUpload $videoUpload)
    {
        $this->authorizeDetail($request, $videoUpload);
        $videoUpload->load('monitoringArea');
        $result = $videoUpload->analysisResult()->first(['id', 'video_upload_id', 'overall_density', 'total_detections', 'total_frames_processed', 'average_confidence', 'model_name', 'unique_pedestrians', 'unique_vehicles', 'tracking_method', 'total_frames_tracked']);
        if (! $result) {
            return ['upload' => $this->analysisRow($videoUpload), 'analysis' => null];
        }
        $classes = $result->detections()->selectRaw('object_class, count(*) as total')->groupBy('object_class')->pluck('total', 'object_class');
        $frameCounts = $result->detections()->selectRaw('frame_number, count(*) as total')->groupBy('frame_number')->orderBy('frame_number')->get();
        $stride = max(1, (int) ($videoUpload->processing_parameters['frame_sample_rate'] ?? 10));
        $frames = max(1, $result->total_frames_processed, (int) floor(($frameCounts->max('frame_number') ?? 0) / $stride) + 1);
        $binSize = max(1, (int) ceil($frames / 48));
        $bins = array_fill(0, (int) ceil($frames / $binSize), 0);
        foreach ($frameCounts as $frame) {
            $index = min(count($bins) - 1, (int) floor(($frame->frame_number ?? 0) / ($stride * $binSize)));
            $bins[$index] += $frame->total;
        }
        $series = [];
        foreach ($bins as $index => $count) {
            $samples = min($binSize, $frames - $index * $binSize);
            $series[] = ['frame' => $index * $binSize * $stride, 'detections' => round($count / $samples, 2), 'total' => $count];
        }
        $result->setAttribute('pedestrians', (int) ($classes['person'] ?? 0));
        $result->setAttribute('vehicles', collect(['bicycle', 'car', 'motorcycle', 'bus', 'truck'])->sum(fn ($class) => (int) ($classes[$class] ?? 0)));
        $result->setAttribute('series', $series);
        $result->setAttribute('grid_cells', $result->gridCells()->orderBy('row')->orderBy('column')->get(['row', 'column', 'detection_count', 'density_classification']));
        $videoUpload->setRelation('analysisResult', $result);

        return ['upload' => $this->analysisRow($videoUpload), 'analysis' => $result];
    }

    public function areas(Request $request)
    {
        $filters = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from']]);
        $scope = function ($query) use ($filters) {
            if ($filters['date'] ?? null) {
                $query->whereDate('submitted_at', $filters['date']);
            } else {
                $query->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereDate('submitted_at', '>=', $date));
                $query->when($filters['date_to'] ?? null, fn ($q, $date) => $q->whereDate('submitted_at', '<=', $date));
            }
        };

        return MonitoringArea::query()->withCount([
            'videoUploads' => $scope,
            'videoUploads as completed_count' => function ($query) use ($scope) {
                $scope($query);
                $query->where('status', 'completed');
            },
            'videoUploads as processing_count' => function ($query) use ($scope) {
                $scope($query);
                $query->where('status', 'processing');
            },
            'videoUploads as failed_count' => function ($query) use ($scope) {
                $scope($query);
                $query->where('status', 'failed');
            },
        ])->orderBy('id')->get(['id', 'name', 'description', 'is_active']);
    }

    public function thresholds()
    {
        return DensityThreshold::with('monitoringArea:id,name')->orderBy('monitoring_area_id')->orderBy('minimum_count')->get();
    }

    protected function authorizeDetail(Request $request, VideoUpload $videoUpload): void
    {
        abort_unless($request->user()->isAdmin(), 403);
    }

    protected function uploads(Request $request): Builder
    {
        $filters = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'], 'area_id' => ['nullable', 'integer', 'exists:monitoring_areas,id']]);

        return VideoUpload::query()
            ->when($filters['date'] ?? null, fn ($query, $date) => $query->whereDate('submitted_at', $date))
            ->when(empty($filters['date']) && ! empty($filters['date_from']), fn ($query) => $query->whereDate('submitted_at', '>=', $filters['date_from']))
            ->when(empty($filters['date']) && ! empty($filters['date_to']), fn ($query) => $query->whereDate('submitted_at', '<=', $filters['date_to']))
            ->when($filters['area_id'] ?? null, fn ($query, $area) => $query->where('monitoring_area_id', $area));
    }

    protected function analysisRow(VideoUpload $upload): array
    {
        $result = $upload->relationLoaded('analysisResult') ? $upload->analysisResult : null;

        return [
            'id' => $upload->id, 'reference' => 'AER-'.str_pad((string) $upload->id, 3, '0', STR_PAD_LEFT),
            'filename' => $upload->original_filename, 'status' => $upload->status,
            'submitted_at' => $upload->submitted_at?->toIso8601String(),
            'processed_at' => $upload->processed_at?->toIso8601String(), 'file_size' => $upload->file_size,
            'error_message' => $upload->status === 'failed' ? $upload->error_message : null,
            'area' => $upload->monitoringArea?->name ?? 'Unassigned area', 'area_id' => $upload->monitoring_area_id,
            'pedestrians' => $result?->pedestrians, 'vehicles' => $result?->vehicles,
            'unique_pedestrians' => $result?->unique_pedestrians, 'unique_vehicles' => $result?->unique_vehicles,
            'tracking_method' => $result?->tracking_method,
            'sampled_frames' => $result?->total_frames_processed, 'density' => $result?->overall_density,
            'total_detections' => $result?->total_detections,
        ];
    }
}
