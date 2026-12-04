<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class CheckDeployment extends Command
{
    protected $signature = 'aeris:deployment-check {--worker : Also check the private YOLO health endpoint}';

    protected $description = 'Check production configuration without exposing credentials';

    public function handle(): int
    {
        $problems = [];
        if (! app()->environment('production')) {
            $problems[] = 'APP_ENV must be production.';
        }
        if (config('app.debug')) {
            $problems[] = 'APP_DEBUG must be false.';
        }
        $url = config('app.url');
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1', 'example.com', 'aeris.example.com'])) {
            $problems[] = 'APP_URL must be the real HTTPS deployment URL.';
        }
        if (! config('app.key')) {
            $problems[] = 'Generate a stable APP_KEY before deployment.';
        }
        if (! config('session.secure')) {
            $problems[] = 'SESSION_SECURE_COOKIE must be true.';
        }
        if (config('services.ai.mode') !== 'python-http') {
            $problems[] = 'Use AI_PROCESSOR_MODE=python-http for background production inference.';
        }
        foreach (['upload_max_kb', 'storage_quota_mb', 'active_analyses_per_user', 'token_minutes', 'remember_token_minutes'] as $setting) {
            if (config('deployment.'.$setting) < 1) {
                $problems[] = "Deployment setting {$setting} must be positive.";
            }
        }
        if (config('services.ai.timeout') < 1 || config('services.ai.max_job_age') < config('services.ai.timeout')) {
            $problems[] = 'Processor time limits must be positive and the job age must allow for inference and queue wait.';
        }
        foreach ([storage_path(), app()->bootstrapPath('cache'), Storage::disk('local')->path('')] as $path) {
            if (! is_dir($path) || ! is_writable($path)) {
                $problems[] = 'Storage and application cache directories must exist and be writable.';
                break;
            }
        }
        try {
            DB::select('select 1');
            // Query a new column as well as the table to detect missing deployment migrations.
            DB::table('video_uploads')->select('processing_started_at')->limit(1)->get();
            if (! User::where('role', 'admin')->where('account_status', 'active')->exists()) {
                $problems[] = 'Create an active administrator with aeris:create-admin.';
            }
            foreach (User::whereIn('email', ['admin@example.com', 'user@example.com'])->get() as $user) {
                if (Hash::check('password', $user->password)) {
                    $problems[] = 'A demo account still has its default password. Secure or remove it before launch.';
                    break;
                }
            }
        } catch (\Throwable) {
            $problems[] = 'Database connection or migrations are incomplete.';
        }
        if ($this->option('worker')) {
            try {
                $health = preg_replace('~/analyze/?$~', '', rtrim(config('services.ai.url'), '/')).'/health';
                $response = Http::timeout(5)->get($health)->throw()->json();
                if (($response['status'] ?? null) !== 'ok') {
                    $problems[] = 'The YOLO worker health check did not pass.';
                }
            } catch (\Throwable) {
                $problems[] = 'The YOLO worker cannot be reached.';
            }
        }
        foreach ($problems as $problem) {
            $this->error($problem);
        }
        if ($problems) {
            return self::FAILURE;
        }
        $this->info('Deployment configuration checks passed. Still verify HTTPS, real inference, scheduler, backups and capacity on the server.');

        return self::SUCCESS;
    }
}
