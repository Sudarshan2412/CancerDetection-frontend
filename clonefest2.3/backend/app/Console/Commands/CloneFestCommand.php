<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class CloneFestCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'clonefest {action : setup, start, stop, status, help}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Master command for CloneFest 2025 image gallery management';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $action = $this->argument('action');

        $this->info("🎨 CloneFest 2025 - Modern Image Gallery");
        $this->line(str_repeat('=', 50));

        switch ($action) {
            case 'setup':
                $this->setupSystem();
                break;
            case 'start':
                $this->startSystem();
                break;
            case 'stop':
                $this->stopSystem();
                break;
            case 'status':
                $this->showStatus();
                break;
            case 'help':
                $this->showHelp();
                break;
            default:
                $this->error("Unknown action: {$action}");
                $this->showHelp();
                return 1;
        }

        return 0;
    }

    /**
     * Set up the CloneFest system
     */
    protected function setupSystem(): void
    {
        $this->info("🔧 Setting up CloneFest system...");
        $this->line("");

        // Check if database is accessible
        $this->info("1. Checking database connection...");
        try {
            Artisan::call('migrate:status');
            $this->info("   ✅ Database connection successful");
        } catch (\Exception $e) {
            $this->error("   ❌ Database connection failed: " . $e->getMessage());
            return;
        }

        // Run migrations
        $this->info("2. Running database migrations...");
        Artisan::call('migrate', ['--force' => true]);
        $this->info("   ✅ Migrations completed");

        // Generate storage link if needed
        $this->info("3. Setting up storage...");
        try {
            Artisan::call('storage:link');
            $this->info("   ✅ Storage link created");
        } catch (\Exception $e) {
            $this->warn("   ⚠️  Storage link already exists or failed: " . $e->getMessage());
        }

        // Clear and cache config
        $this->info("4. Optimizing configuration...");
        Artisan::call('config:cache');
        Artisan::call('route:cache');
        $this->info("   ✅ Configuration optimized");

        $this->line("");
        $this->info("🎉 CloneFest setup completed!");
        $this->info("Next steps:");
        $this->line("  • Start MinIO: C:\\Users\\imsuk\\minio\\minio.exe server C:\\Users\\imsuk\\minio\\data --console-address ':9001'");
        $this->line("  • Start Redis: redis-server (if not already running)");
        $this->line("  • Start the system: php artisan clonefest start");
    }

    /**
     * Start the CloneFest system
     */
    protected function startSystem(): void
    {
        $this->info("🚀 Starting CloneFest system...");
        $this->line("");

        // Start queue workers
        $this->info("Starting queue workers...");

        $this->info("  • Starting image processing workers...");
        Artisan::call('clonefest:queue-worker', [
            'action' => 'start',
            '--queue' => 'image-processing',
            '--workers' => 2,
            '--timeout' => 300,
            '--memory' => 512
        ]);

        $this->info("  • Starting default workers...");
        Artisan::call('clonefest:queue-worker', [
            'action' => 'start',
            '--queue' => 'default',
            '--workers' => 1,
            '--timeout' => 60,
            '--memory' => 256
        ]);

        $this->line("");
        $this->info("🎉 CloneFest system started successfully!");
        $this->info("Services running:");
        $this->line("  ✅ Queue workers (image processing & default)");
        $this->line("  ℹ️  Laravel development server: php artisan serve");
        $this->line("  ℹ️  Monitor queues: php artisan clonefest:queue-monitor --watch");
    }

    /**
     * Stop the CloneFest system
     */
    protected function stopSystem(): void
    {
        $this->info("🛑 Stopping CloneFest system...");
        $this->line("");

        // Stop queue workers
        $this->info("Stopping queue workers...");
        Artisan::call('clonefest:queue-worker', ['action' => 'stop']);

        $this->line("");
        $this->info("🎉 CloneFest system stopped successfully!");
    }

    /**
     * Show system status
     */
    protected function showStatus(): void
    {
        $this->info("📊 CloneFest System Status");
        $this->line("");

        // Show queue worker status
        $this->info("Queue Workers:");
        Artisan::call('clonefest:queue-worker', ['action' => 'status']);

        $this->line("");

        // Show queue monitor
        $this->info("Queue Health:");
        Artisan::call('clonefest:queue-monitor');

        $this->line("");
        $this->info("External Services Status:");
        $this->line("  • MinIO: Check http://localhost:9001 (admin/minioadmin)");
        $this->line("  • Redis: Check connection with redis-cli ping");
        $this->line("  • Database: Check with php artisan migrate:status");
    }

    /**
     * Show help information
     */
    protected function showHelp(): void
    {
        $this->info("CloneFest 2025 Management Commands");
        $this->line("");

        $this->info("Usage:");
        $this->line("  php artisan clonefest <action>");
        $this->line("");

        $this->info("Actions:");
        $this->line("  setup    Set up the CloneFest system (run once)");
        $this->line("  start    Start all CloneFest services");
        $this->line("  stop     Stop all CloneFest services");
        $this->line("  status   Show system status");
        $this->line("  help     Show this help message");
        $this->line("");

        $this->info("Additional Commands:");
        $this->line("  php artisan clonefest:queue-worker <action>    Manage queue workers");
        $this->line("  php artisan clonefest:queue-monitor           Monitor queue health");
        $this->line("  php artisan serve                             Start development server");
        $this->line("");

        $this->info("Prerequisites:");
        $this->line("  • PostgreSQL database running (NeonDB or local)");
        $this->line("  • Redis server running");
        $this->line("  • MinIO server running on localhost:9000");
        $this->line("");

        $this->info("For more information, see the CloneFest documentation.");
    }
}
