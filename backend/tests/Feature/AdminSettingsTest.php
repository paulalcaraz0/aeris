<?php

namespace Tests\Feature;

use App\Models\MonitoringArea;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\DensityClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_require_admin_and_use_real_environment_values(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user, 'sanctum')->getJson('/api/admin/settings')->assertForbidden();
        foreach (['profile' => 'PATCH', 'preferences' => 'PUT', 'thresholds' => 'PUT', 'password' => 'POST', 'photo' => 'POST', 'deactivate' => 'POST'] as $path => $method) {
            $this->json($method, '/api/admin/settings/'.$path)->assertForbidden();
        }
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/settings')->assertOk()->assertJsonPath('user.name', $admin->name)->assertJsonPath('system.database', 'SQLite')->assertJsonPath('thresholds.medium_min', 5)->assertJsonPath('preferences.show_grid', true)->assertJsonMissingPath('user.profile_photo_path');
    }

    public function test_profile_changes_preserve_admin_role_and_email_changes_require_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'test-password']);
        $this->actingAs($admin, 'sanctum')->patchJson('/api/admin/settings/profile', ['name' => 'Campus Admin', 'email' => $admin->email, 'role' => 'user'])->assertOk()->assertJsonPath('user.role', 'admin');
        $this->patchJson('/api/admin/settings/profile', ['name' => 'Campus Admin', 'email' => 'changed@example.com', 'current_password' => 'wrong'])->assertUnprocessable();
        $this->patchJson('/api/admin/settings/profile', ['name' => 'Campus Admin', 'email' => 'changed@example.com', 'current_password' => 'test-password'])->assertOk()->assertJsonPath('user.email', 'changed@example.com');
    }

    public function test_page_save_updates_profile_and_preferences_together(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'test-password']);
        $preferences = ['default_area_id' => null, 'date_range' => '7', 'compact_rows' => true, 'show_grid' => false, 'reduced_motion' => true];
        $payload = ['name' => 'Updated Admin', 'email' => 'updated@example.test', 'current_password' => 'test-password', 'role' => 'user', 'preferences' => $preferences];
        $this->actingAs($admin, 'sanctum')->patchJson('/api/admin/settings', $payload)->assertOk()
            ->assertJsonPath('user.name', 'Updated Admin')->assertJsonPath('user.role', 'admin')->assertJsonPath('preferences', $preferences);
        $this->assertSame($preferences, $admin->fresh()->dashboard_preferences);
        $this->assertNull($admin->fresh()->email_verified_at);
        $this->actingAs(User::factory()->create(['role' => 'user']), 'sanctum')->patchJson('/api/admin/settings', $payload)->assertForbidden();
    }

    public function test_invalid_page_save_leaves_both_profile_and_preferences_unchanged(): void
    {
        $original = ['date_range' => 'all', 'show_grid' => true];
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'test-password', 'dashboard_preferences' => $original]);
        $payload = ['name' => 'Changed', 'email' => 'changed@example.test', 'current_password' => 'wrong', 'preferences' => ['default_area_id' => null, 'date_range' => '7', 'compact_rows' => true, 'show_grid' => false, 'reduced_motion' => false]];
        $this->actingAs($admin, 'sanctum')->patchJson('/api/admin/settings', $payload)->assertUnprocessable();
        $this->assertSame($original, $admin->fresh()->dashboard_preferences);
        $this->assertNotSame('Changed', $admin->fresh()->name);
        $payload['current_password'] = 'test-password';
        $payload['preferences']['date_range'] = 'invalid';
        $this->patchJson('/api/admin/settings', $payload)->assertUnprocessable();
        $this->assertSame($original, $admin->fresh()->dashboard_preferences);
        $this->assertNotSame('changed@example.test', $admin->fresh()->email);
    }

    public function test_preferences_persist_and_date_range_filters_use_workspace_uploads(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $area = MonitoringArea::create(['name' => 'Road', 'is_active' => true]);
        $prefs = ['default_area_id' => $area->id, 'date_range' => '7', 'compact_rows' => true, 'show_grid' => false, 'reduced_motion' => true];
        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/settings/preferences', $prefs)->assertOk()->assertJsonPath('preferences.date_range', '7');
        $this->getJson('/api/admin/settings')->assertJsonPath('preferences', $prefs);
        $this->putJson('/api/admin/settings/preferences', array_merge($prefs, ['default_area_id' => 999]))->assertUnprocessable();
        foreach (['2026-10-01', '2026-10-08'] as $day) {
            VideoUpload::create(['user_id' => $admin->id, 'monitoring_area_id' => $area->id, 'original_filename' => 'clip.mp4', 'storage_path' => 'clip.mp4', 'submitted_at' => $day, 'status' => 'uploaded']);
        }
        $query = '?date_from=2026-10-02&date_to=2026-10-08';
        $this->getJson('/api/dashboard/summary'.$query)->assertOk()->assertJsonPath('total_uploads', 1);
        $this->getJson('/api/dashboard/monitoring-areas'.$query)->assertOk()->assertJsonPath('0.video_uploads_count', 1);
    }

    public function test_threshold_ranges_are_atomic_contiguous_and_used_by_classifier(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $area = MonitoringArea::create(['name' => 'Road', 'is_active' => true]);
        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/settings/thresholds', ['medium_min' => 3, 'high_min' => 7])->assertOk();
        $this->assertDatabaseCount('density_thresholds', 3);
        $this->putJson('/api/admin/settings/thresholds', ['medium_min' => 7, 'high_min' => 7])->assertUnprocessable();
        $this->putJson('/api/admin/settings/thresholds', ['medium_min' => 1.5, 'high_min' => 7])->assertUnprocessable();
        $this->getJson('/api/admin/settings?area_id='.$area->id)->assertJsonPath('thresholds.medium_min', 3)->assertJsonPath('thresholds.inherited', true);
        $this->putJson('/api/admin/settings/thresholds', ['area_id' => $area->id, 'medium_min' => 1, 'high_min' => 2])->assertOk();
        $classifier = app(DensityClassifier::class);
        foreach ([0 => 'Low', 2 => 'Low', 3 => 'Medium', 6 => 'Medium', 7 => 'High'] as $count => $expected) {
            $this->assertSame($expected, $classifier->classify($count));
        }
        $this->assertSame('High', $classifier->classify(2, $area->id));
        $this->assertDatabaseHas('density_thresholds', ['monitoring_area_id' => $area->id, 'classification' => 'Low', 'minimum_count' => 0, 'maximum_count' => 0, 'updated_by' => $admin->id]);
    }

    public function test_password_changes_check_current_password_and_revoke_other_sessions(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'test-password']);
        $token = $admin->createToken('current')->plainTextToken;
        $other = $admin->createToken('other');
        $this->withToken($token)->postJson('/api/admin/settings/password', ['current_password' => 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertUnprocessable();
        $this->postJson('/api/admin/settings/password', ['current_password' => 'test-password', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertOk();
        $this->assertTrue(Hash::check('new-password', $admin->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $other->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => explode('|', $token)[0]]);
    }

    public function test_photo_is_validated_private_and_only_visible_to_its_owner(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/settings/photo', ['photo' => UploadedFile::fake()->create('bad.txt', 1, 'text/plain')])->assertUnprocessable();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
        $this->postJson('/api/admin/settings/photo', ['photo' => UploadedFile::fake()->createWithContent('photo.png', $png)])->assertOk();
        Storage::disk('local')->assertExists($admin->fresh()->profile_photo_path);
        $this->get('/api/admin/settings/photo')->assertOk();
        $other = User::factory()->create(['role' => 'admin']);
        $this->actingAs($other, 'sanctum')->getJson('/api/admin/settings/photo')->assertNotFound();
    }

    public function test_deactivation_preserves_last_admin_and_revokes_sessions_when_allowed(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'test-password']);
        $admin->createToken('api');
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/settings/deactivate', ['current_password' => 'test-password'])->assertUnprocessable();
        User::factory()->create(['role' => 'admin']);
        $this->postJson('/api/admin/settings/deactivate', ['current_password' => 'test-password'])->assertOk();
        $this->assertSame('suspended', $admin->fresh()->account_status);
        $this->assertSame(0, $admin->tokens()->count());
    }
}
