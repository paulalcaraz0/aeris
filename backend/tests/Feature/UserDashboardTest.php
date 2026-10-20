<?php

namespace Tests\Feature;

use App\Models\AnalysisResult;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function upload(User $user, array $attributes = []): VideoUpload
    {
        return VideoUpload::create(array_merge(['user_id' => $user->id, 'original_filename' => 'campus.mp4',
            'storage_path' => 'videos/campus.mp4', 'status' => 'completed', 'submitted_at' => '2026-10-01 08:00:00'], $attributes));
    }

    public function test_personal_summary_and_history_never_include_other_users(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $own = $this->upload($user);
        $this->upload($user, ['status' => 'processing', 'submitted_at' => '2026-10-02 08:00:00']);
        $foreign = $this->upload(User::factory()->create());
        $this->getJson('/api/user-dashboard/summary')->assertUnauthorized();
        $this->actingAs($user, 'sanctum')->getJson('/api/user-dashboard/summary?date=2026-10-01')->assertOk()
            ->assertJsonPath('scope', 'personal')->assertJsonPath('total_uploads', 2)
            ->assertJsonPath('completed_analyses', 1)->assertJsonPath('processing_analyses', 1)
            ->assertJsonPath('filtered_uploads', 1)->assertJsonPath('latest_completed_id', $own->id)
            ->assertJsonCount(1, 'recent_analyses')->assertJsonMissingPath('total_users');
        $this->getJson('/api/user-dashboard/analyses')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/user-dashboard/analyses/'.$foreign->id)->assertForbidden();
        $this->getJson('/api/dashboard/summary')->assertForbidden();
        $this->getJson('/api/user-dashboard/summary?date=invalid')->assertUnprocessable();
        $user->update(['account_status' => 'suspended']);
        $this->getJson('/api/user-dashboard/summary')->assertForbidden();
    }

    public function test_sample_grid_counts_one_real_frame_separately_from_clip_totals(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $upload = $this->upload($user);
        $result = AnalysisResult::create(['video_upload_id' => $upload->id, 'overall_density' => 'Low', 'total_detections' => 3, 'total_frames_processed' => 2]);
        foreach ([0, 10, 10] as $frame) {
            $result->detections()->create(['object_class' => 'person', 'confidence' => .9, 'frame_number' => $frame, 'grid_row' => 1, 'grid_column' => 2]);
        }
        $this->actingAs($user, 'sanctum')->getJson('/api/user-dashboard/analyses/'.$upload->id)->assertOk()
            ->assertJsonPath('analysis.total_detections', 3)->assertJsonPath('snapshot.frame', 10)
            ->assertJsonPath('snapshot.total_detections', 2)->assertJsonCount(64, 'snapshot.grid_cells')
            ->assertJsonPath('snapshot.grid_cells.10.detection_count', 2)->assertJsonPath('snapshot.grid_cells.0.detection_count', 0);
        $pending = $this->upload($user, ['status' => 'uploaded']);
        $this->getJson('/api/user-dashboard/analyses/'.$pending->id)->assertOk()->assertJsonPath('analysis', null);
    }

    public function test_user_page_has_the_design_and_signin_target(): void
    {
        $this->get('/user-dashboard')->assertOk()->assertSee('Overall density summary')->assertSee('user-dashboard.js');
        $this->get('/signin')->assertOk()->assertSee('data-user-dashboard', false);
    }
}
