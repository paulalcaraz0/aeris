<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function profile(User $user, string $status = 'active'): array
    {
        return ['name' => $user->name, 'email' => $user->email, 'account_type' => 'student', 'account_status' => $status];
    }

    public function test_students_cannot_read_or_modify_workspace_accounts(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user, 'sanctum')->getJson('/api/admin/users')->assertForbidden();
        $this->patchJson('/api/admin/users/'.$user->id, $this->profile($user))->assertForbidden();
        $this->postJson('/api/admin/users', [])->assertForbidden();
        $this->postJson('/api/admin/users/'.$user->id.'/reset-password', [])->assertForbidden();
    }

    public function test_counts_are_workspace_totals_while_table_is_filtered_and_paginated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->count(9)->create(['account_type' => 'student', 'account_status' => 'active']);
        User::factory()->create(['name' => 'Pending Employee', 'account_type' => 'employee', 'account_status' => 'pending']);
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/users')->assertOk()->assertJsonCount(8, 'data')->assertJsonPath('total', 11)->assertJsonPath('metrics.registered', 11)->assertJsonPath('metrics.active', 10);
        $this->getJson('/api/admin/users?search=Pending&account_type=employee&account_status=pending')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('metrics.registered', 11)->assertJsonPath('data.0.name', 'Pending Employee');
    }

    public function test_admin_creates_and_edits_user_without_promoting_access_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/users', ['name' => 'New Person', 'email' => 'new@example.com', 'account_type' => 'employee', 'account_status' => 'pending', 'password' => 'test-password', 'password_confirmation' => 'test-password', 'role' => 'admin'])->assertCreated()->assertJsonPath('role', 'user')->assertJsonMissingPath('password');
        $user = User::findOrFail($response->json('id'));
        $this->assertTrue(Hash::check('test-password', $user->password));
        $this->patchJson('/api/admin/users/'.$user->id, $this->profile($user))->assertOk()->assertJsonPath('account_status', 'active');
        $this->postJson('/api/admin/users', ['email' => 'bad'])->assertUnprocessable();
    }

    public function test_suspension_revokes_tokens_and_blocks_login_until_activation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user', 'password' => 'test-password']);
        $user->createToken('existing');
        $this->actingAs($admin, 'sanctum')->patchJson('/api/admin/users/'.$user->id, $this->profile($user, 'suspended'))->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'test-password'])->assertForbidden();
        $this->patchJson('/api/admin/users/'.$user->id, $this->profile($user))->assertOk();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'test-password'])->assertOk();
    }

    public function test_reset_password_requires_confirmation_and_revokes_existing_sessions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);
        $user->createToken('existing');
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/users/'.$user->id.'/reset-password', ['password' => 'new-password'])->assertUnprocessable();
        $this->postJson('/api/admin/users/'.$user->id.'/reset-password', ['password' => 'new-password', 'password_confirmation' => 'new-password'])->assertOk();
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_admin_cannot_suspend_demote_or_delete_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum')->patchJson('/api/admin/users/'.$admin->id, $this->profile($admin, 'suspended'))->assertUnprocessable();
        $this->patchJson('/api/admin/users/'.$admin->id.'/role', ['role' => 'user'])->assertUnprocessable();
        $this->deleteJson('/api/admin/users/'.$admin->id)->assertUnprocessable();
    }

    public function test_status_changes_preserve_existing_profile_and_classification(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['account_type' => null]);
        $this->actingAs($admin, 'sanctum')->patchJson('/api/admin/users/'.$user->id, ['account_status' => 'suspended'])->assertOk()->assertJsonPath('account_type', null)->assertJsonPath('name', $user->name);
    }
}
