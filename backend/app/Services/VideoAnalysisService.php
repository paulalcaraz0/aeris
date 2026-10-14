<?php

namespace App\Services;

use App\Models\AnalysisResult;
use App\Models\GridDensityCell;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class VideoAnalysisService
{
    public function __construct(private readonly DensityClassifier $classifier) {}

    public function analyze(VideoUpload $videoUpload, array $parameters = []): AnalysisResult
    {
        $this->claim($videoUpload, $parameters);

        try {
            $mode = config('services.ai.mode');
            if (! in_array($mode, ['demo', 'python', 'python-http'], true)) {
                throw new \RuntimeException('The configured analysis processor mode is unsupported.');
            }
            if (app()->environment('production') && $mode === 'demo') {
                throw new \RuntimeException('Demo analysis is disabled in production. Configure the YOLO processor.');
            }
            $payload = $mode === 'python-http'
                ? $this->runPythonWorker($videoUpload, $parameters)
                : ($mode === 'python' ? $this->runPythonProcessor($videoUpload, $parameters) : $this->demoPayload($videoUpload, $parameters));

            return $this->storeResult($videoUpload, $payload);
        } catch (\Throwable $exception) {
            $videoUpload->update(['status' => 'failed', 'error_message' => $exception->getMessage()]);
            throw $exception;
        }
    }

    public function storeResult(VideoUpload $videoUpload, array $payload): AnalysisResult
    {
        return DB::transaction(function () use ($videoUpload, $payload): AnalysisResult {
            $detections = $payload['detections'] ?? [];
            $tracking = ! empty($payload['tracking_method']) && isset($payload['tracks']) && is_array($payload['tracks']);
            $tracks = collect($tracking ? $payload['tracks'] : [])->filter(fn ($track) => isset($track['track_id']))->unique('track_id');
            $uniquePedestrians = $tracking ? $tracks->where('object_class', 'person')->count() : null;
            $uniqueVehicles = $tracking ? $tracks->whereIn('object_class', ['bicycle', 'car', 'motorcycle', 'bus', 'truck'])->count() : null;
            $result = AnalysisResult::updateOrCreate(
                ['video_upload_id' => $videoUpload->id],
                ['overall_density' => 'Low', 'total_detections' => count($detections), 'total_frames_processed' => $payload['total_frames_processed'] ?? 0, 'average_confidence' => $this->averageConfidence($detections), 'model_name' => $payload['model_name'] ?? 'YOLOv8', 'raw_summary' => $payload,
                    'unique_pedestrians' => $uniquePedestrians, 'unique_vehicles' => $uniqueVehicles,
                    'total_frames_tracked' => $tracking ? ($payload['total_frames_tracked'] ?? null) : null,
                    'tracking_method' => $tracking ? $payload['tracking_method'] : null]
            );
            $result->gridCells()->delete();
            $result->detections()->delete();
            $counts = array_fill(0, 64, 0);
            foreach ($detections as $detection) {
                $row = max(0, min(7, (int) ($detection['grid_row'] ?? 0)));
                $column = max(0, min(7, (int) ($detection['grid_column'] ?? 0)));
                $counts[$row * 8 + $column]++;
                $result->detections()->create(['object_class' => $detection['object_class'] ?? 'unknown', 'confidence' => (float) ($detection['confidence'] ?? 0), 'frame_number' => $detection['frame_number'] ?? null, 'grid_row' => $row, 'grid_column' => $column, 'bounding_box' => $detection['bounding_box'] ?? null, 'track_id' => $detection['track_id'] ?? null]);
            }
            $highest = 'Low';
            foreach ($counts as $index => $count) {
                $classification = $this->classifier->classify($count, $videoUpload->monitoring_area_id);
                $highest = $this->higherDensity($highest, $classification);
                GridDensityCell::create(['analysis_result_id' => $result->id, 'row' => intdiv($index, 8), 'column' => $index % 8, 'detection_count' => $count, 'density_classification' => $classification]);
            }
            $result->update(['overall_density' => $highest]);
            $videoUpload->update(['status' => 'completed', 'processed_at' => now()]);

            return $result->load(['gridCells', 'detections']);
        });
    }

    public function startJob(VideoUpload $upload, array $parameters): void
    {
        $this->claim($upload, $parameters);
        try {
            $job = Http::timeout(10)->post($this->jobUrl(), ['video' => Storage::disk('local')->path($upload->storage_path), 'model' => config('services.ai.model'), 'grid_size' => 8, 'frame_sample_rate' => $parameters['frame_sample_rate'] ?? 10, 'confidence_threshold' => $parameters['confidence_threshold'] ?? 0.35])->throw()->json();
            if (! isset($job['job_id']) || ! preg_match('/^[a-f0-9]{32}$/', $job['job_id'])) {
                throw new \RuntimeException('Restart the YOLO worker to enable background analysis and live progress.');
            }
            $upload->update(['processing_job_id' => $job['job_id']]);
        } catch (\Throwable $exception) {
            if ($exception instanceof RequestException && $exception->response->status() === 429) {
                $upload->update(['status' => 'uploaded', 'processing_started_at' => null]);
                abort(429, 'The analysis queue is full. Please retry shortly.');
            }
            $message = $exception instanceof ConnectionException ? 'The video analysis service is unavailable or did not respond in time. Ask the administrator to start the YOLO worker, then retry this analysis. Your uploaded recording has been kept.' : 'Unable to start background analysis. Restart the updated YOLO worker, then retry. Your recording has been kept.';
            $upload->update(['status' => 'failed', 'error_message' => $message]);
            throw new \RuntimeException($message, 0, $exception);
        }
    }

    public function progress(VideoUpload $upload): array
    {
        $upload->refresh();
        if ($upload->status === 'processing' && ! $upload->processing_started_at) {
            VideoUpload::whereKey($upload->id)->where('status', 'processing')
                ->where('processing_job_id', $upload->processing_job_id)->whereNull('processing_started_at')
                ->update(['processing_started_at' => $upload->updated_at]);
            $upload->refresh();
        }
        $started = $upload->processing_started_at ?? $upload->updated_at;
        $expired = $started->lt(now()->subSeconds(config('services.ai.max_job_age')));
        if ($upload->status !== 'processing' || ! $upload->processing_job_id) {
            if ($upload->status === 'processing' && $started->lt(now()->subMinutes(5))) {
                $this->failCurrentJob($upload, 'The analysis did not start successfully. Your recording is kept; please retry.');
            }

            return ['status' => $upload->status, 'stage' => $upload->status === 'processing' ? 'Processing' : ucfirst($upload->status), 'percent' => $upload->status === 'completed' ? 100 : null, 'message' => $upload->error_message];
        }
        try {
            $response = Http::timeout(5)->get($this->jobUrl().'/'.$upload->processing_job_id);
            if ($response->status() === 404) {
                $this->failCurrentJob($upload, 'The processing job is unavailable. Restart the YOLO worker and retry this recording.');

                return ['status' => 'failed', 'percent' => null, 'stage' => 'Job unavailable', 'message' => $upload->error_message];
            }
            $job = $response->throw()->json();
            if (($job['status'] ?? '') === 'completed') {
                DB::transaction(function () use ($upload, $job) {
                    $current = VideoUpload::lockForUpdate()->findOrFail($upload->id);
                    if ($current->status === 'processing' && $current->processing_job_id === $upload->processing_job_id) {
                        $this->storeResult($current, $job['result']);
                    }
                });
            } elseif (($job['status'] ?? '') === 'failed') {
                $this->failCurrentJob($upload, $job['message'] ?? 'Video analysis failed. Please retry.');
            } elseif ($expired) {
                $this->failCurrentJob($upload, 'The analysis exceeded its time limit. Your recording is kept; retry when the worker is available.');

                return ['status' => $upload->status, 'stage' => 'Time limit exceeded', 'percent' => null, 'message' => $upload->error_message];
            }
            unset($job['result']);

            return $job;
        } catch (RequestException|ConnectionException $exception) {
            if ($expired) {
                $this->failCurrentJob($upload, 'The analysis exceeded its time limit. Your recording is kept; retry when the worker is available.');

                return ['status' => $upload->status, 'stage' => 'Time limit exceeded', 'percent' => null, 'message' => $upload->error_message];
            }

            return ['status' => 'processing', 'stage' => 'Waiting for the YOLO worker', 'percent' => null, 'message' => 'Cannot reach the worker. Keep it running to continue.'];
        }
    }

    private function jobUrl(): string
    {
        return preg_replace('~/analyze/?$~', '', rtrim(config('services.ai.url'), '/')).'/jobs';
    }

    private function claim(VideoUpload $upload, array $parameters): void
    {
        DB::transaction(function () use ($upload, $parameters): void {
            User::whereKey($upload->user_id)->lockForUpdate()->firstOrFail();
            $current = VideoUpload::whereKey($upload->id)->lockForUpdate()->firstOrFail();
            abort_if($current->status === 'processing', 409, 'This video is already processing.');
            abort_if(VideoUpload::where('user_id', $upload->user_id)->where('status', 'processing')->count() >= config('deployment.active_analyses_per_user'), 429, 'Your analysis limit has been reached. Wait for an existing analysis to finish.');
            $current->update(['status' => 'processing', 'error_message' => null, 'processed_at' => null, 'processing_job_id' => null, 'processing_started_at' => now(), 'processing_parameters' => $parameters]);
            $upload->setRawAttributes($current->getAttributes(), true);
        });
    }

    private function failCurrentJob(VideoUpload $upload, string $message): void
    {
        VideoUpload::whereKey($upload->id)->where('status', 'processing')
            ->where('processing_job_id', $upload->processing_job_id)
            ->where('processing_started_at', $upload->processing_started_at)
            ->update(['status' => 'failed', 'error_message' => $message]);
        $upload->refresh();
    }

    private function runPythonProcessor(VideoUpload $videoUpload, array $parameters): array
    {
        $script = config('services.ai.script');
        if (! str_starts_with($script, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $script)) {
            $script = base_path($script);
        }
        $pythonCommand = trim(config('services.ai.python'));
        $pythonArguments = trim(config('services.ai.python_args'));
        $command = array_merge([$pythonCommand ?: 'python'], $pythonArguments === '' ? [] : preg_split('/\s+/', $pythonArguments));
        $videoPath = Storage::disk('local')->path($videoUpload->storage_path);
        $arguments = [$script, '--video', $videoPath, '--model', config('services.ai.model'), '--grid-size', '8', '--frame-sample-rate', (string) ($parameters['frame_sample_rate'] ?? 10), '--confidence-threshold', (string) ($parameters['confidence_threshold'] ?? 0.35)];
        if (PHP_OS_FAMILY === 'Windows') {
            $wrapper = base_path('../scripts/run_yolo.ps1');
            $process = new Process(['powershell.exe', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $wrapper, '-Python', $pythonCommand, '-Script', $script, '-Video', $videoPath, '-Model', config('services.ai.model'), '-GridSize', '8', '-FrameSampleRate', (string) ($parameters['frame_sample_rate'] ?? 10), '-ConfidenceThreshold', (string) ($parameters['confidence_threshold'] ?? 0.35)]);
        } else {
            $process = new Process(array_merge($command, $arguments));
        }
        $process->setTimeout(config('services.ai.timeout'));
        $process->mustRun();
        $payload = json_decode($process->getOutput(), true);
        if (! is_array($payload)) {
            throw new \RuntimeException('The Python processor returned invalid JSON.');
        }

        return $payload;
    }

    private function runPythonWorker(VideoUpload $videoUpload, array $parameters): array
    {
        try {
            return Http::timeout(config('services.ai.timeout'))->post(config('services.ai.url'), ['video' => Storage::disk('local')->path($videoUpload->storage_path), 'model' => config('services.ai.model'), 'grid_size' => 8, 'frame_sample_rate' => $parameters['frame_sample_rate'] ?? 10, 'confidence_threshold' => $parameters['confidence_threshold'] ?? 0.35])->throw()->json();
        } catch (ConnectionException $exception) {
            throw new \RuntimeException('The video analysis service is unavailable or did not respond in time. Ask the administrator to start the YOLO worker, then retry this analysis. Your uploaded recording has been kept.', 0, $exception);
        }
    }

    private function demoPayload(VideoUpload $videoUpload, array $parameters): array
    {
        $seed = max(1, $videoUpload->id);
        $detections = [];
        for ($index = 0; $index < 12 + ($seed % 12); $index++) {
            $detections[] = ['object_class' => ['car', 'motorcycle', 'bus', 'truck'][$index % 4], 'confidence' => round(0.72 + (($index + $seed) % 20) / 100, 4), 'frame_number' => $index * 10, 'grid_row' => ($index + $seed) % 4 + 2, 'grid_column' => ($index * 3 + $seed) % 8, 'bounding_box' => null];
        }

        return ['model_name' => 'YOLOv8 demo processor', 'total_frames_processed' => 120, 'frame_sample_rate' => $parameters['frame_sample_rate'] ?? 10, 'detections' => $detections];
    }

    private function averageConfidence(array $detections): ?float
    {
        return count($detections) ? round(array_sum(array_map(fn ($detection) => (float) ($detection['confidence'] ?? 0), $detections)) / count($detections), 4) : null;
    }

    private function higherDensity(string $first, string $second): string
    {
        $rank = ['Low' => 1, 'Medium' => 2, 'High' => 3];

        return ($rank[$second] ?? 1) > ($rank[$first] ?? 1) ? $second : $first;
    }
}
