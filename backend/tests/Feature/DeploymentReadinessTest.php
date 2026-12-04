<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VideoUpload;
use App\Providers\AppServiceProvider;
use App\Services\VideoAnalysisService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeploymentReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function upload(User $user, array $attributes = []): VideoUpload
    {
        return VideoUpload::create(array_merge(['user_id' => $user->id, 'original_filename' => 'video.mp4', 'storage_path' => 'videos/video.mp4', 'status' => 'uploaded', 'submitted_at' => now()], $attributes));
    }

    public function test_normal_seeding_never_creates_or_resets_accounts(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.com', 'role' => 'admin', 'password' => 'a-private-password']);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 1);
        $this->assertTrue(Hash::check('a-private-password', $admin->fresh()->password));
        $this->assertDatabaseCount('density_thresholds', 3);
    }

    public function test_demo_seeding_is_blocked_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        app(DemoUserSeeder::class)->run();
    }

    public function test_private_admin_creation_does_not_overwrite_existing_accounts(): void
    {
        $this->artisan('aeris:create-admin', ['email' => 'owner@example.test', '--name' => 'Owner'])
            ->expectsQuestion('Password (at least 12 characters)', 'private-password-123')
            ->expectsQuestion('Confirm password', 'private-password-123')->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'owner@example.test', 'role' => 'admin', 'account_status' => 'active']);
        $this->artisan('aeris:create-admin', ['email' => 'owner@example.test', '--name' => 'Other'])
            ->expectsQuestion('Password (at least 12 characters)', 'different-password-123')
            ->expectsQuestion('Confirm password', 'different-password-123')->assertFailed();
        $this->assertTrue(Hash::check('private-password-123', User::first()->password));
    }

    public function test_tokens_expire_and_remember_me_has_a_bounded_lifetime(): void
    {
        $this->freezeTime();
        config(['deployment.token_minutes' => 60, 'deployment.remember_token_minutes' => 120]);
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'private-password']);
        $login = $this->postJson('/api/login', ['email' => $admin->email, 'password' => 'private-password'])->assertOk();
        $token = $admin->tokens()->first();
        $this->assertSame(now()->addHour()->toDateTimeString(), $token->expires_at->toDateTimeString());
        $this->travel(61)->minutes();
        $this->withToken($login->json('token'))->getJson('/api/me')->assertUnauthorized();
        $this->withUnencryptedCookie('aeris_dashboard_token', $login->json('token'))->get('/dashboard')->assertRedirect('/signin');
        $this->postJson('/api/login', ['email' => $admin->email, 'password' => 'private-password', 'remember' => true])->assertOk();
        $this->assertSame(now()->addMinutes(120)->toDateTimeString(), $admin->tokens()->latest('id')->first()->expires_at->toDateTimeString());
    }

    public function test_old_tokens_without_expiry_also_expire_on_the_dashboard(): void
    {
        config(['sanctum.expiration' => 60]);
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $admin->createToken('legacy');
        $token->accessToken->forceFill(['created_at' => now()->subHours(2)])->save();
        $this->withUnencryptedCookie('aeris_dashboard_token', $token->plainTextToken)->get('/dashboard')->assertRedirect('/signin');
    }

    public function test_forwarded_https_is_trusted_only_from_configured_proxies(): void
    {
        config(['deployment.trusted_proxies' => ['10.0.0.10'], 'session.secure' => false]);
        app()->getProvider(AppServiceProvider::class)->boot();
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'private-password']);
        $data = ['email' => $admin->email, 'password' => 'private-password'];
        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])->withHeaders(['X-Forwarded-Proto' => 'https'])->postJson('http://localhost/api/login', $data)->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'aeris_dashboard_token');
        $this->assertTrue($cookie->isSecure());
        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->postJson('http://localhost/api/login', $data)->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'aeris_dashboard_token');
        $this->assertFalse($cookie->isSecure());
    }

    public function test_production_demo_or_invalid_mode_never_produces_sample_results(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $upload = $this->upload(User::factory()->create());
        foreach (['demo', 'misspelled-mode'] as $mode) {
            config(['services.ai.mode' => $mode]);
            try {
                app(VideoAnalysisService::class)->analyze($upload);
                $this->fail('Production must reject sample/invalid processing.');
            } catch (\RuntimeException) {
                $this->assertSame('failed', $upload->fresh()->status);
                $this->assertDatabaseCount('analysis_results', 0);
            }
        }
    }

    public function test_configured_worker_url_model_and_storage_are_used(): void
    {
        Storage::fake('local');
        config(['services.ai.url' => 'http://127.0.0.1:9123/analyze', 'services.ai.model' => '/srv/aeris/model.pt']);
        $upload = $this->upload(User::factory()->create());
        Http::fake(['http://127.0.0.1:9123/jobs' => Http::response(['job_id' => str_repeat('a', 32)], 202)]);
        app(VideoAnalysisService::class)->startJob($upload, []);
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:9123/jobs' && $request['model'] === '/srv/aeris/model.pt' && $request['video'] === Storage::disk('local')->path($upload->storage_path));
    }

    public function test_collector_saves_results_without_a_browser_and_is_idempotent(): void
    {
        config(['services.ai.mode' => 'python-http']);
        $job = str_repeat('b', 32);
        $upload = $this->upload(User::factory()->create(), ['status' => 'processing', 'processing_job_id' => $job]);
        Http::fake(['*/jobs/'.$job => Http::response(['status' => 'completed', 'result' => ['total_frames_processed' => 1, 'detections' => []]])]);
        $this->artisan('analysis:collect')->assertSuccessful();
        $this->artisan('analysis:collect')->assertSuccessful();
        $this->assertSame('completed', $upload->fresh()->status);
        $this->assertDatabaseCount('analysis_results', 1);
        $this->assertDatabaseCount('grid_density_cells', 64);
        Http::assertSentCount(1);
    }

    public function test_worker_restart_and_stuck_jobs_are_retryable(): void
    {
        config(['services.ai.mode' => 'python-http']);
        Storage::fake('local');
        $user = User::factory()->create();
        $missing = $this->upload($user, ['status' => 'processing', 'processing_job_id' => str_repeat('c', 32)]);
        $stuck = $this->upload($user, ['status' => 'processing', 'processing_started_at' => now()->subHours(4)]);
        Storage::disk('local')->put($missing->storage_path, 'recording');
        Http::fake(['*' => Http::response([], 404)]);
        $this->artisan('analysis:collect')->assertSuccessful();
        $this->assertSame('failed', $missing->fresh()->status);
        $this->assertSame('failed', $stuck->fresh()->status);
        Storage::disk('local')->assertExists($missing->storage_path);
    }

    public function test_unreachable_worker_does_not_extend_the_job_deadline(): void
    {
        config(['services.ai.mode' => 'python-http', 'services.ai.max_job_age' => 600]);
        $upload = $this->upload(User::factory()->create(), ['status' => 'processing', 'processing_job_id' => str_repeat('d', 32), 'processing_started_at' => now()]);
        Http::fake(['*' => Http::failedConnection()]);
        $this->artisan('analysis:collect')->assertSuccessful();
        $this->assertSame('processing', $upload->fresh()->status);
        $this->travel(11)->minutes();
        $this->artisan('analysis:collect')->assertSuccessful();
        $this->assertSame('failed', $upload->fresh()->status);
    }

    public function test_completed_results_survive_a_long_scheduler_outage(): void
    {
        config(['services.ai.mode' => 'python-http']);
        $job = str_repeat('e', 32);
        $upload = $this->upload(User::factory()->create(), ['status' => 'processing', 'processing_job_id' => $job, 'processing_started_at' => now()->subDay()]);
        Http::fake(['*/jobs/'.$job => Http::response(['status' => 'completed', 'result' => ['total_frames_processed' => 1, 'detections' => []]])]);
        $this->artisan('analysis:collect')->assertSuccessful();
        $this->assertSame('completed', $upload->fresh()->status);
        $this->assertDatabaseCount('analysis_results', 1);
    }

    public function test_duplicate_analysis_and_account_capacity_are_rejected_before_worker_calls(): void
    {
        config(['services.ai.mode' => 'python-http', 'deployment.active_analyses_per_user' => 1]);
        $user = User::factory()->create();
        $active = $this->upload($user, ['status' => 'processing']);
        $next = $this->upload($user);
        Http::fake();
        $this->actingAs($user, 'sanctum')->postJson('/api/videos/'.$active->id.'/analyze')->assertConflict();
        $this->postJson('/api/videos/'.$next->id.'/analyze')->assertStatus(429);
        Http::assertNothingSent();
        $this->assertSame('uploaded', $next->fresh()->status);
    }

    public function test_busy_worker_keeps_the_upload_available_for_retry(): void
    {
        config(['services.ai.mode' => 'python-http']);
        $user = User::factory()->create();
        $upload = $this->upload($user);
        Http::fake(['*' => Http::response(['message' => 'Queue full'], 429)]);
        $this->actingAs($user, 'sanctum')->postJson('/api/videos/'.$upload->id.'/analyze')->assertStatus(429);
        $this->assertSame('uploaded', $upload->fresh()->status);
        $this->assertNull($upload->fresh()->processing_started_at);
    }

    public function test_storage_quota_is_enforced_before_saving_files(): void
    {
        Storage::fake('local');
        config(['deployment.storage_quota_mb' => 1]);
        $user = User::factory()->create();
        $this->upload($user, ['file_size' => 1024 * 1024]);
        $this->actingAs($user, 'sanctum')->postJson('/api/videos', ['video' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')])->assertUnprocessable()->assertJsonValidationErrors('video');
        $this->assertSame([], Storage::disk('local')->allFiles('videos'));
        $this->assertDatabaseCount('video_uploads', 1);
    }

    public function test_registration_rate_limit_and_suspended_token_access(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/register', [])->assertUnprocessable();
        }
        $this->postJson('/api/register', [])->assertStatus(429);
        $suspended = User::factory()->create(['account_status' => 'suspended']);
        $upload = $this->upload($suspended);
        $this->actingAs($suspended, 'sanctum')->getJson('/api/videos/'.$upload->id)->assertForbidden();
    }

    public function test_production_checker_rejects_demo_passwords(): void
    {
        Storage::fake('local');
        User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.debug' => false, 'app.url' => 'https://monitor.campus.test', 'session.secure' => true, 'services.ai.mode' => 'python-http']);
        $this->artisan('aeris:deployment-check')->expectsOutput('A demo account still has its default password. Secure or remove it before launch.')->assertFailed();
        User::first()->update(['password' => 'private-admin-password']);
        $this->artisan('aeris:deployment-check')->assertSuccessful();
    }

    public function test_worker_retention_preserves_active_and_uncollected_results_and_recordings(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $user = User::factory()->create();
        $active = str_repeat('a', 32);
        $uncollected = str_repeat('b', 32);
        $terminal = str_repeat('c', 32);
        $this->upload($user, ['status' => 'processing', 'processing_job_id' => $active]);
        $this->upload($user, ['status' => 'failed', 'processing_job_id' => $uncollected]);
        foreach ([$active, $uncollected, $terminal] as $job) {
            $disk->put('yolo-jobs/'.$job.'/status.json', json_encode(['status' => 'completed']));
            touch($disk->path('yolo-jobs/'.$job.'/status.json'), now()->subDays(10)->getTimestamp());
        }
        $disk->put('videos/video.mp4', 'recording');
        $this->artisan('analysis:prune-worker-files', ['--dry-run' => true])->expectsOutput('Eligible worker jobs: 1.')->assertSuccessful();
        $disk->assertExists('yolo-jobs/'.$terminal.'/status.json');
        $this->artisan('analysis:prune-worker-files')->assertSuccessful();
        $disk->assertMissing('yolo-jobs/'.$terminal.'/status.json');
        $disk->assertExists('yolo-jobs/'.$active.'/status.json');
        $disk->assertExists('yolo-jobs/'.$uncollected.'/status.json');
        $disk->assertExists('videos/video.mp4');
        $this->assertDatabaseCount('video_uploads', 2);
    }
}
