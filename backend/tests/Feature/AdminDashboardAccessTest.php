<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_page_requires_an_active_admin_token(): void
    {
        $this->get('/dashboard')->assertRedirect('/signin');
        $user = User::factory()->create(['role' => 'user']);
        $token = $user->createToken('api')->plainTextToken;
        $this->withUnencryptedCookie('aeris_dashboard_token', $token)->get('/dashboard')->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $admin->createToken('api')->plainTextToken;
        $this->withUnencryptedCookie('aeris_dashboard_token', $token)->get('/dashboard')->assertOk()->assertSee('User management');
        $admin->update(['account_status' => 'suspended']);
        $this->get('/dashboard')->assertForbidden();
        $admin->tokens()->delete();
        $this->get('/dashboard')->assertRedirect('/signin');
    }

    public function test_student_and_employee_tokens_cannot_access_any_dashboard_endpoint(): void
    {
        foreach (['student', 'employee'] as $type) {
            $user = User::factory()->create(['role' => 'user', 'account_type' => $type]);
            foreach (['summary', 'analyses', 'monitoring-areas', 'density-thresholds'] as $endpoint) {
                $this->actingAs($user, 'sanctum')->getJson('/api/dashboard/'.$endpoint)->assertForbidden();
            }
        }
    }

    public function test_only_admin_login_sets_the_http_only_dashboard_cookie(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => 'test-password']);
        $response = $this->postJson('/api/login', ['email' => $admin->email, 'password' => 'test-password'])->assertOk()->assertCookie('aeris_dashboard_token');
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'aeris_dashboard_token');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('/dashboard', $cookie->getPath());
        $this->withUnencryptedCookie('aeris_dashboard_token', $cookie->getValue())->get('/dashboard')->assertOk();
        $user = User::factory()->create(['role' => 'user', 'password' => 'test-password']);
        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'test-password'])->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'aeris_dashboard_token');
        $this->assertTrue($cookie->isCleared());
    }
}
