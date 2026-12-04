<?php

namespace App\Console\Commands;

use App\Models\VideoUpload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneWorkerFiles extends Command
{
    protected $signature = 'analysis:prune-worker-files {--days=7 : Retain terminal worker artifacts for this many days} {--dry-run : Only report eligible jobs}';

    protected $description = 'Remove old terminal worker artifacts while retaining recordings and database results';

    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
        if ($days === false) {
            $this->error('Days must be between 1 and 365.');

            return self::FAILURE;
        }
        $disk = Storage::disk('local');
        $cutoff = now()->subDays($days)->getTimestamp();
        $count = 0;
        foreach ($disk->directories('yolo-jobs') as $directory) {
            if (! preg_match('~^yolo-jobs/([a-f0-9]{32})$~', $directory, $match) || is_link($disk->path($directory))) {
                continue;
            }
            $statusPath = $directory.'/status.json';
            if (! $disk->exists($statusPath) || $disk->lastModified($statusPath) >= $cutoff) {
                continue;
            }
            $status = json_decode($disk->get($statusPath), true);
            if (! in_array($status['status'] ?? null, ['completed', 'failed'], true)) {
                continue;
            }
            $upload = VideoUpload::where('processing_job_id', $match[1])->first();
            // A completed worker result may still need to be collected by Laravel.
            if ($upload && ($upload->status === 'processing' || (($status['status'] ?? null) === 'completed' && ! $upload->analysisResult()->exists()))) {
                continue;
            }
            if (! $this->option('dry-run') && ! $disk->deleteDirectory($directory)) {
                $this->error('Unable to prune worker artifacts. Check storage permissions.');

                return self::FAILURE;
            }
            $count++;
        }
        $this->info(($this->option('dry-run') ? 'Eligible' : 'Pruned')." worker jobs: {$count}.");

        return self::SUCCESS;
    }
}
