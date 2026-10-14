<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VideoUpload;
use App\Services\VideoAnalysisService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VideoUploadController extends Controller
{
    public function index(Request $request)
    {
        $query = VideoUpload::with(['monitoringArea', 'analysisResult'])->latest();
        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        return $query->paginate(15);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['video' => ['required', 'file', 'mimes:mp4,mov,avi,mkv,webm', 'max:'.config('deployment.upload_max_kb')], 'monitoring_area_id' => ['nullable', Rule::exists('monitoring_areas', 'id')->where('is_active', true)], 'frame_sample_rate' => ['nullable', 'integer', 'min:1', 'max:120'], 'confidence_threshold' => ['nullable', 'numeric', 'min:0', 'max:1']]);
        $metadata = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'recording_date' => ['nullable', 'date_format:Y-m-d'],
            'recording_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'duration_seconds' => ['nullable', 'numeric', 'min:0', 'max:864000'],
            'width' => ['nullable', 'integer', 'min:1', 'max:32768'],
            'height' => ['nullable', 'integer', 'min:1', 'max:32768'],
        ]);
        $file = $request->file('video');
        $path = null;
        try {
            $upload = DB::transaction(function () use ($request, $file, $data, $metadata, &$path): VideoUpload {
                User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $used = VideoUpload::where('user_id', $request->user()->id)->sum('file_size');
                if ($used + $file->getSize() > config('deployment.storage_quota_mb') * 1024 * 1024) {
                    throw ValidationException::withMessages(['video' => 'Your recording storage limit has been reached. Remove older recordings before uploading another.']);
                }
                $path = $file->store('videos', 'local');
                if (! $path) {
                    throw new \RuntimeException('Unable to save the recording. Check available storage.');
                }

                return VideoUpload::create(['user_id' => $request->user()->id, 'monitoring_area_id' => $data['monitoring_area_id'] ?? null, 'original_filename' => $file->getClientOriginalName(), 'storage_path' => $path, 'recording_metadata' => $metadata, 'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(), 'status' => 'uploaded', 'processing_parameters' => ['frame_sample_rate' => $data['frame_sample_rate'] ?? 10, 'confidence_threshold' => $data['confidence_threshold'] ?? 0.35], 'submitted_at' => now()]);
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return response()->json($upload->load('monitoringArea'), 201);
    }

    public function show(Request $request, VideoUpload $videoUpload)
    {
        $this->ensureCanAccess($request, $videoUpload);

        return $videoUpload->load(['monitoringArea', 'analysisResult.gridCells', 'analysisResult.detections']);
    }

    public function analyze(Request $request, VideoUpload $videoUpload, VideoAnalysisService $service)
    {
        $this->ensureCanAccess($request, $videoUpload);
        abort_if($videoUpload->status === 'processing', 409, 'This video is already processing.');
        $parameters = $request->validate(['frame_sample_rate' => ['nullable', 'integer', 'min:1', 'max:120'], 'confidence_threshold' => ['nullable', 'numeric', 'min:0', 'max:1']]);
        if (config('services.ai.mode') === 'python-http') {
            $service->startJob($videoUpload, array_merge($videoUpload->processing_parameters ?? [], $parameters));

            return response()->json(['id' => $videoUpload->id, 'status' => 'processing'], 202);
        }
        $service->analyze($videoUpload, array_merge($videoUpload->processing_parameters ?? [], $parameters));

        return $videoUpload->fresh()->load(['monitoringArea', 'analysisResult.gridCells', 'analysisResult.detections']);
    }

    public function progress(Request $request, VideoUpload $videoUpload, VideoAnalysisService $service)
    {
        $this->ensureCanAccess($request, $videoUpload);

        return $service->progress($videoUpload);
    }

    public function recording(Request $request, VideoUpload $videoUpload)
    {
        $this->ensureCanAccess($request, $videoUpload);
        abort_unless(Storage::disk('local')->exists($videoUpload->storage_path), 404, 'Recording file is unavailable.');

        return response()->file(Storage::disk('local')->path($videoUpload->storage_path));
    }

    public function destroy(Request $request, VideoUpload $videoUpload)
    {
        $this->ensureCanAccess($request, $videoUpload);
        DB::transaction(function () use ($videoUpload): void {
            User::whereKey($videoUpload->user_id)->lockForUpdate()->firstOrFail();
            $current = VideoUpload::whereKey($videoUpload->id)->lockForUpdate()->firstOrFail();
            abort_if($current->status === 'processing', 409, 'Wait for processing to finish before removing this record.');
            if ($current->processing_job_id && preg_match('/^[a-f0-9]{32}$/', $current->processing_job_id)) {
                Storage::disk('local')->deleteDirectory('yolo-jobs/'.$current->processing_job_id);
            }
            if (! Storage::disk('local')->delete($current->storage_path)) {
                throw new \RuntimeException('Unable to remove the recording. Check storage permissions.');
            }
            $current->delete();
        });

        return response()->noContent();
    }

    private function ensureCanAccess(Request $request, VideoUpload $videoUpload): void
    {
        abort_unless($request->user()->isAdmin() || $request->user()->id === $videoUpload->user_id, 403);
    }
}
