<?php

namespace App\Console\Commands;

use App\Models\Image;
use App\Jobs\ProcessImageUpload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;

class ProcessPendingImages extends Command
{
    protected $signature = 'images:process-pending {--force : Force reprocess even if already processing}';
    protected $description = 'Process pending image uploads that need background processing';

    public function handle()
    {
        $force = $this->option('force');

        $query = Image::where('processing_status', 'pending');

        if ($force) {
            $query->orWhere('processing_status', 'processing');
        }

        $pendingImages = $query->get();
        $count = $pendingImages->count();

        if ($count === 0) {
            $this->info('No pending images found to process.');
            return 0;
        }

        $this->info("Found {$count} pending images to process.");

        $processed = 0;
        $errors = 0;

        foreach ($pendingImages as $image) {
            try {
                $this->info("Processing image {$image->id}: {$image->filename}");

                // Dispatch the processing job
                ProcessImageUpload::dispatch($image, [
                    'generate_thumbnails' => true,
                    'optimize_image' => true,
                    'extract_metadata' => true
                ])->onQueue('image-processing');

                $processed++;

            } catch (\Exception $e) {
                $this->error("Error queuing image {$image->id}: " . $e->getMessage());
                $errors++;
            }
        }

        $this->info("\nProcessing jobs queued:");
        $this->info("Successfully queued: {$processed} images");

        if ($errors > 0) {
            $this->warn("Errors encountered: {$errors} images");
        }

        $this->info("\nTo process the queue, run: php artisan queue:work");

        return 0;
    }
}
