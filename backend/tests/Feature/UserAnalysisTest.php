<?php

namespace Tests\Feature;

use App\Models\AnalysisResult;
use App\Models\MonitoringArea;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserAnalysisTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_persists_recording_context_and_validates_it(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);
        $area = MonitoringArea::create(['name' => 'East gate', 'is_active' => true]);
        $data = ['video' => UploadedFile::fake()->create('gate.mp4', 10, 'video/mp4'), 'monitoring_area_id' => $area->id,
            'title' => 'Morning arrival', 'recording_date' => '2026-10-08', 'recording_time' => '08:00', 'notes' => 'Access road',
            'duration_seconds' => 1800, 'width' => 1920, 'height' => 1080];
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/videos', $data)->assertCreated()
            ->assertJsonPath('user_id', $user->id)->assertJsonPath('status', 'uploaded')
            ->assertJsonPath('recording_metadata.title', 'Morning arrival');
        $id = $response->json('id');
        $this->getJson('/api/user-dashboard/analyses/'.$id)->assertOk()
            ->assertJsonPath('upload.recording_metadata.recording_time', '08:00')
            ->assertJsonPath('upload.uploaded_by', $user->name)->assertJsonPath('analysis', null);
        $data['recording_date'] = 'invalid';
        $this->postJson('/api/videos', $data)->assertUnprocessable()->assertJsonValidationErrors('recording_date');
        $this->assertDatabaseCount('video_uploads', 1);
        $area->update(['is_active' => false]);
        $data['recording_date'] = '2026-10-08';
        $this->postJson('/api/videos', $data)->assertUnprocessable()->assertJsonValidationErrors('monitoring_area_id');
    }

    public function test_frame_navigation_returns_actual_boxes_and_zero_detection_frames(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $upload = VideoUpload::create(['user_id' => $user->id, 'original_filename' => 'gate.mp4', 'storage_path' => 'videos/gate.mp4',
            'status' => 'completed', 'processing_parameters' => ['frame_sample_rate' => 10], 'submitted_at' => now()]);
        $result = AnalysisResult::create(['video_upload_id' => $upload->id, 'total_frames_processed' => 3,
            'total_detections' => 2, 'overall_density' => 'Low', 'raw_summary' => ['total_frames' => 30,
                'video_metadata' => ['fps' => 25, 'width' => 1920, 'height' => 1080, 'duration_seconds' => 1.2]]]);
        foreach ([0, 20] as $frame) {
            $result->detections()->create(['frame_number' => $frame, 'object_class' => 'person', 'confidence' => .92,
                'grid_row' => 1, 'grid_column' => 2, 'track_id' => 17, 'bounding_box' => [10, 20, 40, 80]]);
        }
        $path = '/api/user-dashboard/analyses/'.$upload->id;
        $this->actingAs($user, 'sanctum')->getJson($path.'?frame=0')->assertOk()->assertJsonPath('media.fps', 25)
            ->assertJsonPath('snapshot.previous_frame', null)->assertJsonPath('snapshot.next_frame', 10)
            ->assertJsonPath('snapshot.detections.0.track_id', 17)->assertJsonPath('snapshot.detections.0.bounding_box.2', 40);
        $this->getJson($path.'?frame=10')->assertOk()->assertJsonPath('snapshot.total_detections', 0)
            ->assertJsonCount(0, 'snapshot.detections')->assertJsonCount(64, 'snapshot.grid_cells')
            ->assertJsonPath('snapshot.previous_frame', 0)->assertJsonPath('snapshot.next_frame', 20);
        $this->getJson($path.'?frame=20')->assertOk()->assertJsonPath('snapshot.next_frame', null);
        foreach (['-1', '1', '30', 'abc'] as $invalid) {
            $this->getJson($path.'?frame='.$invalid)->assertUnprocessable();
        }
        $this->actingAs(User::factory()->create(['role' => 'user']), 'sanctum')->getJson($path.'?frame=0')->assertForbidden();
    }

    public function test_background_job_reports_progress_then_saves_real_results_and_supports_retry(): void
    {
        config(['services.ai.mode' => 'python-http']);
        $user = User::factory()->create(['role' => 'user']);
        $upload = VideoUpload::create(['user_id' => $user->id, 'original_filename' => 'gate.mp4', 'storage_path' => 'videos/gate.mp4',
            'status' => 'uploaded', 'submitted_at' => now(), 'processing_parameters' => ['frame_sample_rate' => 10]]);
        $job = str_repeat('a', 32);
        Http::fake(['*/jobs' => Http::response(['job_id' => $job]), '*/jobs/'.$job => Http::sequence()
            ->push(['status' => 'processing', 'stage' => 'Tracking objects', 'percent' => 64])
            ->push(['status' => 'completed', 'stage' => 'Analysis complete', 'percent' => 100,
                'result' => ['total_frames_processed' => 1, 'total_frames' => 10, 'model_name' => 'yolov8n.pt',
                    'video_metadata' => ['fps' => 25, 'width' => 640, 'height' => 360], 'tracking_method' => 'BoT-SORT',
                    'tracks' => [['track_id' => 1, 'object_class' => 'person']], 'detections' => [
                        ['object_class' => 'person', 'confidence' => .9, 'frame_number' => 0, 'grid_row' => 0, 'grid_column' => 0,
                            'track_id' => 1, 'bounding_box' => [1, 2, 3, 4]]]]])
            ->push(['status' => 'failed', 'message' => 'Unable to decode recording'])]);
        $base = '/api/videos/'.$upload->id;
        $this->actingAs($user, 'sanctum')->postJson($base.'/analyze')->assertAccepted();
        $this->postJson($base.'/analyze')->assertConflict();
        $this->getJson($base.'/progress')->assertOk()->assertJsonPath('percent', 64);
        $this->getJson($base.'/progress')->assertOk()->assertJsonPath('status', 'completed')->assertJsonMissingPath('result');
        $this->getJson('/api/user-dashboard/analyses/'.$upload->id)->assertOk()
            ->assertJsonPath('upload.status', 'completed')->assertJsonPath('analysis.unique_pedestrians', 1)
            ->assertJsonPath('analysis.unique_vehicles', 0)->assertJsonPath('snapshot.total_detections', 1);
        $this->postJson($base.'/analyze')->assertAccepted();
        $this->getJson($base.'/progress')->assertOk()->assertJsonPath('status', 'failed');
        $this->assertDatabaseHas('video_uploads', ['id' => $upload->id, 'status' => 'failed']);
        $this->postJson($base.'/analyze')->assertAccepted();
        $foreign = User::factory()->create(['role' => 'user']);
        $this->actingAs($foreign, 'sanctum')->getJson($base.'/progress')->assertForbidden();
    }
}
