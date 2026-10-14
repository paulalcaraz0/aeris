<?php

namespace App\Console\Commands;

use App\Models\VideoUpload;
use App\Services\VideoAnalysisService;
use Illuminate\Console\Command;

class CollectAnalysisResults extends Command
{
    protected $signature = 'analysis:collect {--limit=100 : Maximum jobs to check per run}';

    protected $description = 'Save worker results and failures without browser polling';

    public function handle(VideoAnalysisService $service): int
    {
        if (config('services.ai.mode') !== 'python-http') {
            $this->comment('Background collection requires python-http mode.');

            return self::SUCCESS;
        }
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 1000.');

            return self::FAILURE;
        }

        $failures = 0;
        // Older checks rotate behind unchecked jobs, avoiding starvation when a worker is unreachable.
        $uploads = VideoUpload::where('status', 'processing')->orderBy('updated_at')->orderBy('id')->limit($limit)->get();
        foreach ($uploads as $upload) {
            try {
                $service->progress($upload);
                if ($upload->fresh()?->status === 'processing') {
                    VideoUpload::whereKey($upload->id)->where('status', 'processing')->where('processing_job_id', $upload->processing_job_id)->update(['updated_at' => now()]);
                }
            } catch (\Throwable $exception) {
                report($exception);
                $this->error("Unable to collect analysis {$upload->id}; see the application log.");
                $failures++;
            }
        }
        $this->info('Checked '.$uploads->count().' background analyses.');

        return $failures ? self::FAILURE : self::SUCCESS;
    }
}
