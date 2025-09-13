<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class QueueWorkerCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'clonefest:queue-worker
                            {action : start, stop, status, restart}
                            {--queue=default : Queue name to process}
                            {--workers=3 : Number of worker processes}
                            {--timeout=60 : Worker timeout in seconds}
                            {--memory=512 : Memory limit in MB}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Manage CloneFest queue workers for image processing';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $action = $this->argument('action');

        switch ($action) {
            case 'start':
                $this->startWorkers();
                break;
            case 'stop':
                $this->stopWorkers();
                break;
            case 'restart':
                $this->restartWorkers();
                break;
            case 'status':
                $this->showStatus();
                break;
            default:
                $this->error("Invalid action: {$action}");
                $this->info("Available actions: start, stop, restart, status");
                return 1;
        }

        return 0;
    }

    /**
     * Start queue workers
     */
    protected function startWorkers(): void
    {
        $queue = $this->option('queue');
        $workers = $this->option('workers');
        $timeout = $this->option('timeout');
        $memory = $this->option('memory');

        $this->info("Starting {$workers} queue workers for queue: {$queue}");

        // Start multiple worker processes
        for ($i = 1; $i <= $workers; $i++) {
            $this->info("Starting worker {$i}...");

            // Run queue worker in background (Windows compatible)
            $command = "php artisan queue:work redis --queue={$queue} --timeout={$timeout} --memory={$memory} --tries=3 --delay=3";

            if (PHP_OS_FAMILY === 'Windows') {
                pclose(popen("start /B {$command}", "r"));
            } else {
                exec("{$command} > /dev/null 2>&1 &");
            }
        }

        $this->info("Queue workers started successfully!");
        $this->info("Workers are processing queue: {$queue}");
        $this->warn("Use 'php artisan clonefest:queue-worker status' to check worker status");
    }

    /**
     * Stop queue workers
     */
    protected function stopWorkers(): void
    {
        $this->info("Stopping all queue workers...");

        if (PHP_OS_FAMILY === 'Windows') {
            // Kill PHP processes running queue:work on Windows
            exec('taskkill /F /IM php.exe 2>nul', $output, $returnVar);
            if ($returnVar === 0) {
                $this->info("Queue workers stopped successfully!");
            } else {
                $this->warn("No queue workers found running");
            }
        } else {
            // Kill queue worker processes on Unix-like systems
            exec('pkill -f "queue:work"', $output, $returnVar);
            $this->info("Queue workers stopped!");
        }
    }

    /**
     * Restart queue workers
     */
    protected function restartWorkers(): void
    {
        $this->info("Restarting queue workers...");
        $this->stopWorkers();
        sleep(2); // Give time for processes to stop
        $this->startWorkers();
    }

    /**
     * Show worker status
     */
    protected function showStatus(): void
    {
        $this->info("Queue Worker Status");
        $this->line("====================");

        // Check for running queue workers
        if (PHP_OS_FAMILY === 'Windows') {
            exec('tasklist /FI "IMAGENAME eq php.exe" /FO CSV 2>nul', $output);
            $phpProcesses = array_filter($output, function($line) {
                return strpos($line, 'php.exe') !== false;
            });

            if (count($phpProcesses) > 1) { // First line is header
                $this->info("Found " . (count($phpProcesses) - 1) . " PHP processes running");
                $this->warn("Cannot determine which are queue workers on Windows");
            } else {
                $this->warn("No PHP processes found running");
            }
        } else {
            exec('ps aux | grep "queue:work" | grep -v grep', $output);
            if (!empty($output)) {
                $this->info("Found " . count($output) . " queue workers running");
                foreach ($output as $process) {
                    $this->line($process);
                }
            } else {
                $this->warn("No queue workers found running");
            }
        }

        // Show queue statistics
        $this->line("");
        $this->info("Queue Statistics:");

        try {
            // Show Redis queue information - simplified
            $this->info("Use 'php artisan clonefest:queue-monitor' for detailed queue stats");
        } catch (\Exception $e) {
            $this->warn("Could not fetch queue statistics: " . $e->getMessage());
        }

        $this->line("");
        $this->info("Suggested commands:");
        $this->line("Start image processing workers: php artisan clonefest:queue-worker start --queue=image-processing --workers=2");
        $this->line("Start default workers: php artisan clonefest:queue-worker start --queue=default --workers=1");
        $this->line("Monitor failed jobs: php artisan queue:failed");
        $this->line("Retry failed jobs: php artisan queue:retry all");
    }
}
