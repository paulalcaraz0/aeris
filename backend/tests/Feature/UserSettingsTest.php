<?php

namespace Tests\Feature;

use App\Models\MonitoringArea;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_and_profile_preferences_are_personal_atomic_and_do_not_change_role(): void
    {
        $this->getJson('/api/user-dashboard/settings')->assertUnauthorized();
        $user = User::factory()->create(['role' => 'user', 'password' => 'test-password']);
        $other = User::factory()->create(['role' => 'user']);
        $area = MonitoringArea::create(['name' => 'Main gate', 'is_active' => true]);
        $prefs = ['default_area_id' => $area->id, 'date_range' => '7', 'compact_rows' => true, 'show_grid' => false, 'reduced_motion' => true];
        $this->actingAs($user, 'sanctum')->getJson('/api/user-dashboard/settings')->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonPath('preferences.show_grid', true)->assertJsonPath('system.database', 'SQLite')->assertJsonMissingPath('thresholds')->assertJsonMissingPath('user.password');
        $body = ['name' => 'Updated name', 'email' => $user->email, 'preferences' => $prefs, 'role' => 'admin', 'user_id' => $other->id];
        $this->patchJson('/api/user-dashboard/settings', $body)->assertOk()->assertJsonPath('user.role', 'user')->assertJsonPath('preferences', $prefs);
        $this->getJson('/api/user-dashboard/settings')->assertJsonPath('user.name', 'Updated name')->assertJsonPath('preferences', $prefs);
        $this->assertSame($other->name, $other->fresh()->name);
        $area->update(['is_active' => false]);
        $this->patchJson('/api/user-dashboard/settings', array_replace($body, ['name' => 'Invalid name']))->assertUnprocessable();
        $this->assertSame('Updated name', $user->fresh()->name);
        $area->update(['is_active' => true]);
        $body['email'] = 'changed@example.test';
        $this->patchJson('/api/user-dashboard/settings', $body)->assertUnprocessable();
        $this->patchJson('/api/user-dashboard/settings', $body + ['current_password' => 'wrong'])->assertUnprocessable();
        $this->assertSame($user->email, $user->fresh()->email);
        $this->patchJson('/api/user-dashboard/settings', $body + ['current_password' => 'test-password'])->assertOk();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->patchJson('/api/user-dashboard/settings', array_replace($body, ['email' => $other->email, 'current_password' => 'test-password']))->assertUnprocessable();
        $this->putJson('/api/admin/settings/thresholds', [])->assertForbidden();
    }

    public function test_password_changes_check_current_password_and_revoke_other_sessions(): void
    {
        $admin = User::factory()->create(['role' => 'user', 'password' => 'test-password']);
        $token = $admin->createToken('current')->plainTextToken;
        $other = $admin->createToken('other');
        $this->withToken($token)->postJson('/api/user-dashboard/settings/password', ['current_password' => 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertUnprocessable();
        $this->postJson('/api/user-dashboard/settings/password', ['current_password' => 'test-password', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertOk();
        $this->assertTrue(Hash::check('new-password', $admin->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $other->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => explode('|', $token)[0]]);
    }

    public function test_photo_is_validated_private_and_only_visible_to_its_owner(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'user']);
        $this->actingAs($admin, 'sanctum')->postJson('/api/user-dashboard/settings/photo', ['photo' => UploadedFile::fake()->create('bad.txt', 1, 'text/plain')])->assertUnprocessable();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
        $this->postJson('/api/user-dashboard/settings/photo', ['photo' => UploadedFile::fake()->createWithContent('photo.png', $png)])->assertOk();
        Storage::disk('local')->assertExists($admin->fresh()->profile_photo_path);
        $this->get('/api/user-dashboard/settings/photo')->assertOk();
        $other = User::factory()->create(['role' => 'user']);
        $this->actingAs($other, 'sanctum')->getJson('/api/user-dashboard/settings/photo')->assertNotFound();
    }

    public function test_deactivation_checks_password_preserves_recordings_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['role' => 'user', 'password' => 'test-password']);
        $user->createToken('api');
        $upload = VideoUpload::create(['user_id' => $user->id, 'original_filename' => 'clip.mp4', 'storage_path' => 'clip.mp4', 'status' => 'uploaded', 'submitted_at' => now()]);
        $this->actingAs($user, 'sanctum')->postJson('/api/user-dashboard/settings/deactivate', ['current_password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/user-dashboard/settings/deactivate', ['current_password' => 'test-password'])->assertOk();
        $this->assertSame('suspended', $user->fresh()->account_status);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('video_uploads', ['id' => $upload->id]);
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'test-password']);
        $this->actingAs($admin, 'sanctum')->postJson('/api/user-dashboard/settings/deactivate', ['current_password' => 'test-password'])->assertUnprocessable();
    }
}
