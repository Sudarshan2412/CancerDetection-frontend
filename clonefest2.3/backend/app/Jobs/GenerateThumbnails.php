<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Models\Image as ImageModel;

class GenerateThumbnails implements ShouldQueue
{
    use Queueable;

    protected ImageModel $image;
    protected array $sizes;

    /**
     * Create a new job instance.
     */
    public function __construct(ImageModel $image, array $sizes = [150, 500, 1200])
    {
        $this->image = $image;
        $this->sizes = $sizes;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info("Generating thumbnails for image: {$this->image->id}");

            // Get the original image from S3
            $originalPath = $this->image->storage_path;
            if (!Storage::disk('s3')->exists($originalPath)) {
                Log::error("Original image not found: {$originalPath}");
                return;
            }

            $imageContent = Storage::disk('s3')->get($originalPath);

            // Create image manager
            $manager = new ImageManager(new Driver());
            $imageObj = $manager->read($imageContent);

            $thumbnails = [];

            foreach ($this->sizes as $size) {
                $thumbnailPath = $this->generateThumbnailPath($originalPath, $size);

                // Create thumbnail
                $thumbnail = $imageObj->scale(width: $size, height: $size);

                // Save to S3
                $thumbnailContent = $thumbnail->toJpeg(quality: 85);
                Storage::disk('s3')->put($thumbnailPath, $thumbnailContent);

                $thumbnails[$size] = $thumbnailPath;

                Log::info("Generated {$size}px thumbnail: {$thumbnailPath}");
            }

            // Update image model with thumbnail paths
            $this->image->update([
                'thumbnails' => $thumbnails
            ]);

            Log::info("Successfully generated all thumbnails for image: {$this->image->id}");

        } catch (\Exception $e) {
            Log::error("Failed to generate thumbnails for image {$this->image->id}: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Generate thumbnail path based on original path and size
     */
    private function generateThumbnailPath(string $originalPath, int $size): string
    {
        $pathInfo = pathinfo($originalPath);
        return "{$pathInfo['dirname']}/thumbnails/{$pathInfo['filename']}_{$size}px.jpg";
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Thumbnail generation failed for image {$this->image->id}: " . $exception->getMessage());
    }
}
