<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdministrator extends Command
{
    protected $signature = 'aeris:create-admin {email?} {--name= : Administrator display name}';

    protected $description = 'Create a new administrator using a privately entered password';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run interactively so the password can be entered privately.');

            return self::FAILURE;
        }
        $data = [
            'email' => $this->argument('email') ?? $this->ask('Administrator email'),
            'name' => $this->option('name') ?: $this->ask('Administrator name'),
            'password' => $this->secret('Password (at least 12 characters)'),
            'password_confirmation' => $this->secret('Confirm password'),
        ];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        User::create(['email' => $data['email'], 'name' => $data['name'], 'password' => $data['password'], 'role' => 'admin', 'account_status' => 'active']);
        $this->info('Administrator created. Existing accounts were not changed.');

        return self::SUCCESS;
    }
}
