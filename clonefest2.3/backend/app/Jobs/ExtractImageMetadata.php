<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Models\Image as ImageModel;

class ExtractImageMetadata implements ShouldQueue
{
    use Queueable;

    protected ImageModel $image;

    /**
     * Create a new job instance.
     */
    public function __construct(ImageModel $image)
    {
        $this->image = $image;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info("Extracting metadata for image: {$this->image->id}");

            // Get the original image from S3
            $originalPath = $this->image->storage_path;
            if (!Storage::disk('s3')->exists($originalPath)) {
                Log::error("Original image not found: {$originalPath}");
                return;
            }

            // Download image to temporary location for EXIF reading
            $imageContent = Storage::disk('s3')->get($originalPath);
            $tempPath = tempnam(sys_get_temp_dir(), 'image_metadata_');
            file_put_contents($tempPath, $imageContent);

            $metadata = $this->extractMetadata($tempPath);

            // Clean up temporary file
            unlink($tempPath);

            if (!empty($metadata)) {
                // Update image with extracted metadata
                $updateData = [];

                if (isset($metadata['camera_make'])) {
                    $updateData['camera_make'] = $metadata['camera_make'];
                }
                if (isset($metadata['camera_model'])) {
                    $updateData['camera_model'] = $metadata['camera_model'];
                }
                if (isset($metadata['focal_length'])) {
                    $updateData['focal_length'] = $metadata['focal_length'];
                }
                if (isset($metadata['aperture'])) {
                    $updateData['aperture'] = $metadata['aperture'];
                }
                if (isset($metadata['iso'])) {
                    $updateData['iso'] = $metadata['iso'];
                }
                if (isset($metadata['shutter_speed'])) {
                    $updateData['shutter_speed'] = $metadata['shutter_speed'];
                }
                if (isset($metadata['taken_at'])) {
                    $updateData['taken_at'] = $metadata['taken_at'];
                }
                if (isset($metadata['gps_latitude'], $metadata['gps_longitude'])) {
                    $updateData['gps_latitude'] = $metadata['gps_latitude'];
                    $updateData['gps_longitude'] = $metadata['gps_longitude'];
                }

                // Store complete EXIF data as JSON
                if (isset($metadata['exif_data'])) {
                    $updateData['exif_data'] = $metadata['exif_data'];
                }

                if (!empty($updateData)) {
                    $this->image->update($updateData);
                    Log::info("Updated metadata for image {$this->image->id}");
                } else {
                    Log::info("No metadata found for image {$this->image->id}");
                }
            }

        } catch (\Exception $e) {
            Log::error("Failed to extract metadata for image {$this->image->id}: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Extract metadata from image file
     */
    private function extractMetadata(string $filePath): array
    {
        $metadata = [];

        try {
            // Read EXIF data
            $exifData = @exif_read_data($filePath);

            if ($exifData !== false) {
                $metadata['exif_data'] = $exifData;

                // Extract camera information
                if (isset($exifData['Make'])) {
                    $metadata['camera_make'] = trim($exifData['Make']);
                }
                if (isset($exifData['Model'])) {
                    $metadata['camera_model'] = trim($exifData['Model']);
                }

                // Extract photography settings
                if (isset($exifData['FocalLength'])) {
                    $metadata['focal_length'] = $this->parseRational($exifData['FocalLength']);
                }
                if (isset($exifData['FNumber'])) {
                    $metadata['aperture'] = $this->parseRational($exifData['FNumber']);
                }
                if (isset($exifData['ISOSpeedRatings'])) {
                    $metadata['iso'] = $exifData['ISOSpeedRatings'];
                }
                if (isset($exifData['ExposureTime'])) {
                    $metadata['shutter_speed'] = $exifData['ExposureTime'];
                }

                // Extract date taken
                if (isset($exifData['DateTimeOriginal'])) {
                    try {
                        $metadata['taken_at'] = Carbon::createFromFormat('Y:m:d H:i:s', $exifData['DateTimeOriginal']);
                    } catch (\Exception $e) {
                        Log::warning("Could not parse date for image {$this->image->id}: " . $exifData['DateTimeOriginal']);
                    }
                } elseif (isset($exifData['DateTime'])) {
                    try {
                        $metadata['taken_at'] = Carbon::createFromFormat('Y:m:d H:i:s', $exifData['DateTime']);
                    } catch (\Exception $e) {
                        Log::warning("Could not parse date for image {$this->image->id}: " . $exifData['DateTime']);
                    }
                }

                // Extract GPS coordinates
                if (isset($exifData['GPSLatitude'], $exifData['GPSLatitudeRef'],
                          $exifData['GPSLongitude'], $exifData['GPSLongitudeRef'])) {

                    $latitude = $this->parseGpsCoordinate($exifData['GPSLatitude'], $exifData['GPSLatitudeRef']);
                    $longitude = $this->parseGpsCoordinate($exifData['GPSLongitude'], $exifData['GPSLongitudeRef']);

                    if ($latitude !== null && $longitude !== null) {
                        $metadata['gps_latitude'] = $latitude;
                        $metadata['gps_longitude'] = $longitude;
                    }
                }
            }

        } catch (\Exception $e) {
            Log::warning("Could not read EXIF data for image {$this->image->id}: " . $e->getMessage());
        }

        return $metadata;
    }

    /**
     * Parse rational number from EXIF data
     */
    private function parseRational(string $rational): ?float
    {
        if (strpos($rational, '/') !== false) {
            [$numerator, $denominator] = explode('/', $rational);
            if ($denominator != 0) {
                return (float) $numerator / (float) $denominator;
            }
        }
        return is_numeric($rational) ? (float) $rational : null;
    }

    /**
     * Parse GPS coordinate from EXIF data
     */
    private function parseGpsCoordinate(array $coordinate, string $hemisphere): ?float
    {
        if (count($coordinate) !== 3) {
            return null;
        }

        $degrees = $this->parseRational($coordinate[0]);
        $minutes = $this->parseRational($coordinate[1]);
        $seconds = $this->parseRational($coordinate[2]);

        if ($degrees === null || $minutes === null || $seconds === null) {
            return null;
        }

        $decimal = $degrees + ($minutes / 60) + ($seconds / 3600);

        // Apply hemisphere
        if (in_array($hemisphere, ['S', 'W'])) {
            $decimal *= -1;
        }

        return $decimal;
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Metadata extraction failed for image {$this->image->id}: " . $exception->getMessage());
    }
}
