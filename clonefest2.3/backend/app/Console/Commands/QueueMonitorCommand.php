<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Image;

class QueueMonitorCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'clonefest:queue-monitor
                            {--watch : Continuously monitor queues}
                            {--interval=10 : Monitoring interval in seconds}
                            {--queue=* : Specific queues to monitor}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Monitor CloneFest queue health and performance';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        if ($this->option('watch')) {
            $this->watchQueues();
        } else {
            $this->showQueueStatus();
        }

        return 0;
    }

    /**
     * Continuously monitor queues
     */
    protected function watchQueues(): void
    {
        $interval = $this->option('interval');

        $this->info("Starting queue monitoring (Press Ctrl+C to stop)");
        $this->info("Refresh interval: {$interval} seconds");
        $this->line("");

        while (true) {
            // Clear screen (cross-platform)
            if (PHP_OS_FAMILY === 'Windows') {
                system('cls');
            } else {
                system('clear');
            }

            $this->info("CloneFest Queue Monitor - " . now()->format('Y-m-d H:i:s'));
            $this->line(str_repeat('=', 60));

            $this->showQueueStatus();

            sleep($interval);
        }
    }

    /**
     * Show current queue status
     */
    protected function showQueueStatus(): void
    {
        $queues = $this->option('queue');
        if (empty($queues)) {
            $queues = ['default', 'image-processing', 'high-priority', 'low-priority'];
        }

        // Show queue sizes
        $this->info("Queue Sizes:");
        $this->line("");

        $totalJobs = 0;
        foreach ($queues as $queueName) {
            $size = $this->getQueueSize($queueName);
            $totalJobs += $size;

            $status = $size == 0 ? '<info>✓</info>' : ($size > 10 ? '<error>!</error>' : '<comment>~</comment>');
            $this->line("  {$status} {$queueName}: {$size} jobs pending");
        }

        $this->line("");
        $this->info("Total pending jobs: {$totalJobs}");

        // Show failed jobs
        $failedJobs = $this->getFailedJobCount();
        if ($failedJobs > 0) {
            $this->line("");
            $this->error("Failed jobs: {$failedJobs}");
            $this->line("Run 'php artisan queue:failed' to see details");
            $this->line("Run 'php artisan queue:retry all' to retry failed jobs");
        }

        // Show processing statistics
        $this->line("");
        $this->showProcessingStats();

        // Show job batches
        $this->line("");
        $this->showBatchStats();

        // Show warnings if any
        $this->line("");
        $this->showWarnings($totalJobs, $failedJobs);
    }

    /**
     * Get queue size for a specific queue
     */
    protected function getQueueSize(string $queueName): int
    {
        try {
            $redis = Redis::connection();
            $key = config('database.redis.options.prefix', '') . $queueName;
            return $redis->llen($key);
        } catch (\Exception $e) {
            $this->warn("Could not get size for queue {$queueName}: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get failed job count
     */
    protected function getFailedJobCount(): int
    {
        try {
            return DB::table('failed_jobs')->count();
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * Show image processing statistics
     */
    protected function showProcessingStats(): void
    {
        try {
            $stats = [
                'pending' => Image::where('processing_status', 'pending')->count(),
                'processing' => Image::where('processing_status', 'processing')->count(),
                'completed' => Image::where('processing_status', 'completed')->count(),
                'failed' => Image::where('processing_status', 'failed')->count(),
            ];

            $this->info("Image Processing Status:");
            foreach ($stats as $status => $count) {
                $icon = match($status) {
                    'pending' => '⏳',
                    'processing' => '🔄',
                    'completed' => '✅',
                    'failed' => '❌',
                    default => '•'
                };
                $this->line("  {$icon} {$status}: {$count} images");
            }

            // Show recent processing activity
            $recentlyProcessed = Image::where('processed_at', '>', now()->subMinutes(5))
                                   ->where('processing_status', 'completed')
                                   ->count();

            if ($recentlyProcessed > 0) {
                $this->line("  📈 Processed in last 5 minutes: {$recentlyProcessed}");
            }

        } catch (\Exception $e) {
            $this->warn("Could not fetch processing stats: " . $e->getMessage());
        }
    }

    /**
     * Show batch processing statistics
     */
    protected function showBatchStats(): void
    {
        try {
            $activeBatches = DB::table('job_batches')
                              ->where('finished_at', null)
                              ->where('cancelled_at', null)
                              ->count();

            if ($activeBatches > 0) {
                $this->info("Active Batches: {$activeBatches}");

                $batches = DB::table('job_batches')
                            ->where('finished_at', null)
                            ->where('cancelled_at', null)
                            ->limit(5)
                            ->get(['id', 'name', 'total_jobs', 'pending_jobs', 'created_at']);

                foreach ($batches as $batch) {
                    $progress = $batch->total_jobs > 0 ?
                        round((($batch->total_jobs - $batch->pending_jobs) / $batch->total_jobs) * 100, 1) : 0;

                    $this->line("  📦 {$batch->name}: {$progress}% ({$batch->pending_jobs}/{$batch->total_jobs} remaining)");
                }
            }

        } catch (\Exception $e) {
            // Job batching might not be set up, ignore
        }
    }

    /**
     * Show warnings based on queue status
     */
    protected function showWarnings(int $totalJobs, int $failedJobs): void
    {
        $warnings = [];

        if ($totalJobs > 100) {
            $warnings[] = "High queue load: {$totalJobs} pending jobs";
        }

        if ($failedJobs > 0) {
            $warnings[] = "Failed jobs detected: {$failedJobs} jobs need attention";
        }

        // Check for stale processing jobs
        try {
            $staleJobs = Image::where('processing_status', 'processing')
                             ->where('updated_at', '<', now()->subMinutes(30))
                             ->count();

            if ($staleJobs > 0) {
                $warnings[] = "Stale processing jobs: {$staleJobs} images stuck in processing";
            }
        } catch (\Exception $e) {
            // Ignore
        }

        if (!empty($warnings)) {
            $this->warn("Warnings:");
            foreach ($warnings as $warning) {
                $this->line("  ⚠️  {$warning}");
            }

            $this->line("");
            $this->info("Suggested actions:");
            $this->line("  • Check worker processes: php artisan clonefest:queue-worker status");
            $this->line("  • Restart workers: php artisan clonefest:queue-worker restart");
            $this->line("  • Clear failed jobs: php artisan queue:flush");
        } else {
            $this->info("✨ All queues healthy!");
        }
    }
}
