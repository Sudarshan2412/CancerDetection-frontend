<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ForceCleanupBrokenImages extends Command
{
    protected $signature = 'images:force-cleanup-broken';
    protected $description = 'Force cleanup broken images using raw SQL';

    public function handle()
    {
        $this->info('Starting force cleanup of broken images...');

        try {
            // Get broken image IDs
            $brokenIds = DB::table('images')
                ->where(function($query) {
                    $query->where('storage_path', 'like', '%temp%')
                          ->orWhere('storage_path', 'like', '%tmp%')
                          ->orWhere('storage_path', 'like', '%TMP%')
                          ->orWhere('storage_path', 'like', '%TEMP%');
                })
                ->pluck('id')
                ->toArray();

            $count = count($brokenIds);
            $this->info("Found {$count} broken images to delete.");

            if ($count === 0) {
                $this->info('No broken images found!');
                return 0;
            }

            if (!$this->confirm("Are you sure you want to force delete {$count} broken images?")) {
                $this->info('Cleanup cancelled.');
                return 0;
            }

            // Delete related records step by step
            $this->info('Step 1: Deleting album associations...');
            $albumDeleted = DB::table('album_image')->whereIn('image_id', $brokenIds)->delete();
            $this->info("Deleted {$albumDeleted} album associations.");

            $this->info('Step 2: Deleting likes...');
            $likesDeleted = DB::table('likes')->whereIn('image_id', $brokenIds)->delete();
            $this->info("Deleted {$likesDeleted} likes.");

            $this->info('Step 3: Deleting comments...');
            $commentsDeleted = DB::table('comments')->whereIn('image_id', $brokenIds)->delete();
            $this->info("Deleted {$commentsDeleted} comments.");

            $this->info('Step 4: Deleting views...');
            $viewsDeleted = DB::table('views')->whereIn('image_id', $brokenIds)->delete();
            $this->info("Deleted {$viewsDeleted} views.");

            $this->info('Step 5: Deleting tag associations...');
            $tagsDeleted = DB::table('image_tag')->whereIn('image_id', $brokenIds)->delete();
            $this->info("Deleted {$tagsDeleted} tag associations.");

            $this->info('Step 6: Deleting images...');
            $imagesDeleted = DB::table('images')->whereIn('id', $brokenIds)->delete();
            $this->info("Deleted {$imagesDeleted} images.");

            $this->info("\n✅ Cleanup completed successfully!");
            $this->info("Total images cleaned up: {$imagesDeleted}");

        } catch (\Exception $e) {
            $this->error("Error during cleanup: " . $e->getMessage());
            return 1;
        }

        return 0;
    }
}
