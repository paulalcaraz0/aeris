<?php

namespace Tests\Feature;

use App\Models\AnalysisResult;
use App\Models\MonitoringArea;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function upload(User $user, array $attributes = []): VideoUpload
    {
        return VideoUpload::create(array_merge(['user_id' => $user->id, 'original_filename' => 'gate.mp4',
            'storage_path' => 'videos/gate.mp4', 'status' => 'completed', 'submitted_at' => now(),
            'recording_metadata' => ['title' => 'Morning arrival']], $attributes));
    }

    public function test_history_paginates_owned_records_and_reports_personal_statistics(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $latest = null;
        for ($i = 0; $i < 17; $i++) {
            $upload = $this->upload($user, ['status' => $i === 0 ? 'uploaded' : ($i === 1 ? 'processing' : 'completed'),
                'submitted_at' => now()->subDays($i)]);
            $latest ??= $upload;
        }
        $foreign = $this->upload(User::factory()->create(['role' => 'user']));
        $this->getJson('/api/user-dashboard/analyses')->assertUnauthorized();
        $this->actingAs($user, 'sanctum')->getJson('/api/user-dashboard/analyses')->assertOk()
            ->assertJsonPath('total', 17)->assertJsonPath('per_page', 12)->assertJsonPath('last_page', 2)
            ->assertJsonCount(12, 'data')->assertJsonPath('data.0.id', $latest->id)
            ->assertJsonPath('statistics.total', 17)->assertJsonPath('statistics.completed', 15)
            ->assertJsonPath('statistics.processing', 1)->assertJsonPath('statistics.queued', 1);
        $this->getJson('/api/user-dashboard/analyses?page=2')->assertOk()->assertJsonCount(5, 'data')
            ->assertJsonPath('from', 13)->assertJsonPath('to', 17);
        $this->getJson('/api/user-dashboard/analyses?search=AER-'.$foreign->id)->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/user-dashboard/analyses?status=processing')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/user-dashboard/analyses?date_range=last7')->assertOk()->assertJsonPath('total', 7);
        $this->getJson('/api/user-dashboard/analyses?date_range=today')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/user-dashboard/analyses?density=invalid')->assertUnprocessable();
        $this->getJson('/api/user-dashboard/analyses?date_from=2026-10-11&date_to=2026-10-01')->assertUnprocessable();
    }

    public function test_search_matches_title_area_filename_and_reference_with_combined_filters(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $area = MonitoringArea::create(['name' => 'East gate', 'is_active' => true]);
        $match = $this->upload($user, ['monitoring_area_id' => $area->id, 'original_filename' => 'arrival.mp4',
            'submitted_at' => '2026-10-08 08:00:00']);
        $this->upload($user, ['status' => 'failed', 'recording_metadata' => ['title' => 'Evening'], 'submitted_at' => '2026-10-09 08:00:00']);
        $this->actingAs($user, 'sanctum');
        foreach (['morning', 'east gate', 'arrival.mp4', 'AER-'.str_pad((string) $match->id, 3, '0', STR_PAD_LEFT)] as $term) {
            $this->getJson('/api/user-dashboard/analyses?search='.urlencode($term))->assertOk()
                ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $match->id);
        }
        $this->getJson('/api/user-dashboard/analyses?area_id='.$area->id.'&status=completed&date_from=2026-10-08&date_to=2026-10-08')
            ->assertOk()->assertJsonPath('total', 1);
    }

    public function test_density_filters_use_majority_of_selected_sample_cells_and_hide_pending_results(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $low = $this->upload($user);
        $result = AnalysisResult::create(['video_upload_id' => $low->id, 'overall_density' => 'High',
            'total_detections' => 10, 'total_frames_processed' => 1, 'unique_pedestrians' => 8, 'unique_vehicles' => 2]);
        for ($i = 0; $i < 10; $i++) {
            $result->detections()->create(['frame_number' => 0, 'grid_row' => 0, 'grid_column' => 0, 'confidence' => .9, 'object_class' => 'person']);
        }
        $high = $this->upload($user);
        $result = AnalysisResult::create(['video_upload_id' => $high->id, 'overall_density' => 'High', 'total_detections' => 330, 'total_frames_processed' => 1]);
        for ($cell = 0; $cell < 33; $cell++) {
            for ($i = 0; $i < 10; $i++) {
                $result->detections()->create(['frame_number' => 0, 'grid_row' => intdiv($cell, 8), 'grid_column' => $cell % 8, 'confidence' => .9, 'object_class' => 'person']);
            }
        }
        $pending = $this->upload($user, ['status' => 'processing']);
        AnalysisResult::create(['video_upload_id' => $pending->id, 'overall_density' => 'High', 'unique_pedestrians' => 99, 'unique_vehicles' => 99]);
        $this->actingAs($user, 'sanctum')->getJson('/api/user-dashboard/analyses?density=Low')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $low->id)->assertJsonPath('data.0.density', 'Low')
            ->assertJsonPath('data.0.unique_pedestrians', 8)->assertJsonPath('data.0.sample_frame', 0);
        $this->getJson('/api/user-dashboard/analyses?density=High')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $high->id);
        $this->getJson('/api/user-dashboard/analyses?status=processing')->assertOk()
            ->assertJsonPath('data.0.density', null)->assertJsonPath('data.0.unique_pedestrians', null)->assertJsonPath('data.0.unique_vehicles', null);
        $this->getJson('/api/user-dashboard/analyses?density=Low&status=processing')->assertOk()->assertJsonPath('total', 0);
    }
}
