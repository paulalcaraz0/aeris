<?php

namespace Tests\Feature;

use App\Models\MonitoringArea;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MonitoringAreasTest extends TestCase
{
    use RefreshDatabase;

    public function test_area_counts_follow_account_scope_and_upload_date(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $area = MonitoringArea::create(['name' => 'Access road', 'is_active' => true]);
        MonitoringArea::create(['name' => 'Entrance', 'is_active' => false]);
        foreach ([[$student, 'completed', '2026-10-01'], [$student, 'processing', '2026-10-02'], [$admin, 'failed', '2026-10-01']] as [$user, $status, $date]) {
            VideoUpload::create(['user_id' => $user->id, 'monitoring_area_id' => $area->id, 'original_filename' => 'clip.mp4', 'storage_path' => 'videos/clip.mp4', 'status' => $status, 'submitted_at' => $date]);
        }
        $this->actingAs($student, 'sanctum')->getJson('/api/dashboard/monitoring-areas?date=2026-10-01')->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson('/api/dashboard/monitoring-areas?date=2026-10-01')->assertOk()
            ->assertJsonCount(2)->assertJsonPath('0.video_uploads_count', 2)->assertJsonPath('0.completed_count', 1)->assertJsonPath('0.processing_count', 0)->assertJsonPath('0.failed_count', 1);
        $this->actingAs($admin, 'sanctum')->getJson('/api/dashboard/monitoring-areas')->assertOk()
            ->assertJsonPath('0.video_uploads_count', 3)->assertJsonPath('0.processing_count', 1)->assertJsonPath('0.failed_count', 1);
        $this->getJson('/api/dashboard/monitoring-areas?date=invalid')->assertUnprocessable();
    }

    public function test_only_admins_can_configure_areas_and_removal_preserves_recordings(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($student, 'sanctum')->postJson('/api/admin/monitoring-areas', ['name' => 'Road'])->assertForbidden();
        $areaId = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/monitoring-areas', ['name' => 'Road', 'is_active' => true])->assertCreated()->json('id');
        $upload = VideoUpload::create(['user_id' => $student->id, 'monitoring_area_id' => $areaId, 'original_filename' => 'clip.mp4', 'storage_path' => 'videos/clip.mp4', 'status' => 'processing']);
        $this->putJson('/api/admin/monitoring-areas/'.$areaId, ['name' => 'Campus road', 'description' => 'Access footage', 'is_active' => false])->assertOk();
        $this->assertDatabaseHas('monitoring_areas', ['id' => $areaId, 'name' => 'Campus road', 'is_active' => false]);
        $this->deleteJson('/api/admin/monitoring-areas/'.$areaId)->assertConflict();
        $upload->update(['status' => 'completed']);
        $this->deleteJson('/api/admin/monitoring-areas/'.$areaId)->assertNoContent();
        $this->assertDatabaseHas('video_uploads', ['id' => $upload->id, 'monitoring_area_id' => null, 'status' => 'completed']);
    }

    public function test_paused_areas_do_not_accept_new_uploads(): void
    {
        Storage::fake('local');
        $student = User::factory()->create();
        $area = MonitoringArea::create(['name' => 'Paused road', 'is_active' => false]);
        $this->actingAs($student, 'sanctum')->post('/api/videos', ['video' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4'), 'monitoring_area_id' => $area->id], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('video_uploads', 0);
    }
}
