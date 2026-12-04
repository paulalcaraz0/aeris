<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo accounts are restricted to local and testing environments.');
        }

        // Never reset the credentials of an existing account.
        User::firstOrCreate(['email' => 'admin@example.com'], ['name' => 'Demo Administrator', 'password' => 'password', 'role' => 'admin']);
        User::firstOrCreate(['email' => 'user@example.com'], ['name' => 'Demo User', 'password' => 'password', 'role' => 'user']);
    }
}
