<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Models\Image as ImageModel;

class OptimizeImage implements ShouldQueue
{
    use Queueable;

    protected ImageModel $image;
    protected array $options;

    /**
     * Create a new job instance.
     */
    public function __construct(ImageModel $image, array $options = [])
    {
        $this->image = $image;
        $this->options = array_merge([
            'quality' => 85,
            'max_width' => 2400,
            'max_height' => 2400,
            'strip_exif' => false,
            'format' => 'auto' // auto, jpeg, webp
        ], $options);
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info("Optimizing image: {$this->image->id}");

            // Get the original image from S3
            $originalPath = $this->image->storage_path;
            if (!Storage::disk('s3')->exists($originalPath)) {
                Log::error("Original image not found: {$originalPath}");
                return;
            }

            $imageContent = Storage::disk('s3')->get($originalPath);
            $originalSize = strlen($imageContent);

            // Create image manager
            $manager = new ImageManager(new Driver());
            $imageObj = $manager->read($imageContent);

            $needsOptimization = false;

            // Check if image needs resizing
            if ($imageObj->width() > $this->options['max_width'] ||
                $imageObj->height() > $this->options['max_height']) {

                $imageObj->scaleDown(
                    width: $this->options['max_width'],
                    height: $this->options['max_height']
                );
                $needsOptimization = true;

                Log::info("Resized image {$this->image->id} to fit within {$this->options['max_width']}x{$this->options['max_height']}");
            }

            // Determine output format
            $outputFormat = $this->determineOutputFormat();

            // Generate optimized version
            $optimizedContent = null;
            switch ($outputFormat) {
                case 'webp':
                    $optimizedContent = $imageObj->toWebp(quality: $this->options['quality']);
                    $needsOptimization = true;
                    break;
                case 'jpeg':
                    $optimizedContent = $imageObj->toJpeg(quality: $this->options['quality']);
                    $needsOptimization = true;
                    break;
                default:
                    // Keep original format but re-encode for compression
                    $originalFormat = strtolower(pathinfo($originalPath, PATHINFO_EXTENSION));
                    if ($originalFormat === 'jpg' || $originalFormat === 'jpeg') {
                        $optimizedContent = $imageObj->toJpeg(quality: $this->options['quality']);
                    } else {
                        $optimizedContent = $imageObj->toPng();
                    }
                    $needsOptimization = true;
                    break;
            }

            if ($needsOptimization && $optimizedContent) {
                $optimizedSize = strlen($optimizedContent);
                $compressionRatio = round((1 - ($optimizedSize / $originalSize)) * 100, 2);

                // Only save if we achieved significant compression or format change
                if ($compressionRatio > 5 || $outputFormat !== 'auto') {
                    $optimizedPath = $this->generateOptimizedPath($originalPath, $outputFormat);

                    Storage::disk('s3')->put($optimizedPath, $optimizedContent);

                    // Update image model
                    $this->image->update([
                        'optimized_path' => $optimizedPath,
                        'optimized_size' => $optimizedSize,
                        'compression_ratio' => $compressionRatio
                    ]);

                    Log::info("Optimized image {$this->image->id}: {$compressionRatio}% size reduction");
                } else {
                    Log::info("Image {$this->image->id} already well optimized, skipping");
                }
            }

        } catch (\Exception $e) {
            Log::error("Failed to optimize image {$this->image->id}: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Determine the best output format for optimization
     */
    private function determineOutputFormat(): string
    {
        if ($this->options['format'] !== 'auto') {
            return $this->options['format'];
        }

        // Auto-detect best format based on image characteristics
        $originalPath = $this->image->storage_path;
        $extension = strtolower(pathinfo($originalPath, PATHINFO_EXTENSION));

        // For photos, prefer JPEG or WebP
        if (in_array($extension, ['jpg', 'jpeg'])) {
            return 'jpeg';
        }

        // For images with transparency, keep PNG
        if ($extension === 'png') {
            return 'auto'; // Keep original format
        }

        return 'auto';
    }

    /**
     * Generate optimized file path
     */
    private function generateOptimizedPath(string $originalPath, string $format): string
    {
        $pathInfo = pathinfo($originalPath);
        $extension = $format === 'auto' ? $pathInfo['extension'] : $format;

        return "{$pathInfo['dirname']}/optimized/{$pathInfo['filename']}_optimized.{$extension}";
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Image optimization failed for image {$this->image->id}: " . $exception->getMessage());
    }
}
