<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Models\Image as ImageModel;
use App\Jobs\GenerateThumbnails;
use App\Jobs\OptimizeImage;
use App\Jobs\ExtractImageMetadata;

class ProcessImageUpload implements ShouldQueue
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
            'generate_thumbnails' => true,
            'optimize_image' => true,
            'extract_metadata' => true,
            'thumbnail_sizes' => [150, 500, 1200],
            'optimization_quality' => 85
        ], $options);
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info("Processing image upload: {$this->image->id}");

            // Update status to processing
            $this->image->update([
                'processing_status' => 'processing'
            ]);

            // Generate thumbnails directly
            if ($this->options['generate_thumbnails']) {
                $this->generateThumbnails();
            }

            // Extract metadata if needed
            if ($this->options['extract_metadata']) {
                $this->extractMetadata();
            }

            // Mark as completed
            $this->image->update([
                'processing_status' => 'completed',
                'processed_at' => now()
            ]);

            Log::info("Successfully processed image: {$this->image->id}");

        } catch (\Exception $e) {
            Log::error("Failed to process image upload {$this->image->id}: " . $e->getMessage());

            $this->image->update([
                'processing_status' => 'failed',
                'processing_error' => $e->getMessage()
            ]);

            throw $e;
        }
    }

    /**
     * Generate thumbnails for the image
     */
    private function generateThumbnails(): void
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
            $sizes = $this->options['thumbnail_sizes'] ?? [150, 500, 1200];

            foreach ($sizes as $size) {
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
     * Extract metadata from the image
     */
    private function extractMetadata(): void
    {
        try {
            Log::info("Extracting metadata for image: {$this->image->id}");

            // Get the original image from S3
            $originalPath = $this->image->storage_path;
            if (!Storage::disk('s3')->exists($originalPath)) {
                Log::error("Original image not found for metadata extraction: {$originalPath}");
                return;
            }

            // Download image temporarily for EXIF extraction
            $tempFile = tempnam(sys_get_temp_dir(), 'exif_');
            $imageContent = Storage::disk('s3')->get($originalPath);
            file_put_contents($tempFile, $imageContent);

            $metadata = [];

            // Extract EXIF data if possible
            if (function_exists('exif_read_data') && in_array($this->image->mime_type, ['image/jpeg', 'image/tiff'])) {
                $exifData = @exif_read_data($tempFile);
                if ($exifData) {
                    $metadata['exif'] = $this->cleanExifData($exifData);

                    // Extract GPS coordinates
                    $gpsCoords = $this->extractGpsCoordinates($exifData);
                    $metadata['latitude'] = $gpsCoords['latitude'];
                    $metadata['longitude'] = $gpsCoords['longitude'];

                    // Extract taken date
                    $metadata['taken_at'] = $this->extractTakenDate($exifData);
                }
            }

            // Clean up temp file
            unlink($tempFile);

            // Update image with metadata
            if (!empty($metadata)) {
                $this->image->update($metadata);
                Log::info("Successfully extracted metadata for image: {$this->image->id}");
            }

        } catch (\Exception $e) {
            Log::error("Failed to extract metadata for image {$this->image->id}: " . $e->getMessage());
            // Don't throw - metadata extraction is optional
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
     * Clean and filter EXIF data
     */
    private function cleanExifData(array $exifData): array
    {
        $cleanData = [];

        $fields = [
            'Camera' => $exifData['Model'] ?? null,
            'Make' => $exifData['Make'] ?? null,
            'DateTime' => $exifData['DateTime'] ?? null,
            'ExposureTime' => $exifData['ExposureTime'] ?? null,
            'FNumber' => $exifData['FNumber'] ?? null,
            'ISO' => $exifData['ISOSpeedRatings'] ?? null,
            'FocalLength' => $exifData['FocalLength'] ?? null,
            'Flash' => $exifData['Flash'] ?? null,
            'Orientation' => $exifData['Orientation'] ?? null,
            'WhiteBalance' => $exifData['WhiteBalance'] ?? null,
        ];

        return array_filter($fields, function($value) {
            return $value !== null;
        });
    }

    /**
     * Extract GPS coordinates from EXIF data
     */
    private function extractGpsCoordinates(?array $exifData): array
    {
        if (!$exifData || !isset($exifData['GPSLatitude']) || !isset($exifData['GPSLongitude'])) {
            return ['latitude' => null, 'longitude' => null];
        }

        $latitude = $this->convertDMSToDecimal(
            $exifData['GPSLatitude'],
            $exifData['GPSLatitudeRef'] ?? 'N'
        );

        $longitude = $this->convertDMSToDecimal(
            $exifData['GPSLongitude'],
            $exifData['GPSLongitudeRef'] ?? 'E'
        );

        return [
            'latitude' => $latitude,
            'longitude' => $longitude
        ];
    }

    /**
     * Convert GPS DMS to decimal
     */
    private function convertDMSToDecimal(array $dms, string $ref): ?float
    {
        if (count($dms) < 3) {
            return null;
        }

        $degrees = $this->fractionToFloat($dms[0]);
        $minutes = $this->fractionToFloat($dms[1]);
        $seconds = $this->fractionToFloat($dms[2]);

        $decimal = $degrees + ($minutes / 60) + ($seconds / 3600);

        if (in_array($ref, ['S', 'W'])) {
            $decimal *= -1;
        }

        return round($decimal, 8);
    }

    /**
     * Convert EXIF fraction to float
     */
    private function fractionToFloat($fraction): float
    {
        if (is_string($fraction) && strpos($fraction, '/') !== false) {
            $parts = explode('/', $fraction);
            return count($parts) === 2 ? (float)$parts[0] / (float)$parts[1] : (float)$fraction;
        }

        return (float)$fraction;
    }

    /**
     * Extract photo taken date from EXIF data
     */
    private function extractTakenDate(?array $exifData): ?string
    {
        if (!$exifData) {
            return null;
        }

        $dateFields = [
            'DateTimeOriginal',
            'DateTime',
            'DateTimeDigitized'
        ];

        foreach ($dateFields as $field) {
            if (isset($exifData[$field])) {
                try {
                    $date = \DateTime::createFromFormat('Y:m:d H:i:s', $exifData[$field]);
                    if ($date) {
                        return $date->format('Y-m-d H:i:s');
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }
        }

        return null;
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Image upload processing failed for image {$this->image->id}: " . $exception->getMessage());

        $this->image->update([
            'processing_status' => 'failed',
            'processing_error' => $exception->getMessage()
        ]);
    }
}
