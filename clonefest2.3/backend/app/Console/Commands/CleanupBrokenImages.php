<?php

namespace App\Console\Commands;

use App\Models\Image;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CleanupBrokenImages extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'images:cleanup-broken {--dry-run : Show what would be deleted without actually deleting}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up images with broken temp file paths';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $dryRun = $this->option('dry-run');

        // Find images with temp/tmp paths
        $brokenImages = Image::where('storage_path', 'like', '%temp%')
            ->orWhere('storage_path', 'like', '%tmp%')
            ->orWhere('storage_path', 'like', '%\TMP\%')
            ->orWhere('storage_path', 'like', '%\TEMP\%')
            ->get();

        $count = $brokenImages->count();

        if ($count === 0) {
            $this->info('No broken images found!');
            return 0;
        }

        $this->info("Found {$count} broken images with temp paths.");

        if ($dryRun) {
            $this->info('DRY RUN - The following images would be deleted:');
            $this->table(
                ['ID', 'Filename', 'Storage Path', 'Uploaded By', 'Created At'],
                $brokenImages->map(function ($image) {
                    return [
                        $image->id,
                        $image->filename,
                        $image->storage_path,
                        $image->uploaded_by,
                        $image->created_at->format('Y-m-d H:i:s')
                    ];
                })->toArray()
            );

            $this->info("Use 'php artisan images:cleanup-broken' to actually delete these images.");
            return 0;
        }

        if (!$this->confirm("Are you sure you want to delete {$count} broken images? This cannot be undone.")) {
            $this->info('Cleanup cancelled.');
            return 0;
        }

        $deleted = 0;
        $errors = 0;

        foreach ($brokenImages as $image) {
            try {
                $this->info("Deleting image {$image->id}: {$image->filename}");

                DB::transaction(function() use ($image) {
                    // Remove from any albums first
                    $image->albums()->detach();

                    // Delete related records
                    $image->likes()->delete();
                    $image->comments()->delete();
                    $image->views()->delete();
                    $image->tags()->detach();

                    // Delete the image record
                    $image->delete();
                });

                $deleted++;

            } catch (\Exception $e) {
                $this->error("Error deleting image {$image->id}: " . $e->getMessage());
                Log::error("Error deleting broken image {$image->id}", [
                    'error' => $e->getMessage(),
                    'image' => $image->toArray()
                ]);
                $errors++;
            }
        }

        $this->info("\nCleanup completed!");
        $this->info("Successfully deleted: {$deleted} images");

        if ($errors > 0) {
            $this->warn("Errors encountered: {$errors} images");
        }

        return 0;
    }
}
