<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_pages_use_the_asset_layout_and_disable_browser_validation(): void
    {
        $this->get('/signin')->assertOk()->assertSee('Sign In to Aeris')->assertSee('novalidate', false)->assertSee('images/auth/eye-artwork.png');
        $this->get('/signup')->assertOk()->assertSee('Get Started')->assertSee('personal-step');
        $this->get('/')->assertOk()->assertSee(route('login'));
    }

    public function test_registration_persists_profile_and_login_uses_the_database(): void
    {
        $registration = $this->postJson('/api/register', [
            'name' => 'Aeris Campus User', 'first_name' => 'Aeris', 'middle_name' => 'Campus',
            'last_name' => 'User', 'username' => 'aeris.student', 'account_type' => 'student',
            'email' => 'aeris@example.com', 'password' => 'test-password', 'password_confirmation' => 'test-password',
            'role' => 'admin',
        ])->assertCreated()->assertJsonPath('user.role', 'user');

        $this->assertDatabaseHas('users', ['email' => 'aeris@example.com', 'username' => 'aeris.student', 'account_type' => 'student', 'last_name' => 'User']);
        $this->assertTrue(Hash::check('test-password', User::firstOrFail()->password));
        $this->withToken($registration->json('token'))->getJson('/api/me')->assertOk()->assertJsonPath('user.email', 'aeris@example.com');
        $login = $this->postJson('/api/login', ['email' => 'aeris@example.com', 'password' => 'test-password'])->assertOk()->assertJsonStructure(['token', 'user']);
        $this->app['auth']->forgetGuards();
        $this->withToken($login->json('token'))->postJson('/api/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => explode('|', $login->json('token'))[0]]);
        $this->app['auth']->forgetGuards();
        $this->withToken($login->json('token'))->getJson('/api/me')->assertUnauthorized();
    }

    public function test_invalid_credentials_and_duplicate_accounts_are_rejected(): void
    {
        User::factory()->create(['email' => 'existing@example.com', 'username' => 'existing']);
        $this->postJson('/api/login', ['email' => 'existing@example.com', 'password' => 'wrong-password'])->assertStatus(422)->assertJsonPath('errors.password.0', "That password doesn't match. You have 4 attempts remaining.");
        $this->postJson('/api/register', ['name' => 'Duplicate', 'email' => 'existing@example.com', 'username' => 'existing', 'password' => 'test-password', 'password_confirmation' => 'test-password'])->assertUnprocessable()->assertJsonValidationErrors(['email', 'username']);
    }

    public function test_existing_registration_clients_remain_supported(): void
    {
        $this->postJson('/api/register', ['name' => 'Existing Client', 'email' => 'client@example.com', 'password' => 'test-password', 'password_confirmation' => 'test-password'])->assertCreated();
    }

    public function test_unknown_email_has_the_supplied_field_message(): void
    {
        $this->postJson('/api/login', ['email' => 'missing@example.com', 'password' => 'test-password'])->assertUnprocessable()->assertJsonPath('errors.email.0', "We couldn't find an account with that email. Check the spelling or sign up.");
    }

    public function test_failed_password_attempts_are_limited_and_expire(): void
    {
        User::factory()->create(['email' => 'limited@example.com', 'password' => 'correct-password']);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', ['email' => 'limited@example.com', 'password' => 'incorrect-password'])->assertUnprocessable()->assertJsonPath('attempts_remaining', 5 - $attempt);
        }
        $this->postJson('/api/login', ['email' => 'limited@example.com', 'password' => 'correct-password'])->assertStatus(429)->assertHeader('Retry-After');
        $this->travel(61)->seconds();
        $this->postJson('/api/login', ['email' => 'limited@example.com', 'password' => 'correct-password'])->assertOk();
        $this->postJson('/api/login', ['email' => 'limited@example.com', 'password' => 'incorrect-password'])->assertUnprocessable()->assertJsonPath('attempts_remaining', 4);
    }
}
