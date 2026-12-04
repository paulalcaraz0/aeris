<?php

namespace Tests\Feature;

use App\Models\AnalysisResult;
use App\Models\MonitoringArea;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\VideoAnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function upload(User $user, array $attributes = []): VideoUpload
    {
        return VideoUpload::create(array_merge([
            'user_id' => $user->id, 'original_filename' => 'campus.mp4', 'storage_path' => 'videos/campus.mp4',
            'status' => 'completed', 'submitted_at' => '2026-10-01 08:00:00', 'processing_parameters' => ['frame_sample_rate' => 10],
        ], $attributes));
    }

    public function test_admin_dashboard_metrics_include_all_workspace_uploads(): void
    {
        $student = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->upload($student);
        $this->upload($student, ['status' => 'processing']);
        $this->upload($other);

        $this->actingAs($student, 'sanctum')->getJson('/api/dashboard/summary')->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson('/api/dashboard/summary')->assertOk()
            ->assertJsonPath('total_users', 3)->assertJsonPath('total_uploads', 3)->assertJsonPath('total_uploads_unfiltered', 3)->assertJsonPath('scope', 'workspace')
            ->assertJsonPath('completed_analyses', 2)->assertJsonPath('processing_analyses', 1)->assertJsonCount(3, 'recent_analyses');
    }

    public function test_date_and_area_filters_apply_to_summary_and_analysis_list(): void
    {
        $student = User::factory()->create(['role' => 'admin']);
        $area = MonitoringArea::create(['name' => 'Campus access road', 'is_active' => true]);
        $matching = $this->upload($student, ['monitoring_area_id' => $area->id]);
        $this->upload($student, ['monitoring_area_id' => $area->id, 'submitted_at' => '2026-10-02 08:00:00']);
        $this->upload($student);
        $filter = '?date=2026-10-01&area_id='.$area->id;
        $this->actingAs($student, 'sanctum')->getJson('/api/dashboard/summary'.$filter)->assertOk()
            ->assertJsonPath('total_uploads', 1)->assertJsonPath('total_uploads_unfiltered', 3)->assertJsonPath('recent_analyses.0.id', $matching->id);
        $this->getJson('/api/dashboard/analyses'.$filter)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $matching->id);
        $this->getJson('/api/dashboard/summary?date=not-a-date')->assertUnprocessable();
    }

    public function test_chart_and_grid_use_stored_detections_including_empty_sampled_frames(): void
    {
        $student = User::factory()->create(['role' => 'admin']);
        $upload = $this->upload($student);
        $result = AnalysisResult::create(['video_upload_id' => $upload->id, 'overall_density' => 'Low', 'total_detections' => 2, 'total_frames_processed' => 4, 'model_name' => 'yolov8n.pt']);
        $result->detections()->create(['object_class' => 'person', 'confidence' => .9, 'frame_number' => 0, 'grid_row' => 1, 'grid_column' => 2]);
        $result->detections()->create(['object_class' => 'car', 'confidence' => .8, 'frame_number' => 20, 'grid_row' => 1, 'grid_column' => 2]);
        $result->gridCells()->create(['row' => 1, 'column' => 2, 'detection_count' => 2, 'density_classification' => 'Low']);

        $this->actingAs($student, 'sanctum')->getJson('/api/dashboard/analyses/'.$upload->id)->assertOk()
            ->assertJsonPath('analysis.pedestrians', 1)->assertJsonPath('analysis.vehicles', 1)
            ->assertJsonCount(4, 'analysis.series')->assertJsonPath('analysis.series.1.detections', 0)
            ->assertJsonPath('analysis.series.2.detections', 1)->assertJsonPath('analysis.grid_cells.0.detection_count', 2);
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('recent_analyses.0.pedestrians', 1)->assertJsonPath('recent_analyses.0.vehicles', 1)
            ->assertJsonMissingPath('recent_analyses.0.storage_path');
    }

    public function test_students_cannot_access_other_users_results_or_admin_user_management(): void
    {
        $student = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create();
        $upload = $this->upload($other);
        $this->getJson('/api/dashboard/summary')->assertUnauthorized();
        $this->actingAs($student, 'sanctum')->getJson('/api/dashboard/analyses/'.$upload->id)->assertForbidden();
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/dashboard/analyses')->assertForbidden();
    }

    public function test_empty_accounts_and_unprocessed_uploads_have_no_fabricated_results(): void
    {
        $student = User::factory()->create(['role' => 'admin']);
        $this->actingAs($student, 'sanctum')->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('total_uploads', 0)->assertJsonCount(0, 'recent_analyses');
        $upload = $this->upload($student, ['status' => 'uploaded']);
        $this->getJson('/api/dashboard/analyses/'.$upload->id)->assertOk()->assertJsonPath('analysis', null);
        $token = $student->createToken('dashboard')->plainTextToken;
        $this->withUnencryptedCookie('aeris_dashboard_token', $token)->get('/dashboard')->assertOk()->assertSee('Traffic Density Overview')->assertSee('dashboard.js');
    }

    public function test_uploaded_footage_can_be_analyzed_and_appears_on_the_dashboard(): void
    {
        Storage::fake('local');
        config(['services.ai.mode' => 'demo']);
        $student = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($student, 'sanctum')->post('/api/videos', [
            'video' => UploadedFile::fake()->create('aerial.mp4', 12, 'video/mp4'),
            'frame_sample_rate' => 10, 'confidence_threshold' => .35,
        ], ['Accept' => 'application/json'])->assertCreated();
        $id = $response->json('id');
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('pending_analyses', 1);
        $this->postJson('/api/videos/'.$id.'/analyze')->assertOk();
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('completed_analyses', 1)->assertJsonPath('pending_analyses', 0);
        $this->getJson('/api/dashboard/analyses/'.$id)->assertOk()->assertJsonCount(64, 'analysis.grid_cells')->assertJsonPath('analysis.total_frames_processed', 120);
    }

    public function test_monitoring_search_status_and_queue_use_scoped_records(): void
    {
        $student = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create();
        $completed = $this->upload($student, ['original_filename' => 'access_0800.mp4']);
        $processing = $this->upload($student, ['status' => 'processing']);
        $this->upload($other, ['status' => 'processing']);
        $this->actingAs($student, 'sanctum')->getJson('/api/dashboard/summary')->assertOk()
            ->assertJsonCount(2, 'processing_queue')->assertJsonPath('processing_queue.0.id', $processing->id);
        $this->getJson('/api/dashboard/analyses?search=access_0800&status=completed')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $completed->id);
        $this->getJson('/api/dashboard/analyses?search=AER-'.str_pad((string) $processing->id, 3, '0', STR_PAD_LEFT))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $processing->id);
        $this->getJson('/api/dashboard/analyses?status=invalid')->assertUnprocessable();
        $this->postJson('/api/videos/'.$processing->id.'/analyze')->assertConflict();
    }

    public function test_recording_access_and_removal_enforce_ownership_and_processing_guard(): void
    {
        Storage::fake('local');
        $student = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create();
        $upload = $this->upload($student);
        $result = AnalysisResult::create(['video_upload_id' => $upload->id, 'overall_density' => 'Low', 'total_detections' => 0, 'total_frames_processed' => 1]);
        Storage::disk('local')->put($upload->storage_path, 'video fixture');
        $this->actingAs($other, 'sanctum')->get('/api/videos/'.$upload->id.'/recording', ['Accept' => 'application/json'])->assertForbidden();
        $this->deleteJson('/api/videos/'.$upload->id)->assertForbidden();
        $this->actingAs($student, 'sanctum')->get('/api/videos/'.$upload->id.'/recording')->assertOk();
        $upload->update(['status' => 'processing']);
        $this->deleteJson('/api/videos/'.$upload->id)->assertConflict();
        Storage::disk('local')->assertExists($upload->storage_path);
        $upload->update(['status' => 'completed']);
        $this->deleteJson('/api/videos/'.$upload->id)->assertNoContent();
        $this->assertDatabaseMissing('video_uploads', ['id' => $upload->id]);
        $this->assertDatabaseMissing('analysis_results', ['id' => $result->id]);
        Storage::disk('local')->assertMissing($upload->storage_path);
        $missing = $this->upload($student, ['storage_path' => 'videos/missing.mp4']);
        $this->get('/api/videos/'.$missing->id.'/recording', ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_unavailable_worker_preserves_upload_and_reports_a_retryable_error(): void
    {
        Storage::fake('local');
        config(['services.ai.mode' => 'python-http']);
        Http::fake(fn () => Http::failedConnection());
        $student = User::factory()->create(['role' => 'admin']);
        $upload = $this->upload($student, ['status' => 'uploaded']);
        Storage::disk('local')->put($upload->storage_path, 'video fixture');
        $this->actingAs($student, 'sanctum')->postJson('/api/videos/'.$upload->id.'/analyze')->assertStatus(500)
            ->assertJsonPath('message', 'The video analysis service is unavailable or did not respond in time. Ask the administrator to start the YOLO worker, then retry this analysis. Your uploaded recording has been kept.');
        $this->assertDatabaseHas('video_uploads', ['id' => $upload->id, 'status' => 'failed']);
        Storage::disk('local')->assertExists($upload->storage_path);
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('failed_analyses', 1)->assertJsonPath('completed_analyses', 0);
    }

    public function test_tracking_counts_each_id_once_without_changing_sampled_density_counts(): void
    {
        config(['services.ai.mode' => 'python-http']);
        $student = User::factory()->create(['role' => 'admin']);
        $upload = $this->upload($student, ['status' => 'uploaded']);
        $observations = [
            ['object_class' => 'car', 'track_id' => 7, 'frame_number' => 0, 'grid_row' => 2, 'grid_column' => 3],
            ['object_class' => 'car', 'track_id' => 7, 'frame_number' => 10, 'grid_row' => 2, 'grid_column' => 3],
            ['object_class' => 'truck', 'track_id' => 7, 'frame_number' => 20, 'grid_row' => 2, 'grid_column' => 3],
            ['object_class' => 'person', 'track_id' => 9, 'frame_number' => 20, 'grid_row' => 1, 'grid_column' => 1],
        ];
        Http::fakeSequence()->push(['model_name' => 'yolov8n.pt', 'tracking_method' => 'ByteTrack', 'total_frames_tracked' => 30, 'total_frames_processed' => 3,
            'tracks' => [['track_id' => 7, 'object_class' => 'car'], ['track_id' => 7, 'object_class' => 'truck'], ['track_id' => 9, 'object_class' => 'person'], ['track_id' => 10, 'object_class' => 'bus']],
            'detections' => $observations])
            ->push(['tracking_method' => 'ByteTrack', 'tracks' => [], 'detections' => [], 'total_frames_tracked' => 30, 'total_frames_processed' => 3])
            ->push(['detections' => $observations, 'total_frames_processed' => 3]);
        $this->actingAs($student, 'sanctum');
        $service = app(VideoAnalysisService::class);
        $result = $service->analyze($upload, ['frame_sample_rate' => 10]);
        $this->assertSame(2, $result->unique_vehicles);
        $this->assertSame(1, $result->unique_pedestrians);
        $this->assertSame(4, $result->total_detections);
        $this->assertSame(30, $result->total_frames_tracked);
        $this->getJson('/api/dashboard/analyses/'.$upload->id)->assertOk()
            ->assertJsonPath('analysis.unique_vehicles', 2)->assertJsonPath('analysis.vehicles', 3)
            ->assertJsonPath('analysis.unique_pedestrians', 1)->assertJsonPath('analysis.grid_cells.19.detection_count', 3);
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('recent_analyses.0.unique_vehicles', 2);
        $this->assertDatabaseHas('detections', ['track_id' => 7, 'object_class' => 'car']);

        // A successful zero-object tracking run is zero, not missing data.
        $this->assertSame(0, $service->analyze($upload)->unique_vehicles);
        $this->assertDatabaseCount('detections', 0);

        // A legacy/demo processor must not retain previous tracking counts.
        $this->assertNull($service->analyze($upload)->unique_vehicles);
    }

    public function test_background_analysis_reports_real_progress_and_saves_results_once(): void
    {
        config(['services.ai.mode' => 'python-http']);
        $student = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create();
        $upload = $this->upload($student, ['status' => 'uploaded']);
        $jobId = str_repeat('a', 32);
        Http::fake([
            '*/jobs' => Http::response(['job_id' => $jobId, 'status' => 'processing'], 202),
            '*/jobs/'.$jobId => Http::sequence()
                ->push(['status' => 'processing', 'stage' => 'Tracking objects', 'frames_processed' => 50, 'total_frames' => 100, 'percent' => 50])
                ->push(['status' => 'completed', 'stage' => 'Analysis complete', 'percent' => 100, 'result' => ['tracking_method' => 'BoT-SORT', 'tracks' => [['track_id' => 1, 'object_class' => 'car']], 'detections' => [['track_id' => 1, 'object_class' => 'car', 'frame_number' => 0]], 'total_frames_processed' => 10, 'total_frames_tracked' => 100]]),
        ]);
        $this->actingAs($student, 'sanctum')->postJson('/api/videos/'.$upload->id.'/analyze')->assertAccepted()->assertJsonPath('status', 'processing');
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('processing_analyses', 1)->assertJsonPath('processing_queue.0.id', $upload->id);
        $this->postJson('/api/videos/'.$upload->id.'/analyze')->assertConflict();
        $this->actingAs($other, 'sanctum')->getJson('/api/videos/'.$upload->id.'/progress')->assertForbidden();
        $this->actingAs($student, 'sanctum')->getJson('/api/videos/'.$upload->id.'/progress')->assertOk()->assertJsonPath('percent', 50)->assertJsonPath('frames_processed', 50);
        $this->getJson('/api/videos/'.$upload->id.'/progress')->assertOk()->assertJsonPath('percent', 100)->assertJsonMissingPath('result');
        $this->getJson('/api/videos/'.$upload->id.'/progress')->assertOk()->assertJsonPath('status', 'completed');
        $this->assertDatabaseCount('analysis_results', 1);
        $this->assertDatabaseCount('detections', 1);
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('processing_analyses', 0)->assertJsonPath('completed_analyses', 1)->assertJsonPath('recent_analyses.0.unique_vehicles', 1);
    }

    public function test_background_failure_is_retryable_and_removal_cleans_worker_results(): void
    {
        Storage::fake('local');
        config(['services.ai.mode' => 'python-http']);
        $student = User::factory()->create(['role' => 'admin']);
        $jobId = str_repeat('b', 32);
        $upload = $this->upload($student, ['status' => 'processing', 'processing_job_id' => $jobId]);
        Storage::disk('local')->put($upload->storage_path, 'video fixture');
        Storage::disk('local')->put('yolo-jobs/'.$jobId.'/result.json', '{}');
        Http::fake(['*/jobs/'.$jobId => Http::response(['status' => 'failed', 'stage' => 'Analysis failed', 'percent' => null, 'message' => 'Please retry.'])]);
        $this->actingAs($student, 'sanctum')->getJson('/api/videos/'.$upload->id.'/progress')->assertOk()->assertJsonPath('status', 'failed');
        $this->assertDatabaseHas('video_uploads', ['id' => $upload->id, 'status' => 'failed']);
        Storage::disk('local')->assertExists($upload->storage_path);
        $this->deleteJson('/api/videos/'.$upload->id)->assertNoContent();
        Storage::disk('local')->assertMissing('yolo-jobs/'.$jobId.'/result.json');
    }
}
